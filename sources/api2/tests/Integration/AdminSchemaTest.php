<?php

namespace App\Tests\Integration;

/**
 * Schéma d'une compétition (PAGE_SCHEMA.md) : lecture ouverte au profil 8, bornée aux compétitions de l'utilisateur.
 *
 * Fixtures : RCP 2999 = poules A (9211) et B (9213) au tour 1, finale (9212) au tour 2 ; TRSFA est limité à TSTRN/TSTRB.
 */
final class AdminSchemaTest extends ApiTestCase
{
    public function testSchemaNeedsASeasonAndACompetition(): void
    {
        $this->requestAs('TEDIT', 'GET', '/admin/schema?season=2999', expectedStatus: 400);
    }

    public function testSchemaIsReadableByAViewerProfile(): void
    {
        $schema = $this->requestAs('TVIEW', 'GET', '/admin/schema?season=2999&competition=RCP');

        self::assertSame(2, $schema['stages']);
        self::assertSame(4, $schema['totalMatches']);
        self::assertEqualsCanonicalizing([9211, 9212, 9213], self::column($schema['phases'], 'idJournee'));
    }

    public function testACompetitionOutsideTheUserScopeIsDenied(): void
    {
        $this->requestAs('TRSFA', 'GET', '/admin/schema?season=2999&competition=RCP', expectedStatus: 403);
    }

    public function testAnUnknownCompetitionIsNotFound(): void
    {
        $this->requestAs('TEDIT', 'GET', '/admin/schema?season=2999&competition=NOPE', expectedStatus: 404);
    }
}
