<?php

namespace App\Designation;

/**
 * ============================================================================
 *  CATALOGUE DES RÔLES DE DÉSIGNATION — SEUL POINT DE CONFIGURATION
 * ============================================================================
 *
 * Chaque rôle désignable (RC, responsable d'équipe, représentant CNA, R1, juge arbitre, resp. contrôle matériel,
 * resp. tables de marque, arbitre non-joueur, jury d'appel, bureau et membres de la CNA) est défini ICI :
 * libellés FR/EN par niveau, périmètres autorisés, profil du mandat généré, exigence
 * dans le suivi de couverture, autorités, colonnes legacy recopiées. app4 reçoit ce catalogue par l'API et ne le
 * réimplémente pas (ADR-0004).
 *
 * Spec : DOC/specs/FEATURE_DESIGNATIONS.md (D3, D8, D16, D21, D23, D26, D27).
 */
final class RoleCatalog
{
    /** Seuls les profils 1 à 3 désignent, hors exception du délégué CNA (D27, DES-06, DES-07). */
    public const DESIGNATOR_MAX_PROFILE = 3;

    /** Bureau et chargés de mission de la CNA : modifiables par le seul profil 1 (D33). */
    public const CNA_DESIGNATOR_MAX_PROFILE = 1;

    /** Les responsables de compétition se désignent par les profils 1 et 2 ; le profil 3 les consulte seulement. */
    public const RC_DESIGNATOR_MAX_PROFILE = 2;

    private const GAMEDAY_SCOPES = [ScopeType::Evenement, ScopeType::Competition, ScopeType::Journee];

    /** @var array<string, RoleDefinition>|null */
    private static ?array $roles = null;

    /** @return array<string, RoleDefinition> */
    public static function all(): array
    {
        return self::$roles ??= self::build();
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $code): bool
    {
        return isset(self::all()[$code]);
    }

    public static function get(string $code): RoleDefinition
    {
        return self::all()[$code] ?? throw new \InvalidArgumentException(sprintf('Rôle de Désignation inconnu : %s', $code));
    }

    /**
     * Rôles qui partagent le mandat de ce rôle (même profil de mandat), dans l'ordre du catalogue : un compte a un seul
     * mandat généré par saison et par profil, nommé d'après le premier de ces rôles (MAN-14). Vide sans mandat.
     *
     * @return list<string>
     */
    public static function sharingMandate(string $code): array
    {
        $profile = self::get($code)->mandateProfile;
        if ($profile === null) {
            return [];
        }

        return array_keys(array_filter(self::all(), static fn (RoleDefinition $role): bool => $role->mandateProfile === $profile));
    }

    /** @return array<string, RoleDefinition> */
    private static function build(): array
    {
        $required = Requirement::Required;
        $optional = Requirement::Optional;
        $none = Requirement::NotApplicable;

        // Libellés (DES-12) : le français suit le niveau (nationale / autres sections), l'anglais est commun.
        // Titulaires par périmètre (DES-13) : sans limite, sauf les arbitres non-joueurs (5 colonnes legacy) ; une
        // colonne legacy à une valeur ne recopie que le premier titulaire.
        $roles = [
            // Niveau : RC « national sans compétition » repris de kp_rc (ex '- CNA -', ticket designations/05)
            new RoleDefinition('RC', 'Responsable de compétition (RC)', [ScopeType::Competition, ScopeType::Niveau], 3, $required, $required,
                legacyColumns: ['Responsable_insc'], designableByMaxProfile: self::RC_DESIGNATOR_MAX_PROFILE,
                labelEn: 'Competition Organiser'),
            new RoleDefinition('RESP_EQUIPE', "Responsable d'équipe", [ScopeType::Equipe], 7, $required, $optional,
                mandateLimitedToTeamClub: true, labelEn: 'Team Manager'),
            // ex « Délégué CNA » : applicable à tous les niveaux, international compris
            new RoleDefinition('DELEGUE_CNA', 'Représentant CNA', self::GAMEDAY_SCOPES, 5, $required, $optional,
                legacyColumns: ['Delegue'], labelEn: 'Chief Official', otherLabel: 'Officiel principal'),
            new RoleDefinition('R1', 'Responsable organisation (R1)', self::GAMEDAY_SCOPES, 6, $required, $optional,
                legacyColumns: ['Responsable_R1'], labelEn: 'Technical Organiser'),
            // Même profil que le représentant CNA, désigné en même temps (D8) : un seul mandat pour les deux (MAN-14)
            new RoleDefinition('JUGE_ARBITRE', 'Juge arbitre', self::GAMEDAY_SCOPES, 5, $required, $optional,
                legacyColumns: ['ChefArbitre'], labelEn: 'Referee Manager', otherLabel: 'Chef arbitre'),
            // Mandat « Contrôle équipement » (profil 10) : contrôle matériel des équipes de ses compétitions (D8)
            new RoleDefinition('CHEF_CONTROLE', 'Resp. contrôle matériel', self::GAMEDAY_SCOPES, 10, $optional, $optional,
                labelEn: 'Chief Scrutineer'),
            new RoleDefinition('RESP_TABLES', 'Resp. tables de marque', self::GAMEDAY_SCOPES, null, $optional, $optional,
                labelEn: 'Chief Table Official'),
            new RoleDefinition('ARBITRE_NJ', 'Arbitre non-joueur', self::GAMEDAY_SCOPES, null, $optional, $optional,
                authorities: [Authority::Cna, Authority::Organisateur],
                legacyColumns: ['Arb_nj1', 'Arb_nj2', 'Arb_nj3', 'Arb_nj4', 'Arb_nj5'], maxPerScope: 5, labelEn: 'Non-playing Referee'),
            new RoleDefinition('REP_EQUIPES', 'Représentant des compétiteurs', self::GAMEDAY_SCOPES, null, $optional, $optional,
                legacyColumns: ['Rep_athletes'], designableByDelegate: true, labelEn: "Athletes' Representative"),
            new RoleDefinition('JURY_APPEL', "Membre du jury d'appel", self::GAMEDAY_SCOPES, null, $optional, $optional,
                designableByDelegate: true, labelEn: 'Jury of Appeal member', otherLabel: 'Membre du jury'),
            new RoleDefinition('BUREAU_CNA', 'Membre du bureau CNA', [ScopeType::Niveau], 2, $none, $none,
                noMandateUpToBaseProfile: 2, designableByMaxProfile: self::CNA_DESIGNATOR_MAX_PROFILE, labelEn: 'CNA Board member'),
            new RoleDefinition('MEMBRE_CNA', 'Chargé de mission CNA', [ScopeType::Niveau], null, $none, $none,
                designableByMaxProfile: self::CNA_DESIGNATOR_MAX_PROFILE, labelEn: 'CNA project officer'),
        ];

        $byCode = [];
        foreach ($roles as $role) {
            $byCode[$role->code] = $role;
        }

        return $byCode;
    }
}
