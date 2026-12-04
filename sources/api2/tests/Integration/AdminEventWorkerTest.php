<?php

namespace App\Tests\Integration;

/**
 * Pilotage du worker de cache des événements (PAGE_EVENT_CACHE_MANAGER.md) : profil 2 minimum.
 *
 * Fixtures : événement 77, le 2999-04-01 : terrain 1 = 9404 (ON, 09:00) puis 9411 (END, 14:00) ;
 * terrain 2 = 9405 (ATT, 09:40) puis 9413 (END, 14:00).
 */
final class AdminEventWorkerTest extends ApiTestCase
{
    private const EVENT = 77;

    /** @return array<string, mixed> */
    private function start(array $overrides = []): array
    {
        return $this->requestAs('TADMIN', 'POST', '/admin/events/worker/start', array_merge([
            'idEvent' => self::EVENT, 'dateEvent' => '2999-04-01', 'hourEvent' => '09:30',
        ], $overrides));
    }

    public function testWorkerIsReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/events/worker/status', expectedStatus: 403);
    }

    public function testStartValidatesItsInput(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/events/worker/start', ['idEvent' => self::EVENT], 400);
        $this->client->request('POST', '/admin/events/worker/start', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TADMIN'),
        ], content: 'not json');

        self::assertSame(400, $this->client->getResponse()->getStatusCode());
    }

    public function testStartCreatesARunningConfigWithDefaults(): void
    {
        $this->beginWrites();

        $config = $this->start();

        self::assertSame(['status' => 'running', 'hourEvent' => '09:30:00', 'offsetEvent' => 15, 'pitchEvent' => 4, 'delayEvent' => 10], [
            'status' => $config['status'], 'hourEvent' => $config['hourEvent'], 'offsetEvent' => $config['offsetEvent'],
            'pitchEvent' => $config['pitchEvent'], 'delayEvent' => $config['delayEvent'],
        ]);
        self::assertTrue($config['isHealthy']);
        self::assertSame([self::EVENT], self::column($this->requestAs('TADMIN', 'GET', '/admin/events/worker/status'), 'idEvent'));
    }

    public function testRestartingReusesTheActiveConfig(): void
    {
        $this->beginWrites();
        $first = $this->start();

        $second = $this->start(['hourEvent' => '14:00:00', 'offsetEvent' => 5]);

        self::assertSame($first['id'], $second['id']);
        self::assertSame('14:00:00', $second['hourEventInitial']);
        self::assertSame(0, $second['executionCount']);
    }

    public function testPauseResumeAndStop(): void
    {
        $this->beginWrites();
        $this->start();

        self::assertSame(['paused'], self::column($this->requestAs('TADMIN', 'POST', '/admin/events/worker/77/pause'), 'status'));
        self::assertSame(['running'], self::column($this->requestAs('TADMIN', 'POST', '/admin/events/worker/77/resume'), 'status'));
        self::assertSame([], $this->requestAs('TADMIN', 'POST', '/admin/events/worker/77/stop'));
    }

    public function testStopAllStopsEveryActiveConfig(): void
    {
        $this->beginWrites();
        $this->start();
        $this->start(['idEvent' => 79]);

        self::assertSame([], $this->requestAs('TADMIN', 'POST', '/admin/events/worker/stop'));
    }

    public function testUpdateChangesTheTimingOfTheActiveConfig(): void
    {
        $this->beginWrites();
        $this->start();

        $config = $this->requestAs('TADMIN', 'PATCH', '/admin/events/worker/77', ['offsetEvent' => 30, 'pitchEvent' => 2, 'delayEvent' => 5]);

        self::assertSame([30, 2, 5], [$config['offsetEvent'], $config['pitchEvent'], $config['delayEvent']]);
    }

    public function testUpdateNeedsAFieldAndAnActiveConfig(): void
    {
        $this->requestAs('TADMIN', 'PATCH', '/admin/events/worker/77', [], 400);
        $this->requestAs('TADMIN', 'PATCH', '/admin/events/worker/77', ['offsetEvent' => 5], 404);
    }

    public function testDatesListTheFirstMatchOfEachDay(): void
    {
        self::assertSame([
            ['dateMatch' => '2999-04-01', 'heureMatch' => '09:00'],
            ['dateMatch' => '2999-04-02', 'heureMatch' => '10:00'],
        ], $this->requestAs('TADMIN', 'GET', '/admin/events/worker/77/dates'));
    }

    public function testMonitorPicksTheCurrentAndNextGameOfEachPitch(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/events/worker/77/monitor?dateEvent=2999-04-01&hourEvent=09:30&offsetEvent=15&pitchEvent=2');

        self::assertSame(['currentTime' => '09:30', 'workingTime' => '09:45'], $body['time']);
        [$pitch1, $pitch2] = $body['pitches'];
        self::assertSame([9404, null], [$pitch1['game'], $pitch1['next']['id']]);
        self::assertSame([null, 9405], [$pitch2['game'], $pitch2['next']['id']]);
    }

    public function testMonitorNeedsADateAndAnHour(): void
    {
        $this->requestAs('TADMIN', 'GET', '/admin/events/worker/77/monitor?dateEvent=2999-04-01', expectedStatus: 400);
    }
}
