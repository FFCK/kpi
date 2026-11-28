<?php

namespace App\Tests\Integration;

final class AdminTeamsBulkDeleteTest extends ApiTestCase
{
    private const SUPER_ADMIN = 'TSUPER';

    /** @return array{free:int, engaged:int} */
    private function seed(): array
    {
        $db = $this->beginWrites();
        $club = $db->fetchOne('SELECT Code_club FROM kp_equipe WHERE Code_club IS NOT NULL LIMIT 1');
        $db->executeStatement("INSERT INTO kp_equipe (Libelle, Code_club) VALUES ('(1er Poule Z)', ?)", [$club]);
        $free = (int) $db->lastInsertId();
        $engaged = (int) $db->fetchOne('SELECT Numero FROM kp_competition_equipe LIMIT 1');

        return ['free' => $free, 'engaged' => $engaged];
    }

    public function testUnengagedListFlagsPlaceholdersFirst(): void
    {
        $s = $this->seed();

        $list = $this->requestAs(self::SUPER_ADMIN, 'GET', '/admin/operations/teams/unengaged');

        $byNumero = array_column($list, null, 'numero');
        self::assertTrue($byNumero[$s['free']]['placeholder']);
        self::assertArrayNotHasKey($s['engaged'], $byNumero);
    }

    public function testBulkDeleteRemovesUnengagedTeams(): void
    {
        $s = $this->seed();

        $res = $this->requestAs(self::SUPER_ADMIN, 'POST', '/admin/operations/teams/bulk-delete', ['teamIds' => [$s['free']]]);

        self::assertSame(1, $res['deleted']);
    }

    public function testBulkDeleteRefusesTheWholeBatchIfOneTeamIsEngaged(): void
    {
        $s = $this->seed();

        $this->requestAs(self::SUPER_ADMIN, 'POST', '/admin/operations/teams/bulk-delete', ['teamIds' => [$s['free'], $s['engaged']]], 400);

        $left = (int) static::getContainer()->get(\Doctrine\DBAL\Connection::class)
            ->fetchOne('SELECT COUNT(*) FROM kp_equipe WHERE Numero IN (?, ?)', [$s['free'], $s['engaged']]);
        self::assertSame(2, $left);
    }

    public function testEmptySelectionIsRejected(): void
    {
        $this->requestAs(self::SUPER_ADMIN, 'POST', '/admin/operations/teams/bulk-delete', ['teamIds' => []], 400);
    }
}
