<?php

namespace App\Tests\Unit\Designation;

use App\Designation\Authority;
use App\Designation\Designation;
use App\Designation\PreviousHolders;
use App\Designation\ScopeType;
use PHPUnit\Framework\TestCase;

/** Titulaires de la saison précédente proposés à la reprise (FEATURE_DESIGNATIONS.md D33 ; REP-01 à REP-03, CNA-06). */
final class PreviousHoldersTest extends TestCase
{
    public function testRep01AHolderIsProposedOnTheSameCompetition(): void
    {
        $previous = [self::designation('RC', ScopeType::Competition, 'N1H', 10)];

        self::assertSame(['RC|COMPETITION|N1H' => [10]], self::suggested($previous, []));
    }

    public function testRep02ATeamManagerFollowsTheTeamAndIsDroppedWithoutAnEquivalent(): void
    {
        $previous = [
            self::designation('RESP_EQUIPE', ScopeType::Equipe, '100', 10),
            self::designation('RESP_EQUIPE', ScopeType::Equipe, '101', 11),
        ];

        self::assertSame(['RESP_EQUIPE|EQUIPE|200' => [10]], self::suggested($previous, [], [100 => 200]));
    }

    public function testRep03SomeoneAlreadyDesignatedOnTheScopeIsNotProposed(): void
    {
        $previous = [self::designation('RC', ScopeType::Competition, 'N1H', 10), self::designation('RC', ScopeType::Competition, 'N1H', 11)];
        $current = [self::designation('RC', ScopeType::Competition, 'N1H', 10)];

        self::assertSame(['RC|COMPETITION|N1H' => [11]], self::suggested($previous, $current));
    }

    public function testCna06SomeoneAlreadyInTheCnaIsNotProposedInEitherRole(): void
    {
        $previous = [self::designation('MEMBRE_CNA', ScopeType::Niveau, 'NATIONAL', 10), self::designation('BUREAU_CNA', ScopeType::Niveau, 'NATIONAL', 11)];
        $current = [self::designation('BUREAU_CNA', ScopeType::Niveau, 'NATIONAL', 10)];

        self::assertSame(['BUREAU_CNA|NIVEAU|NATIONAL' => [11]], self::suggested($previous, $current));
    }

    public function testOtherRolesAreNeverProposed(): void
    {
        self::assertSame([], self::suggested([self::designation('R1', ScopeType::Competition, 'N1H', 10)], []));
    }

    /**
     * @param list<Designation> $previous
     * @param list<Designation> $current
     * @param array<int, int>   $teams
     *
     * @return array<string, list<int>>
     */
    private static function suggested(array $previous, array $current, array $teams = []): array
    {
        return array_map(
            static fn (array $designations): array => array_map(static fn (Designation $d): int => $d->matric, $designations),
            PreviousHolders::select($previous, $current, $teams),
        );
    }

    private static function designation(string $role, ScopeType $scope, string $scopeId, int $matric): Designation
    {
        return new Designation(0, '2026', $role, $scope, $scopeId, $matric, null, Authority::Cna);
    }
}
