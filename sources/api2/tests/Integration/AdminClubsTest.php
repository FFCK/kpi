<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Fiche club, équipes et création de clubs / comités départementaux (PAGE_CLUBS.md).
 *
 * Fixtures : clubs C001–C012 et C099, comités CDT33 et CDT64 (région CRT) ; C001 a les équipes 101 et 105.
 */
final class AdminClubsTest extends ApiTestCase
{
    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testSearchNeedsTwoCharactersOrACascadeFilter(): void
    {
        self::assertSame([], $this->requestAs('TEDIT', 'GET', '/admin/clubs/search-all?q=C'));
    }

    public function testSearchMatchesEveryWordIgnoringHyphens(): void
    {
        $clubs = $this->requestAs('TEDIT', 'GET', '/admin/clubs/search-all?q=Saint%20Malo');

        self::assertSame(['C003'], self::column($clubs, 'code'));
    }

    public function testSearchCascadesOnTheDepartmentOrTheRegion(): void
    {
        $byDept = $this->requestAs('TEDIT', 'GET', '/admin/clubs/search-all?dept_code=CDT64&limit=50');
        $byRegion = $this->requestAs('TEDIT', 'GET', '/admin/clubs/search-all?region_code=CRT&limit=50');

        self::assertSame(['CDT64'], array_values(array_unique(self::column($byDept, 'codeComiteDep'))));
        self::assertCount(13, $byRegion);
    }

    public function testMapListsClubsWithACoordinate(): void
    {
        $codes = self::column($this->requestAs('TEDIT', 'GET', '/admin/clubs/map')['clubs'], 'code');

        self::assertContains('C001', $codes);
        self::assertNotContains('C002', $codes);
        self::assertNotContains('C003', $codes, 'coordonnée vide');
    }

    public function testDetailOfAClub(): void
    {
        $club = $this->requestAs('TEDIT', 'GET', '/admin/clubs/C001');

        self::assertSame('CDT33', $club['codeComiteDep']);
        self::assertSame('img/KIP/logo/C001-logo.png', $club['logo']);
        $this->requestAs('TEDIT', 'GET', '/admin/clubs/ZZZ', expectedStatus: 404);
    }

    public function testTeamsOfAClub(): void
    {
        $teams = $this->requestAs('TEDIT', 'GET', '/admin/clubs/C001/teams')['teams'];

        self::assertEqualsCanonicalizing([101, 105], self::column($teams, 'numero'));
        $this->requestAs('TEDIT', 'GET', '/admin/clubs/ZZZ/teams', expectedStatus: 404);
    }

    public function testTeamDetailListsItsCompetitions(): void
    {
        $team = $this->requestAs('TEDIT', 'GET', '/admin/teams/101');

        self::assertSame('C001', $team['codeClub']);
        self::assertNotEmpty($team['competitions']);
        $this->requestAs('TEDIT', 'GET', '/admin/teams/999999', expectedStatus: 404);
    }

    public function testWritesAreReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'PATCH', '/admin/clubs/C001', ['www' => 'x'], 403);
        $this->requestAs('TDIV', 'POST', '/admin/clubs', ['code' => 'C100'], 403);
        $this->requestAs('TDIV', 'POST', '/admin/departmental-committees', ['code' => 'CDT40'], 403);
    }

    public function testUpdateWritesOnlyTheGivenFields(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'PATCH', '/admin/clubs/C002', ['postal' => ' 1 rue Test ', 'www' => 'https://c002.test', 'email' => 'c002@example.test', 'coord' => '43.3, -1.4']);

        self::assertSame(
            ['Postal' => '1 rue Test', 'www' => 'https://c002.test', 'Coord' => '43.3, -1.4', 'Coord2' => '43.3, -1.4'],
            $this->db()->fetchAssociative('SELECT Postal, www, Coord, Coord2 FROM kp_club WHERE Code = ?', ['C002'])
        );
    }

    public function testUpdateNeedsAnExistingClubAndAField(): void
    {
        $this->requestAs('TADMIN', 'PATCH', '/admin/clubs/ZZZ', ['www' => 'x'], 404);
        $this->requestAs('TADMIN', 'PATCH', '/admin/clubs/C002', [], 400);
    }

    public function testCreationValidatesCodeLabelAndCommittee(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/clubs', ['code' => 'C100'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/clubs', ['code' => 'C100', 'libelle' => 'Club Cent'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/clubs', ['code' => 'C100', 'libelle' => 'Club Cent', 'codeComiteDep' => 'ZZ'], 422);
        $this->requestAs('TADMIN', 'POST', '/admin/clubs', ['code' => 'C001', 'libelle' => 'Doublon', 'codeComiteDep' => 'CDT33'], 409);
    }

    public function testCreationAddsTheClubAndItsFirstTeam(): void
    {
        $this->beginWrites();

        $body = $this->requestAs('TADMIN', 'POST', '/admin/clubs', [
            'code' => 'C100', 'libelle' => 'Club Cent', 'codeComiteDep' => 'CDT33', 'equipe' => ['libelle' => 'Cent 1'],
        ], 201);

        self::assertSame('C100', $body['code']);
        self::assertSame('Cent 1', $this->db()->fetchOne("SELECT Libelle FROM kp_equipe WHERE Code_club = 'C100'"));
    }

    public function testDepartmentalCommitteeCreation(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'POST', '/admin/departmental-committees', ['code' => 'CDT40', 'libelle' => 'CD 40', 'codeComiteReg' => 'CRT'], 201);

        self::assertSame('CRT', $this->db()->fetchOne("SELECT Code_comite_reg FROM kp_cd WHERE Code = 'CDT40'"));
    }

    public function testDepartmentalCommitteeValidation(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/departmental-committees', ['code' => 'CDT40'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/departmental-committees', ['code' => 'CDT40', 'libelle' => 'CD 40'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/departmental-committees', ['code' => 'CDT40', 'libelle' => 'CD 40', 'codeComiteReg' => 'ZZ'], 422);
        $this->requestAs('TADMIN', 'POST', '/admin/departmental-committees', ['code' => 'CDT33', 'libelle' => 'CD 33', 'codeComiteReg' => 'CRT'], 409);
    }
}
