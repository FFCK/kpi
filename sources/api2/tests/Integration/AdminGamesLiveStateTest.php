<?php

namespace App\Tests\Integration;

use App\Service\ScoringLiveService;

/**
 * While a match is scored at the console, kp_match is not written before the closure: the
 * games list, the game detail and the status badge must read scoring_live_state
 * (PAGE_SCORING.md §0.2, PAGE_MATCHS.md §8.4).
 */
final class AdminGamesLiveStateTest extends ApiTestCase
{
    private const ADMIN = 'TADMIN';
    private const MATCH = 9404;
    private const GAMEDAY = 9202;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->beginWrites();
        $connection->executeStatement('DELETE FROM scoring_live_state WHERE id_match = ?', [self::MATCH]);
        $connection->executeStatement(
            "UPDATE kp_match SET Statut = 'ATT', Periode = NULL, ScoreDetailA = NULL, ScoreDetailB = NULL, Validation = '' WHERE Id = ?",
            [self::MATCH]
        );
    }

    private function scoreAtTheConsole(): void
    {
        /** @var ScoringLiveService $live */
        $live = static::getContainer()->get(ScoringLiveService::class);
        foreach (['Statut' => 'ON', 'Periode' => 'M2', 'ScoreDetailA' => '3', 'ScoreDetailB' => '2'] as $param => $value) {
            $live->setParam(self::MATCH, $param, $value);
        }
    }

    /** @return array<string,mixed> */
    private function listedGame(): array
    {
        $res = $this->requestAs(self::ADMIN, 'GET', '/admin/games?journee=' . self::GAMEDAY . '&limit=0');
        $games = array_column($res['games'], null, 'id');

        return $games[self::MATCH];
    }

    /** @param array<string,mixed> $game */
    private static function liveValues(array $game): array
    {
        return [$game['statut'], $game['periode'], (string) $game['scoreDetailA'], (string) $game['scoreDetailB']];
    }

    public function testTheGamesListShowsTheLiveState(): void
    {
        $this->scoreAtTheConsole();

        self::assertSame(['ON', 'M2', '3', '2'], self::liveValues($this->listedGame()));
    }

    public function testTheGameDetailShowsTheLiveState(): void
    {
        $this->scoreAtTheConsole();

        $game = $this->requestAs(self::ADMIN, 'GET', '/admin/games/' . self::MATCH);

        self::assertSame(['ON', 'M2', '3', '2'], self::liveValues($game));
    }

    public function testAMatchNeverScoredAtTheConsoleShowsKpMatch(): void
    {
        self::assertSame(['ATT', null, '', ''], self::liveValues($this->listedGame()));
    }

    public function testTheStatusBadgeCyclesFromTheLiveStatus(): void
    {
        $this->scoreAtTheConsole();

        $res = $this->requestAs(self::ADMIN, 'PATCH', '/admin/games/' . self::MATCH . '/statut');

        self::assertSame(['END', 'M2'], [$res['statut'], $res['periode']]);
    }
}
