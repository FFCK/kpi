<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Pupitre TV (PAGE_TV_CONTROL_PANEL.md) : voies, libellés et scénarios, profil 2 minimum.
 *
 * Fixtures : événements publiés 42, 77, 79, 9001, 9003 ; l'événement 77 a des matchs RCH et RCP les 2999-04-01/02.
 */
final class AdminTvTest extends ApiTestCase
{
    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testTvIsReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/tv/events', expectedStatus: 403);
    }

    public function testOnlyPublishedEventsAreOffered(): void
    {
        $ids = self::column($this->requestAs('TADMIN', 'GET', '/admin/tv/events'), 'id');

        self::assertContains(77, $ids);
        self::assertNotContains(78, $ids);
    }

    public function testMatchesOfAnEventWithTheirFilters(): void
    {
        $all = $this->requestAs('TADMIN', 'GET', '/admin/tv/matches?eventId=77');
        $oneDay = $this->requestAs('TADMIN', 'GET', '/admin/tv/matches?eventId=77&date=2999-04-02&competition=RCP');

        self::assertSame(['2999-04-01', '2999-04-02'], $all['dates']);
        self::assertSame('2999', $all['season']);
        self::assertNotEmpty($all['teams']);
        self::assertSame(['RCP'], $oneDay['competitions']);
        self::assertSame(['2999-04-02'], array_values(array_unique(self::column($oneDay['matches'], 'dateMatch'))));
        $this->requestAs('TADMIN', 'GET', '/admin/tv/matches', expectedStatus: 400);
    }

    public function testActivatingAChannelStoresItsUrl(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'POST', '/admin/tv/activate', ['voie' => 3, 'url' => 'live/score.php?match=9404']);
        $this->requestAs('TADMIN', 'POST', '/admin/tv/activate', ['voie' => 3, 'url' => 'live/score.php?match=9405']);

        self::assertSame(
            ['Url' => 'live/score.php?match=9405', 'intervalle' => 10000],
            $this->db()->fetchAssociative('SELECT Url, intervalle FROM kp_tv WHERE Voie = 3')
        );
    }

    public function testBlankingAChannelPointsItToTheEmptyPage(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'POST', '/admin/tv/blank', ['voie' => 4, 'css' => 'dark mode']);

        self::assertSame('live/tv2.php?show=empty&css=dark+mode', $this->db()->fetchOne('SELECT Url FROM kp_tv WHERE Voie = 4'));
    }

    public function testChannelCommandsValidateTheirInput(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/tv/activate', ['voie' => 0, 'url' => 'x'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/tv/activate', ['voie' => 1], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/tv/blank', [], 400);
    }

    public function testLabelsAreUpsertedAndAnEmptyLabelDeletesIt(): void
    {
        $this->beginWrites();
        $this->requestAs('TADMIN', 'PUT', '/admin/tv/labels', [
            'channels' => [['number' => 1, 'label' => 'Terrain 1'], ['number' => 2, 'label' => 'Terrain 2'], ['number' => 0, 'label' => 'ignoré']],
            'scenarios' => [['number' => 1, 'label' => 'Avant-match']],
        ]);

        $this->requestAs('TADMIN', 'PUT', '/admin/tv/labels', ['channels' => [['number' => 2, 'label' => ''], ['number' => 1, 'label' => 'Central']]]);

        self::assertSame([
            'channels' => [['number' => 1, 'label' => 'Central']],
            'scenarios' => [['number' => 1, 'label' => 'Avant-match']],
        ], $this->requestAs('TADMIN', 'GET', '/admin/tv/labels'));
    }

    public function testScenarioHasNineScenesWithDefaults(): void
    {
        $this->beginWrites();
        $this->requestAs('TADMIN', 'PUT', '/admin/tv/scenario/2', ['scenes' => [
            ['voie' => 201, 'url' => 'live/a.php', 'intervalle' => 5000],
            ['voie' => 0, 'url' => 'ignorée'],
        ]]);
        $this->requestAs('TADMIN', 'PUT', '/admin/tv/scenario/2', ['scenes' => [['voie' => 201, 'url' => 'live/b.php', 'intervalle' => 6000]]]);

        $scenario = $this->requestAs('TADMIN', 'GET', '/admin/tv/scenario/2');

        self::assertCount(9, $scenario['scenes']);
        self::assertSame(['voie' => 201, 'url' => 'live/b.php', 'intervalle' => 6000], $scenario['scenes'][0]);
        self::assertSame(['voie' => 202, 'url' => '', 'intervalle' => 10000], $scenario['scenes'][1]);
    }

    public function testScenarioNumberMustBeBetween1And9(): void
    {
        $this->requestAs('TADMIN', 'GET', '/admin/tv/scenario/10', expectedStatus: 400);
        $this->requestAs('TADMIN', 'PUT', '/admin/tv/scenario/0', ['scenes' => []], 400);
    }
}
