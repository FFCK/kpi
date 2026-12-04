<?php

namespace App\Tests\Integration;

/**
 * CRUD des groupes de compétitions (PAGE_GROUPES.md) : profil 2 pour écrire, profil 1 pour supprimer.
 *
 * Fixtures : section 2 = TSTRES (ordre 1), TSTSCR (2), TSTMED (9), TSTSUS (10) ; TSTRN (section 3) a des compétitions.
 */
final class AdminGroupsTest extends ApiTestCase
{
    /** @return array<string, mixed> */
    private static function group(array $overrides = []): array
    {
        return array_merge([
            'section' => 4, 'ordre' => 50, 'codeNiveau' => 'REG', 'groupe' => 'TSTNEW', 'libelle' => 'Groupe neuf',
            'libelleEn' => 'New group',
        ], $overrides);
    }

    private function groupId(string $code): int
    {
        return (int) $this->beginWrites()->fetchOne('SELECT id FROM kp_groupe WHERE Groupe = ?', [$code]);
    }

    public function testGroupsAreReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/groups', expectedStatus: 403);
    }

    public function testListCountsLinkedCompetitionsAndFilters(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/groups?section=3&search=TSTRN');

        self::assertSame(1, $body['total']);
        self::assertSame('Régional', $body['items'][0]['sectionName']);
        self::assertSame([4, 2], [$body['items'][0]['competitionCount'], $body['items'][0]['distinctCodeCount']], 'TSTRN et TSTRB, sur deux saisons');
    }

    public function testCreationValidatesEveryField(): void
    {
        $body = $this->requestAs('TADMIN', 'POST', '/admin/groups', [
            'section' => 7, 'codeNiveau' => 'XX', 'ordre' => 0, 'groupe' => str_repeat('G', 11), 'libelle' => '',
            'libelleEn' => str_repeat('e', 256),
        ], 400);

        foreach (['Section', 'Niveau', 'Ordre', 'code groupe', 'libellé est', 'libellé EN'] as $error) {
            self::assertStringContainsString($error, $body['message']);
        }
    }

    public function testCreationRejectsADuplicateCodeOrOrder(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/groups', self::group(['groupe' => 'TSTRES']), 422);
        $this->requestAs('TADMIN', 'POST', '/admin/groups', self::group(['section' => 2, 'ordre' => 1]), 422);
    }

    public function testCreationStoresTheGroup(): void
    {
        $db = $this->beginWrites();

        $created = $this->requestAs('TADMIN', 'POST', '/admin/groups', self::group(), 201);

        self::assertSame('Tournoi', $created['sectionName']);
        self::assertSame('Groupe neuf', $db->fetchOne('SELECT Libelle FROM kp_groupe WHERE id = ?', [$created['id']]));
    }

    public function testUpdateOfAnUnknownGroupIsNotFound(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/groups/999999', self::group(), 404);
    }

    public function testRenamingAGroupMovesTheCompetitionReferences(): void
    {
        $id = $this->groupId('TSTRN');
        $db = static::getContainer()->get(\Doctrine\DBAL\Connection::class);

        $this->requestAs('TADMIN', 'PUT', "/admin/groups/$id", self::group(['section' => 3, 'ordre' => 1, 'groupe' => 'TSTRN2']));

        self::assertSame(0, (int) $db->fetchOne("SELECT COUNT(*) FROM kp_competition WHERE Code_ref = 'TSTRN'"));
        self::assertSame(4, (int) $db->fetchOne("SELECT COUNT(*) FROM kp_competition WHERE Code_ref = 'TSTRN2'"));
    }

    public function testUpdateRejectsATakenCodeOrOrderAndInvalidData(): void
    {
        $id = $this->groupId('TSTSCR');

        $this->requestAs('TADMIN', 'PUT', "/admin/groups/$id", self::group(['section' => 2, 'ordre' => 2, 'groupe' => 'TSTRES']), 422);
        $this->requestAs('TADMIN', 'PUT', "/admin/groups/$id", self::group(['section' => 2, 'ordre' => 1, 'groupe' => 'TSTSCR']), 422);
        $this->requestAs('TADMIN', 'PUT', "/admin/groups/$id", self::group(['section' => 0]), 400);
    }

    public function testDeletionIsReservedToTheSuperAdmin(): void
    {
        $this->requestAs('TADMIN', 'DELETE', '/admin/groups/' . $this->groupId('TSTSUT'), expectedStatus: 403);
    }

    public function testAGroupWithCompetitionsCannotBeDeleted(): void
    {
        $body = $this->requestAs('TSUPER', 'DELETE', '/admin/groups/' . $this->groupId('TSTRN'), expectedStatus: 409);

        self::assertStringContainsString('4 compétition(s) liée(s)', $body['message']);
        $this->requestAs('TSUPER', 'DELETE', '/admin/groups/999999', expectedStatus: 404);
    }

    public function testDeletionCompactsTheOrderOfTheSection(): void
    {
        $db = $this->beginWrites();
        $db->executeStatement("INSERT INTO kp_groupe (section, ordre, Code_niveau, Groupe, Libelle) VALUES (4, 1, 'REG', 'TSTDEL', 'À supprimer')");
        $id = (int) $db->lastInsertId();

        $this->requestAs('TSUPER', 'DELETE', "/admin/groups/$id", expectedStatus: 204);

        self::assertSame(9, (int) $db->fetchOne("SELECT ordre FROM kp_groupe WHERE Groupe = 'TSTSUT'"));
    }

    public function testReorderSwapsWithTheNeighbour(): void
    {
        $id = $this->groupId('TSTSCR');
        $db = static::getContainer()->get(\Doctrine\DBAL\Connection::class);

        self::assertSame(['success' => true], $this->requestAs('TADMIN', 'PATCH', "/admin/groups/$id/reorder", ['direction' => 'up']));

        self::assertSame(1, (int) $db->fetchOne('SELECT ordre FROM kp_groupe WHERE id = ?', [$id]));
        self::assertSame(2, (int) $db->fetchOne("SELECT ordre FROM kp_groupe WHERE Groupe = 'TSTRES'"));
    }

    public function testReorderRejectsAnInvalidMove(): void
    {
        $id = $this->groupId('TSTRES');

        $this->requestAs('TADMIN', 'PATCH', "/admin/groups/$id/reorder", ['direction' => 'sideways'], 400);
        $this->requestAs('TADMIN', 'PATCH', "/admin/groups/$id/reorder", ['direction' => 'up'], 400);
        $this->requestAs('TADMIN', 'PATCH', '/admin/groups/999999/reorder', ['direction' => 'down'], 404);
    }
}
