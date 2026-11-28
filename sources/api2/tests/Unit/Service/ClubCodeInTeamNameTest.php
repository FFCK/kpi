<?php

namespace App\Tests\Unit\Service;

use App\Service\ClubCodeInTeamName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClubCodeInTeamNameTest extends TestCase
{
    #[DataProvider('flagged')]
    public function testImportResiduesAreFlagged(string $name, ?string $club): void
    {
        self::assertTrue(ClubCodeInTeamName::matches($name, $club));
    }

    public static function flagged(): iterable
    {
        yield 'own code + dash' => ['3512 - Acigné VII', '3512'];
        yield 'dash without spaces' => ['4415-Saint-Nazaire V', '4415'];
        yield 'departmental committee' => ['44CD - CD Loire-Atlantique II ', '44CD'];
        yield 'regional committee, no dash' => ['CR04 CR Pays de Loire 18 ', 'CR11'];
        yield 'regional committee, dash' => ['CR07 - Bretagne II F', 'CR03'];
        yield 'own code, other separator' => ['5006 Avranches 15 II', '5006'];
    }

    #[DataProvider('clean')]
    public function testRealNamesAreNotFlagged(string $name, ?string $club): void
    {
        self::assertFalse(ClubCodeInTeamName::matches($name, $club));
    }

    public static function clean(): iterable
    {
        yield ['Avranches 15 II', '5006'];
        yield ['CR Bretagne I JH', 'CR03'];
        yield ['2024 Open', '5006'];
        yield ['Vertou II', null];
    }
}
