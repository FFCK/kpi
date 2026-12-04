<?php

namespace App\Tests\Integration;

/**
 * Listes de filtres d'app4 (saisons, compétitions, événements, matchs), bornées au périmètre de l'utilisateur
 * (DROITS_PAR_PROFIL.md).
 *
 * Fixtures : saisons 2999 (active) et 2998 ; TRSFA = saison 2999, TSTRN/TSTRB ; TSCRUT = saison 2997, SCA/SCB/SCC,
 * événement 80 ; l'événement 77 regroupe RCH et RCP (2999), l'événement 80 SCA et SCB (2997).
 */
final class AdminFiltersTest extends ApiTestCase
{
    /** @param array<mixed> $groups @return list<string> */
    private static function codes(array $groups): array
    {
        return array_merge(...array_map(fn (array $g) => self::column($g['competitions'], 'code'), $groups));
    }

    public function testFiltersNeedAnAuthenticatedUser(): void
    {
        $this->client->request('GET', '/admin/filters/seasons');

        self::assertSame(401, $this->client->getResponse()->getStatusCode());
    }

    public function testSeasonsFlagTheActiveOneAndAreLimitedToTheUserScope(): void
    {
        $all = $this->requestAs('TADMIN', 'GET', '/admin/filters/seasons');
        $scoped = $this->requestAs('TRSFP', 'GET', '/admin/filters/seasons');

        self::assertSame('2999', $all['activeSeason']);
        self::assertSame(['2999', '2998'], self::column($all['seasons'], 'code'));
        self::assertSame([['code' => '2998', 'active' => false]], $scoped['seasons']);
        self::assertNull($scoped['activeSeason']);
    }

    public function testCompetitionsOfTheActiveSeasonAreGroupedBySection(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/filters/competitions');

        self::assertSame('2999', $body['season']);
        $bySection = array_column($body['groups'], null, 'sectionLabel');
        self::assertContains('RCH', self::column($bySection['Competitions_Nationales']['competitions'], 'code'));
        self::assertContains('TSTRN', self::column($bySection['Competitions_Regionales']['competitions'], 'code'));
    }

    public function testCompetitionsAreLimitedToTheUserScope(): void
    {
        $body = $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions?season=2999');

        self::assertEqualsCanonicalizing(['TSTRN', 'TSTRB'], self::codes($body['groups']));
        $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions?season=2998', expectedStatus: 403);
    }

    public function testAllSeasonsKeepsTheLatestSeasonOfEachCompetition(): void
    {
        $scoped = $this->requestAs('TRSFP', 'GET', '/admin/filters/competitions?allSeasons=1');
        $all = $this->requestAs('TADMIN', 'GET', '/admin/filters/competitions?allSeasons=1');

        $seasons = array_column(array_merge(...array_column($scoped['groups'], 'competitions')), 'season', 'code');
        ksort($seasons);
        self::assertSame(['TSTRB' => '2998', 'TSTRN' => '2998'], $seasons);
        self::assertArrayNotHasKey('season', $all);
        self::assertContains('SCA', self::codes($all['groups']));
    }

    public function testAListOfSeasonsIsIntersectedWithTheUserScope(): void
    {
        $body = $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions?seasons=2998|2999');

        self::assertSame(['2999'], array_values(array_unique(array_column(array_merge(...array_column($body['groups'], 'competitions')), 'season'))));
        self::assertSame(['groups' => []], $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions?seasons=2998'));
        self::assertSame(['groups' => []], $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions?seasons=|'));
    }

    public function testEventsAreFilteredBySeasonCompetitionsAndScope(): void
    {
        $bySeason = $this->requestAs('TADMIN', 'GET', '/admin/filters/events?season=2999&competitions=RCP');
        $scrutineer = $this->requestAs('TSCRUT', 'GET', '/admin/filters/events');

        self::assertContains(77, self::column($bySeason['events'], 'id'));
        self::assertSame([80], self::column($scrutineer['events'], 'id'));
        self::assertSame(['events' => []], $this->requestAs('TRSFA', 'GET', '/admin/filters/events?competitions=RCH'));
    }

    public function testMatchIdsOfACompetition(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/filters/match-ids?season=2999&competition=RCP');

        self::assertCount(4, $body['matchIds']);
        $this->requestAs('TADMIN', 'GET', '/admin/filters/match-ids?season=2999', expectedStatus: 400);
        $this->requestAs('TRSFA', 'GET', '/admin/filters/match-ids?season=2999&competition=RCP', expectedStatus: 403);
    }

    public function testCompetitionsOfAnEvent(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/filters/event-competitions?eventId=77');
        $scoped = $this->requestAs('TSCRUT', 'GET', '/admin/filters/event-competitions?eventId=80');

        self::assertSame(['RCH', 'RCP'], self::column($body['competitions'], 'code'));
        self::assertSame(['SCA', 'SCB'], self::column($scoped['competitions'], 'code'));
        $this->requestAs('TADMIN', 'GET', '/admin/filters/event-competitions', expectedStatus: 400);
        $this->requestAs('TSCRUT', 'GET', '/admin/filters/event-competitions?eventId=77', expectedStatus: 403);
    }

    public function testCompetitionSearchUsesTheLatestSeasonByDefault(): void
    {
        self::assertSame([], $this->requestAs('TADMIN', 'GET', '/admin/filters/competitions-search?query=T'));
        $latest = $this->requestAs('TADMIN', 'GET', '/admin/filters/competitions-search?query=TSTRN');
        $past = $this->requestAs('TADMIN', 'GET', '/admin/filters/competitions-search?query=TSTRN&season=2998');

        self::assertSame([['code' => 'TSTRN', 'libelle' => 'Régionale à renommer', 'season' => '2999']], $latest);
        self::assertSame('2998', $past[0]['season']);
    }

    public function testCompetitionSearchStaysInsideTheUserScope(): void
    {
        self::assertSame([], $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions-search?query=RC'));
        self::assertSame([], $this->requestAs('TRSFA', 'GET', '/admin/filters/competitions-search?query=TSTRN&season=2998'));
        self::assertSame(['TSTRB'], self::column($this->requestAs('TRSFA', 'GET', '/admin/filters/competitions-search?query=TSTRB'), 'code'));
    }
}
