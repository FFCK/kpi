<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Copie de la structure d'une compétition (PAGE_COPIE_COMPETITION.md) : profil 2 minimum.
 *
 * Fixtures : RCH (CHPT, 4 équipes, 5 matchs) et RCP (CP, 4 équipes, journées 9211/9213 « Poule » de niveau 1 et
 * 9212 « Finale », 4 matchs) en 2999 ; TSTCH 2999 existe sans match et sert de destination.
 */
final class AdminCompetitionCopyTest extends ApiTestCase
{
    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testCopyIsReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/competitions/-options?season=2999', expectedStatus: 403);
    }

    public function testSchemasNeedATeamCount(): void
    {
        $this->requestAs('TADMIN', 'GET', '/admin/competitions/-schemas', expectedStatus: 400);
    }

    public function testSchemasListCompetitionsWithMatchesForThatTeamCount(): void
    {
        $bySeason = $this->requestAs('TADMIN', 'GET', '/admin/competitions/-schemas?nbEquipes=4')['schemas'];
        $byMatches = $this->requestAs('TADMIN', 'GET', '/admin/competitions/-schemas?nbEquipes=4&tri=matchs')['schemas'];
        $cupsOnly = $this->requestAs('TADMIN', 'GET', '/admin/competitions/-schemas?nbEquipes=4&type=CP')['schemas'];

        self::assertContains('RCH', self::column($bySeason, 'code'));
        self::assertSame(['RCH', 5], [$byMatches[0]['code'], $byMatches[0]['nbMatchs']]);
        self::assertSame(['CP'], array_values(array_unique(self::column($cupsOnly, 'codeTypeclt'))));
        self::assertContains('RCP', self::column($cupsOnly, 'code'));
    }

    public function testCopyDetailPrefillsFromTheFirstGameday(): void
    {
        $detail = $this->requestAs('TADMIN', 'GET', '/admin/competitions/2999/RCP/copy-detail');

        self::assertSame(4, $detail['nbMatchs']);
        self::assertSame([9211, 9212, 9213], self::column($detail['journees'], 'id'));
        self::assertSame(['2999-04-01', 'Rivecity'], [$detail['prefill']['dateDebut'], $detail['prefill']['lieu']]);
        $this->requestAs('TADMIN', 'GET', '/admin/competitions/2999/NOPE/copy-detail', expectedStatus: 404);
    }

    public function testCopyDetailOfACompetitionWithoutGamedayHasAnEmptyPrefill(): void
    {
        $detail = $this->requestAs('TADMIN', 'GET', '/admin/competitions/2999/RMU/copy-detail');

        self::assertSame([], $detail['journees']);
        self::assertNull($detail['prefill']['dateDebut']);
    }

    public function testOptionsAreGroupedBySection(): void
    {
        $groups = $this->requestAs('TADMIN', 'GET', '/admin/competitions/-options?season=2999')['groups'];

        self::assertSame('International', $groups[0]['label']);
        self::assertContains('RCH', array_merge(...array_map(fn (array $g) => self::column($g['options'], 'code'), $groups)));
        $this->requestAs('TADMIN', 'GET', '/admin/competitions/-options', expectedStatus: 400);
    }

    public function testCopyValidatesOriginAndDestination(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/competitions/-copy', ['originSeason' => '2999'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/competitions/-copy', [
            'originSeason' => '2999', 'originCompetition' => 'RCP', 'destinationSeason' => '2999', 'destinationCompetition' => 'NOPE',
        ], 404);
        $this->requestAs('TADMIN', 'POST', '/admin/competitions/-copy', [
            'originSeason' => '2999', 'originCompetition' => 'RMU', 'destinationSeason' => '2999', 'destinationCompetition' => 'TSTCH',
        ], 400);
    }

    public function testCopyDuplicatesGamedaysAndMatchesShiftedToTheNewDate(): void
    {
        $this->beginWrites();

        $body = $this->requestAs('TADMIN', 'POST', '/admin/competitions/-copy', [
            'originSeason' => '2999', 'originCompetition' => 'RCP',
            'destinationSeason' => '2999', 'destinationCompetition' => 'TSTCH',
            'dateDebut' => '2999-04-08', 'lieu' => 'Lacville', 'initPremierTour' => true,
        ], 201);

        self::assertSame(['success' => true, 'journeesCreated' => 3, 'matchsCreated' => 4], $body);
        $copied = $this->db()->fetchAllAssociative(
            "SELECT j.Phase, j.Lieu, m.Libelle, m.Date_match FROM kp_match m JOIN kp_journee j ON j.Id = m.Id_journee
             WHERE j.Code_competition = 'TSTCH' AND j.Code_saison = '2999' ORDER BY j.Id, m.Id"
        );
        self::assertSame(['Phase' => 'Poule A', 'Lieu' => 'Lacville', 'Libelle' => '[T1/T2]', 'Date_match' => '2999-04-08'], $copied[0]);
        self::assertSame('[V11-P12]', $copied[2]['Libelle'], 'les matchs du tour final gardent leur codage');
    }

    public function testCommentsAreUpdated(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'PATCH', '/admin/competitions/2999/RCH/comments', ['commentaires' => 'Note']);

        self::assertSame('Note', $this->db()->fetchOne("SELECT commentairesCompet FROM kp_competition WHERE Code = 'RCH' AND Code_saison = '2999'"));
        $this->requestAs('TADMIN', 'PATCH', '/admin/competitions/2999/NOPE/comments', ['commentaires' => 'x'], 404);
    }
}
