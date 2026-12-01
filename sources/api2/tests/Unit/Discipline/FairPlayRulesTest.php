<?php

namespace App\Tests\Unit\Discipline;

use App\Discipline\CardColor;
use App\Discipline\FairPlayRules;
use App\Discipline\FairPlayRulesDescriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Fair-play scale of the statistics (FEATURE_CARTON_NOIR.md § 6.2). */
final class FairPlayRulesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function seasons(): iterable
    {
        yield 'an old season' => ['2010'];
        yield '2026' => ['2026'];
        yield '2027, new scale not decided yet' => ['2027'];
    }

    #[DataProvider('seasons')]
    public function testTheHistoricalScaleStillAppliesToEverySeason(string $season): void
    {
        $rules = FairPlayRules::forSeason($season);

        self::assertSame(1, $rules->version);
        self::assertSame(
            ['V' => 1, 'J' => 2, 'R' => 4, 'D' => 4],
            array_combine(
                array_map(static fn (CardColor $card): string => $card->value, CardColor::cases()),
                array_map(static fn (CardColor $card): int => $rules->pointsOf($card), CardColor::cases()),
            ),
        );
    }

    public function testTheSqlExpressionGivesThePointsOfEachCardAndNothingForAGoal(): void
    {
        self::assertSame(
            "CASE b.Id_evt_match WHEN 'V' THEN 1 WHEN 'J' THEN 2 WHEN 'R' THEN 4 WHEN 'D' THEN 4 ELSE 0 END",
            FairPlayRules::forSeason('2026')->sqlPoints('b.Id_evt_match'),
        );
    }

    public function testTheScaleIsDescribedForTheRulesCatalogPdf(): void
    {
        $description = (new FairPlayRulesDescriber())->describe('2027');

        self::assertSame('v1 (toutes les saisons)', $description->version);
        $rows = $description->sections[1]['rows'];
        self::assertSame(['vert' => 1, 'jaune' => 2, 'rouge' => 4, 'noir' => 4], array_column($rows, 'points', 'card'));
    }
}
