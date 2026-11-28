<?php

namespace App\Tests\Unit\Service;

use App\Service\TeamDuplicateGrouper;
use PHPUnit\Framework\TestCase;

final class TeamDuplicateGrouperTest extends TestCase
{
    private static function team(int $numero, string $libelle, ?string $club, int $usages = 0): array
    {
        return ['numero' => $numero, 'libelle' => $libelle, 'codeClub' => $club, 'club' => $club, 'competitions' => $usages];
    }

    public function testSameNameSameClubIsASameClubGroup(): void
    {
        $groups = TeamDuplicateGrouper::group([
            self::team(1, 'Caen 1', '1401'),
            self::team(2, 'Caen 1', '1401'),
            self::team(3, 'Rouen', '7601'),
        ]);

        self::assertCount(1, $groups);
        self::assertSame(TeamDuplicateGrouper::SAME_CLUB, $groups[0]['kind']);
        self::assertSame([1, 2], array_column($groups[0]['teams'], 'numero'));
    }

    public function testSameNameDifferentClubsIsAnOtherClubGroup(): void
    {
        $groups = TeamDuplicateGrouper::group([
            self::team(1, 'Les Requins', '1401'),
            self::team(2, 'Les Requins', '7601'),
        ]);

        self::assertSame(TeamDuplicateGrouper::OTHER_CLUB, $groups[0]['kind']);
    }

    public function testCaseAccentsAndPunctuationAreIgnored(): void
    {
        $groups = TeamDuplicateGrouper::group([
            self::team(1, 'Élan  Béziers-1', '3401'),
            self::team(2, 'elan beziers 1', '3401'),
        ]);

        self::assertCount(1, $groups);
    }

    public function testUniqueNamesProduceNoGroup(): void
    {
        self::assertSame([], TeamDuplicateGrouper::group([
            self::team(1, 'Caen 1', '1401'),
            self::team(2, 'Caen 2', '1401'),
        ]));
    }

    public function testTeamsAreSortedMostUsedFirstSoItBecomesTheSuggestedTarget(): void
    {
        $groups = TeamDuplicateGrouper::group([
            self::team(5, 'Caen 1', '1401', 1),
            self::team(2, 'Caen 1', '1401', 9),
        ]);

        self::assertSame([2, 5], array_column($groups[0]['teams'], 'numero'));
    }

    public function testMixedGroupIsOtherClub(): void
    {
        $groups = TeamDuplicateGrouper::group([
            self::team(1, 'Caen 1', '1401'),
            self::team(2, 'Caen 1', '1401'),
            self::team(3, 'Caen 1', '7601'),
        ]);

        self::assertSame(TeamDuplicateGrouper::OTHER_CLUB, $groups[0]['kind']);
    }
}
