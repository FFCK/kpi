<?php

namespace App\Tests\Unit\Service;

use App\Service\PlaceholderTeamName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlaceholderTeamNameTest extends TestCase
{
    #[DataProvider('placeholders')]
    public function testBracketPlaceholdersAreDetected(string $name): void
    {
        self::assertTrue(PlaceholderTeamName::matches($name));
    }

    public static function placeholders(): iterable
    {
        foreach (['(1er Poule A)', '1er Poule A', '2eme Poule B', '3ème poule haute', '(Perdant match 41)',
            'Vainqueur match 21', '(3e Vainqueur barrage) ', '(4e poule B)'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('realTeams')]
    public function testRealTeamsAreNotFlagged(string $name): void
    {
        self::assertFalse(PlaceholderTeamName::matches($name));
    }

    public static function realTeams(): iterable
    {
        foreach (['Avranches I', 'Vertou II', 'Poulenc Sports', 'CR Bretagne I JH', 'Les Guêpes Y'] as $name) {
            yield $name => [$name];
        }
    }
}
