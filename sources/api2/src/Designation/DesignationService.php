<?php

namespace App\Designation;

use App\Entity\User;

/**
 * Création, correction et suppression des Désignations (FEATURE_DESIGNATIONS.md D5, D7, D22, D23, D27 ;
 * DES-01 à DES-07). Les règles pures sont dans {@see DesignationRules}, les données dans {@see DesignationRepository}.
 */
final class DesignationService
{
    public function __construct(
        private readonly DesignationRepository $repository,
        private readonly LegacyColumnsSync $legacyColumns,
        private readonly GeneratedMandates $mandates,
    ) {
    }

    /**
     * @throws DesignationRejected
     */
    public function create(
        User $user,
        string $season,
        string $role,
        ScopeType $scopeType,
        string $scopeId,
        int $matric,
        ?Authority $authority,
        int $order,
        ?string $quality,
        ?string $email = null,
    ): CreatedDesignation {
        $authority ??= RoleCatalog::has($role) ? RoleCatalog::get($role)->defaultAuthority() : Authority::Cna;
        $error = DesignationRules::validate($role, $scopeType, $authority, 0);
        if ($error !== null) {
            throw DesignationRejected::unprocessable($error);
        }
        if (!$this->repository->scopeExists($season, $scopeType, $scopeId)) {
            throw DesignationRejected::unprocessable(DesignationRejected::SCOPE_UNKNOWN);
        }
        if (!DesignationRules::canDesignate($role, $user->getEffectiveNiveau(), $this->isScopeDelegate($user, $season, $scopeType, $scopeId))) {
            throw DesignationRejected::forbidden();
        }
        $this->assertInPerimeter($user, $season, $scopeType, $scopeId);
        $this->assertNotEnded($season, $scopeType, $scopeId);
        $licence = $this->repository->licence($matric);
        if ($licence === null) {
            throw DesignationRejected::unprocessable(DesignationRejected::LICENCE_UNKNOWN);
        }
        if ($this->repository->exists($season, $role, $scopeType, $scopeId, $matric)) {
            throw new DesignationRejected(DesignationRejected::DUPLICATE, 409);
        }
        $holders = $this->repository->countHolders($season, $role, $scopeType, $scopeId);
        $error = DesignationRules::validate($role, $scopeType, $authority, $holders);
        if ($error !== null) {
            throw DesignationRejected::unprocessable($error);
        }

        $designation = new Designation(0, $season, $role, $scopeType, $scopeId, $matric, $licence['club'], $authority, $order, $quality);

        return $this->repository->transactional(function () use ($designation, $user, $email): CreatedDesignation {
            $created = $this->repository->find($this->repository->insert($designation, $user->getUserIdentifier()))
                ?? throw DesignationRejected::notFound();
            $this->legacyColumns->afterDesignationChange($created);
            $account = $this->mandates->ensureAccount($created, $email);
            $this->mandates->refresh($created->matric, $created->season, $created->role);

            return new CreatedDesignation($created, $account);
        });
    }

    /**
     * Correction d'une Désignation : club (profils 1–2 seulement, DES-04), autorité, ordre, qualité. Le rôle, le
     * périmètre et la personne ne changent pas : on supprime et on recrée. Sur une compétition terminée, seul le club
     * se corrige encore (DES-04, DES-16).
     *
     * @param array{club?: string|null, authority?: Authority, order?: int, quality?: string|null} $changes
     *
     * @throws DesignationRejected
     */
    public function update(User $user, int $id, array $changes): Designation
    {
        $designation = $this->repository->find($id) ?? throw DesignationRejected::notFound();
        $columns = [];
        if (array_key_exists('club', $changes)) {
            if ($user->getEffectiveNiveau() > RoleCatalog::DESIGNATOR_MAX_PROFILE) {
                throw DesignationRejected::forbidden();
            }
            $columns['club'] = $changes['club'];
        }
        $this->assertCanDesignate($user, $designation);
        if (array_diff(array_keys($changes), ['club']) !== []) {
            $this->assertNotEnded($designation->season, $designation->scopeType, $designation->scopeId);
        }
        if (isset($changes['authority'])) {
            if (!RoleCatalog::get($designation->role)->allowsAuthority($changes['authority'])) {
                throw DesignationRejected::unprocessable(DesignationRules::ERROR_AUTHORITY);
            }
            $columns['autorite'] = $changes['authority']->value;
        }
        if (isset($changes['order'])) {
            $columns['ordre'] = $changes['order'];
        }
        if (array_key_exists('quality', $changes)) {
            $columns['qualite'] = $changes['quality'];
        }

        return $this->repository->transactional(function () use ($id, $columns): Designation {
            $this->repository->update($id, $columns);
            $updated = $this->repository->find($id) ?? throw DesignationRejected::notFound();
            // l'ordre décide quelle colonne Arb_nj<n> reçoit chaque arbitre non-joueur
            $this->legacyColumns->afterDesignationChange($updated);

            return $updated;
        });
    }

    /**
     * @throws DesignationRejected
     */
    public function delete(User $user, int $id): Designation
    {
        $designation = $this->repository->find($id) ?? throw DesignationRejected::notFound();
        $this->assertCanDesignate($user, $designation);
        $this->assertNotEnded($designation->season, $designation->scopeType, $designation->scopeId);
        $this->repository->transactional(function () use ($designation): void {
            $this->repository->delete($designation->id);
            $this->legacyColumns->afterDesignationChange($designation);
            $this->mandates->refresh($designation->matric, $designation->season, $designation->role);
        });

        return $designation;
    }

    /**
     * Rôles que l'utilisateur peut désigner sur ce périmètre, dans l'ordre du catalogue (DES-15) : mêmes règles qu'à la
     * création (profil, délégué CNA du périmètre, compétitions du mandat, compétition non terminée). Sert à n'afficher « Désigner » qu'à bon escient.
     *
     * @return list<string>
     */
    public function designableRoles(User $user, string $season, ScopeType $scopeType, string $scopeId): array
    {
        try {
            $this->assertInPerimeter($user, $season, $scopeType, $scopeId);
            $this->assertNotEnded($season, $scopeType, $scopeId);
        } catch (DesignationRejected) {
            return [];
        }
        $isDelegate = $this->isScopeDelegate($user, $season, $scopeType, $scopeId);
        $profile = $user->getEffectiveNiveau();

        return array_values(array_filter(
            RoleCatalog::codes(),
            static fn (string $role): bool => RoleCatalog::get($role)->allowsScope($scopeType) && DesignationRules::canDesignate($role, $profile, $isDelegate),
        ));
    }

    /**
     * L'utilisateur est-il le délégué CNA effectif du périmètre visé (D27, DES-07) ? Sur une journée, la
     * délégation peut être héritée (D9) ; sur un événement ou une compétition, elle doit y être posée.
     */
    public function isScopeDelegate(User $user, string $season, ScopeType $scopeType, string $scopeId): bool
    {
        $matric = self::matricOf($user);
        if ($matric === null) {
            return false;
        }
        if ($scopeType === ScopeType::Journee) {
            $gameday = $this->repository->gameday((int) $scopeId);
            if ($gameday === null) {
                return false;
            }
            $effective = EffectiveDesignations::of($gameday, $this->repository->ofSeason($season, 'DELEGUE_CNA'));

            return in_array($matric, array_map(static fn (Designation $d): int => $d->matric, $effective->holders('DELEGUE_CNA')), true);
        }
        if ($scopeType === ScopeType::Evenement || $scopeType === ScopeType::Competition) {
            return $this->repository->exists($season, 'DELEGUE_CNA', $scopeType, $scopeId, $matric);
        }

        return false;
    }

    /** Le code d'un compte KPI est sa licence quand il est numérique (D5). */
    public static function matricOf(User $user): ?int
    {
        $code = $user->getUserIdentifier();

        return ctype_digit($code) ? (int) $code : null;
    }

    private function assertCanDesignate(User $user, Designation $designation): void
    {
        $isDelegate = $this->isScopeDelegate($user, $designation->season, $designation->scopeType, $designation->scopeId);
        if (!DesignationRules::canDesignate($designation->role, $user->getEffectiveNiveau(), $isDelegate)) {
            throw DesignationRejected::forbidden();
        }
        $this->assertInPerimeter($user, $designation->season, $designation->scopeType, $designation->scopeId);
    }

    private function assertNotEnded(string $season, ScopeType $scopeType, string $scopeId): void
    {
        if ($this->repository->isEnded($season, $scopeType, $scopeId)) {
            throw DesignationRejected::competitionEnded();
        }
    }

    /**
     * Un profil dont le mandat est limité à des compétitions ne désigne que sur celles-ci (les profils 1 et 2 ne sont
     * jamais limités). Un périmètre rattaché à d'autres compétitions, ou national, lui est interdit.
     */
    private function assertInPerimeter(User $user, string $season, ScopeType $scopeType, string $scopeId): void
    {
        $allowed = $user->getAllowedCompetitions();
        if ($allowed === null) {
            return;
        }
        $competitions = $this->repository->competitionsOf($season, $scopeType, $scopeId);
        if ($competitions === [] || array_diff($competitions, $allowed) !== []) {
            throw DesignationRejected::forbidden();
        }
    }
}
