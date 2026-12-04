<?php

namespace App\Tests\Integration;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Statistiques et exports d'app4 (PAGE_STATISTIQUES.md) sur RCH et RCP 2999 ; les buteurs sur MED 2998, seule
 * compétition dont les buteurs ont une licence dans les fixtures (FEATURE_MATCH_MEDALS.md).
 *
 * Contrat vérifié pour CHAQUE type : la réponse annonce ses colonnes et chaque ligne les fournit toutes — c'est ce que
 * lisent le tableau d'app4 et les exports XLSX / PDF.
 */
final class AdminStatsTest extends ApiTestCase
{
    private const RESTRICTED_TYPES = ['CJouees3', 'CJouees3b', 'LicenciesNationaux', 'CoherenceMatchs'];

    /** @return iterable<string, array{string}> */
    public static function statTypes(): iterable
    {
        foreach ([
            'Buteurs', 'Attaque', 'Defense', 'Cartons', 'CartonsEquipe', 'CartonsCompetition', 'Fairplay', 'FairplayEquipe',
            'Arbitrage', 'ArbitrageEquipe', 'CJouees', 'CJouees2', 'CJouees3', 'CJouees3b', 'CJoueesN', 'CJoueesCF',
            'OfficielsJournees', 'OfficielsMatchs', 'ListeArbitres', 'ListeEquipes', 'ListeJoueurs', 'ListeJoueurs2',
            'ListeSurclassements', 'LicenciesNationaux', 'CoherenceMatchs',
        ] as $type) {
            yield $type => [$type];
        }
    }

    /** @return array<mixed> */
    private function data(string $user, string $type, int $expectedStatus = 200, string $season = '2999', string $competitions = 'RCH,RCP'): array
    {
        return $this->requestAs($user, 'GET', '/admin/stats/data?' . http_build_query([
            'season' => $season, 'type' => $type, 'competitions' => $competitions, 'limit' => 500,
        ]), expectedStatus: $expectedStatus);
    }

    public function testFiltersListSeasonsCompetitionsAndStatTypes(): void
    {
        $filters = $this->requestAs('TEDIT', 'GET', '/admin/stats/filters');

        self::assertSame('2999', $filters['activeSeason']);
        self::assertContains('2998', $filters['seasons']);
        self::assertContains('RCH', array_merge(...array_map(fn (array $g) => self::column($g['options'], 'code'), $filters['competitions'])));
        self::assertContains('performance', self::column($filters['statTypes'], 'category'));
    }

    public function testNoCompetitionGivesAnEmptyTableWithItsColumns(): void
    {
        $body = $this->requestAs('TEDIT', 'GET', '/admin/stats/data?type=Attaque');

        self::assertSame(['competition', 'equipe', 'buts'], $body['columns']);
        self::assertSame([], $body['data']);
        self::assertSame('2999', $body['meta']['season']);
    }

    #[DataProvider('statTypes')]
    public function testEveryRowProvidesTheAnnouncedColumns(string $type): void
    {
        $body = $this->data('TADMIN', $type);

        self::assertNotEmpty($body['columns']);
        self::assertSame(count($body['data']), $body['meta']['count']);
        foreach ($body['data'] as $row) {
            self::assertSame([], array_values(array_diff($body['columns'], array_keys($row))), "$type : colonnes manquantes");
        }
    }

    public function testScorersAreRankedByGoals(): void
    {
        $goals = self::column($this->data('TADMIN', 'Buteurs', season: '2998', competitions: 'MED')['data'], 'buts');

        self::assertNotEmpty($goals);
        $sorted = $goals;
        rsort($sorted);
        self::assertEquals($sorted, $goals);
    }

    public function testRestrictedAnalysesAreDeniedAboveProfile6(): void
    {
        foreach (self::RESTRICTED_TYPES as $type) {
            $this->data('TTEAM', $type, 403);
        }
        $this->client->request('GET', '/admin/stats/export/xlsx?season=2999&type=CoherenceMatchs&competitions[]=RCH', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TTEAM'),
        ]);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testXlsxExportAddsARankingColumnForRankedTypes(): void
    {
        $this->client->request('GET', '/admin/stats/export/xlsx?' . http_build_query([
            'season' => '2998', 'type' => 'Buteurs', 'competitions' => ['MED'], 'title' => 'Buteurs MED',
        ]), server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TADMIN')]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $file = tempnam(sys_get_temp_dir(), 'stats') . '.xlsx';
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        try {
            $sheet = IOFactory::load($file)->getActiveSheet();
            $rows = $sheet->toArray(null, false, false);
        } finally {
            unlink($file);
        }

        self::assertSame('Buteurs MED', $sheet->getTitle());
        self::assertSame('#', $rows[0][0]);
        self::assertCount(1 + count($this->data('TADMIN', 'Buteurs', season: '2998', competitions: 'MED')['data']), $rows);
        self::assertSame(1, (int) $rows[1][0]);
    }
}
