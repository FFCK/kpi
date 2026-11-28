<?php

namespace App\Service;

/**
 * Groups teams that look like duplicates: same name once case, accents and punctuation are ignored.
 *
 * Pure (no database): the caller supplies the rows, see TeamOperationsService::findDuplicates().
 */
final class TeamDuplicateGrouper
{
    public const SAME_CLUB = 'same_club';
    public const OTHER_CLUB = 'other_club';

    /**
     * @param list<array{numero:int, libelle:string, codeClub:?string, club:?string, competitions:int}> $teams
     * @return list<array{name:string, kind:string, teams:list<array>}>
     */
    public static function group(array $teams): array
    {
        $byName = [];
        foreach ($teams as $team) {
            $byName[self::normalize($team['libelle'])][] = $team;
        }

        $groups = [];
        foreach ($byName as $members) {
            if (count($members) < 2) {
                continue;
            }
            usort($members, static fn (array $a, array $b): int => [$b['competitions'], $a['numero']] <=> [$a['competitions'], $b['numero']]);
            $clubs = array_unique(array_column($members, 'codeClub'));
            $groups[] = [
                'name' => $members[0]['libelle'],
                'kind' => count($clubs) === 1 ? self::SAME_CLUB : self::OTHER_CLUB,
                'teams' => $members,
            ];
        }

        usort($groups, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $groups;
    }

    private static function normalize(string $name): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name) ?: mb_strtolower($name);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }
}
