<?php

namespace App\Designation;

/**
 * Titulaires de la saison précédente proposés à la reprise (FEATURE_DESIGNATIONS.md D33) : RC et bureau / chargés de
 * mission sur le même périmètre, responsable d'équipe sur l'équipe équivalente. La reprise reste une Désignation
 * ordinaire, avec ses droits et ses règles.
 */
final class PreviousHolders
{
    private const ROLES = ['RC', 'RESP_EQUIPE', 'BUREAU_CNA', 'MEMBRE_CNA'];
    private const CNA_ROLES = ['BUREAU_CNA', 'MEMBRE_CNA'];

    public function __construct(
        private readonly DesignationRepository $designations,
        private readonly CoverageRepository $coverage,
    ) {
    }

    public static function previousSeason(string $season): string
    {
        return (string) ((int) $season - 1);
    }

    public static function key(string $role, ScopeType $scopeType, string $scopeId): string
    {
        return "$role|{$scopeType->value}|$scopeId";
    }

    /**
     * @return array<string, list<array{role: string, matric: int, name: string, club: ?string, authority: string, order: int, quality: ?string}>>
     *                                                                                                                                  indexé par {@see key()}, périmètres de la saison demandée
     */
    public function of(string $season): array
    {
        $previous = self::previousSeason($season);
        $selected = self::select(
            $this->designations->ofSeason($previous),
            $this->designations->ofSeason($season),
            $this->designations->equivalentTeams($previous, $season),
        );
        $matrics = [];
        foreach ($selected as $holders) {
            array_push($matrics, ...array_map(static fn (Designation $d): int => $d->matric, $holders));
        }
        $people = $this->coverage->people(array_values(array_unique($matrics)));

        return array_map(static fn (array $holders): array => array_map(static fn (Designation $d): array => [
            'role' => $d->role,
            'matric' => $d->matric,
            'name' => $people[$d->matric]['name'] ?? '',
            'club' => $d->club,
            'authority' => $d->authority->value,
            'order' => $d->order,
            'quality' => $d->quality,
        ], $holders), $selected);
    }

    /**
     * Qui n'est pas déjà désigné sur le périmètre équivalent ; pour la CNA, ni au bureau ni chargé de mission.
     *
     * @param list<Designation> $previous
     * @param list<Designation> $current
     * @param array<int, int>   $teams    id d'équipe de la saison précédente → id de la saison en cours
     *
     * @return array<string, list<Designation>>
     */
    public static function select(array $previous, array $current, array $teams): array
    {
        $taken = [];
        foreach ($current as $designation) {
            $taken[self::takenKey($designation, $designation->scopeId)] = true;
        }
        $selected = [];
        foreach ($previous as $designation) {
            if (!in_array($designation->role, self::ROLES, true)) {
                continue;
            }
            $scopeId = $designation->scopeType === ScopeType::Equipe
                ? (isset($teams[(int) $designation->scopeId]) ? (string) $teams[(int) $designation->scopeId] : null)
                : $designation->scopeId;
            if ($scopeId === null || isset($taken[self::takenKey($designation, $scopeId)])) {
                continue;
            }
            $selected[self::key($designation->role, $designation->scopeType, $scopeId)][] = $designation;
        }

        return $selected;
    }

    private static function takenKey(Designation $designation, string $scopeId): string
    {
        $role = in_array($designation->role, self::CNA_ROLES, true) ? 'CNA' : $designation->role;

        return "$role|{$designation->scopeType->value}|$scopeId|{$designation->matric}";
    }
}
