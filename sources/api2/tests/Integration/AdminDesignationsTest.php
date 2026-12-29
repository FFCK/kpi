<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * API des Désignations (FEATURE_DESIGNATIONS.md § 8.3, ticket designations/03). Fixtures « désignations » de
 * data.sql : saison 2998, NDES (journées 9801, 9802, événement 9801), REGDES (journée 9803), équipe 9801,
 * licenciés 9811 (C001, délégué CNA de l'événement 9801, compte « 9811 » de profil 5), 9812 (C002), 9813.
 * Saison 2998 : aussi le RC 9822 de TSTRN (fixtures du renommage de code).
 */
final class AdminDesignationsTest extends ApiTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
    }

    public function testTheRoleCatalogueIsServedToApp4(): void
    {
        $roles = $this->requestAs('TADMIN', 'GET', '/admin/designations/roles');

        $delegate = $roles['DELEGUE_CNA'];
        self::assertSame(['EVENEMENT', 'COMPETITION', 'JOURNEE'], $delegate['scopes']);
        self::assertSame(5, $delegate['mandateProfile']);
        self::assertSame(['national' => 'required', 'other' => 'optional'], $delegate['requirement']);
        self::assertSame('Représentant CNA', $delegate['label']);
        self::assertSame(['national' => ['fr' => 'Représentant CNA', 'en' => 'Chief Official'], 'other' => ['fr' => 'Officiel principal', 'en' => 'Chief Official']], $delegate['labels']);
        self::assertCount(12, $roles);
    }

    public function testDes04TheClubIsFrozenFromTheLicenceAtCreation(): void
    {
        $created = $this->create('TADMIN', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812], 201);

        self::assertSame('C002', $created['club']);
        $this->connection->executeStatement("UPDATE kp_licence SET Numero_club = 'C009' WHERE Matric = 9812");
        $listed = $this->requestAs('TADMIN', 'GET', '/admin/designations?season=2998&role=R1');
        self::assertSame(['C002'], self::column($listed['items'], 'club'));
    }

    public function testDes04OnlyProfilesOneAndTwoCorrectTheClub(): void
    {
        $this->requestAs('9811', 'PATCH', '/admin/designations/9801', ['club' => 'C003'], 403);
        $updated = $this->requestAs('TADMIN', 'PATCH', '/admin/designations/9801', ['club' => 'C003']);

        self::assertSame('C003', $updated['club']);
    }

    public function testDes05TheAuthorityIsCnaByDefault(): void
    {
        $created = $this->create('TADMIN', ['role' => 'JUGE_ARBITRE', 'scopeType' => 'EVENEMENT', 'scopeId' => '9801', 'matric' => 9812], 201);

        self::assertSame('CNA', $created['authority']);
    }

    public function testDes01ARoleOnAScopeTheCatalogueRefusesIs422(): void
    {
        $error = $this->create('TADMIN', ['role' => 'DELEGUE_CNA', 'scopeType' => 'EQUIPE', 'scopeId' => '9801', 'matric' => 9812], 422);

        self::assertSame('scope_not_allowed', $error['error']);
    }

    public function testDes02AnUnknownLicenceIsRefused(): void
    {
        $error = $this->create('TADMIN', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 1], 422);

        self::assertSame('licence_unknown', $error['error']);
    }

    public function testAnUnknownScopeIsRefused(): void
    {
        $error = $this->create('TADMIN', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '123456', 'matric' => 9812], 422);
        self::assertSame('scope_unknown', $error['error']);

        $error = $this->create('TADMIN', ['role' => 'RC', 'scopeType' => 'COMPETITION', 'scopeId' => 'NDES', 'matric' => 9812, 'season' => '2997'], 422);
        self::assertSame('scope_unknown', $error['error']);
    }

    public function testDes03TheSameDesignationTwiceIs409(): void
    {
        $body = ['role' => 'JURY_APPEL', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812];
        $this->create('TADMIN', $body, 201);

        $error = $this->create('TADMIN', $body, 409);

        self::assertSame('duplicate', $error['error']);
    }

    public function testDes13ASecondDelegateOnTheSameScopeIsAccepted(): void
    {
        $this->create('TADMIN', ['role' => 'DELEGUE_CNA', 'scopeType' => 'EVENEMENT', 'scopeId' => '9801', 'matric' => 9812], 201);
    }

    public function testDes06ProfilesFourAndAboveCannotDesignateAndProfileThreeCan(): void
    {
        $this->create('9811', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812], 403);
        // limité à SCA/SCB en 2997, TDIV ne désigne pas sur la journée 9801 de NDES (périmètre du mandat)
        $this->create('TDIV', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812], 403);
        $this->connection->executeStatement("UPDATE kp_user SET Filtre_competition = '', Filtre_saison = '' WHERE Code = 'TDIV'");
        $this->create('TDIV', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812], 201);
        // les responsables de compétition se consultent seulement
        $this->create('TDIV', ['role' => 'RC', 'scopeType' => 'COMPETITION', 'scopeId' => 'NDES', 'matric' => 9813], 403);
        // le bureau de la CNA donne un mandat de profil 2 : un profil 3 ne peut pas le désigner
        $this->create('TDIV', ['role' => 'BUREAU_CNA', 'scopeType' => 'NIVEAU', 'scopeId' => 'NATIONAL', 'matric' => 9813], 403);
        $this->create('9811', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812], 403);
        // R1 de la journée 9801 déjà désigné par TDIV : un profil 1 désigne sur une autre journée
        $this->create('TSUPER', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9802', 'matric' => 9812], 201);
    }

    public function testDes07TheDelegateDesignatesTheJuryOnHisOwnScopeOnly(): void
    {
        // délégué de l'événement 9801 : l'événement et ses journées (héritage), pas la journée régionale 9803
        $this->create('9811', ['role' => 'REP_EQUIPES', 'scopeType' => 'EVENEMENT', 'scopeId' => '9801', 'matric' => 9812], 201);
        $this->create('9811', ['role' => 'JURY_APPEL', 'scopeType' => 'JOURNEE', 'scopeId' => '9802', 'matric' => 9813], 201);
        $this->create('9811', ['role' => 'JURY_APPEL', 'scopeType' => 'JOURNEE', 'scopeId' => '9803', 'matric' => 9813], 403);
    }

    public function testDes15TheRolesTheUserMayDesignateOnAScopeAreListed(): void
    {
        $designable = fn (string $user, string $scope) => $this->requestAs($user, 'GET', "/admin/designations/designable?season=2998&{$scope}")['roles'];

        // le délégué de l'événement 9801 : jury et représentant des compétiteurs, sur ses journées seulement
        self::assertSame(['REP_EQUIPES', 'JURY_APPEL'], $designable('9811', 'scopeType=JOURNEE&scopeId=9801'));
        self::assertSame([], $designable('9811', 'scopeType=JOURNEE&scopeId=9803'));
        // un profil 1 désigne tous les rôles de journée
        self::assertContains('JUGE_ARBITRE', $designable('TADMIN', 'scopeType=JOURNEE&scopeId=9801'));
        self::assertNotContains('RC', $designable('TADMIN', 'scopeType=JOURNEE&scopeId=9801'));
    }

    public function testDes16NoDesignationIsWrittenOnAnEndedCompetition(): void
    {
        $id = $this->create('TADMIN', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9801', 'matric' => 9812], 201)['id'];
        $this->endCompetition('NDES');

        $scopes = [
            ['role' => 'JUGE_ARBITRE', 'scopeType' => 'JOURNEE', 'scopeId' => '9801'],
            ['role' => 'JUGE_ARBITRE', 'scopeType' => 'COMPETITION', 'scopeId' => 'NDES'],
            ['role' => 'RESP_EQUIPE', 'scopeType' => 'EQUIPE', 'scopeId' => '9801'],
            ['role' => 'JUGE_ARBITRE', 'scopeType' => 'EVENEMENT', 'scopeId' => '9801'],
        ];
        foreach ($scopes as $scope) {
            self::assertSame('competition_ended', $this->create('TADMIN', $scope + ['matric' => 9813], 403)['error']);
        }
        self::assertSame('competition_ended', $this->requestAs('TADMIN', 'PATCH', "/admin/designations/{$id}", ['order' => 2], 403)['error']);
        self::assertSame('competition_ended', $this->requestAs('TADMIN', 'DELETE', "/admin/designations/{$id}", expectedStatus: 403)['error']);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM kp_designation WHERE id = ?', [$id]));
        // le club figé reste corrigeable par un profil 1 ou 2 (DES-04) : le relevé des faits en dépend
        self::assertSame('C003', $this->requestAs('TADMIN', 'PATCH', "/admin/designations/{$id}", ['club' => 'C003'])['club']);
        // une autre compétition reste ouverte
        $this->create('TADMIN', ['role' => 'R1', 'scopeType' => 'JOURNEE', 'scopeId' => '9803', 'matric' => 9812], 201);
    }

    public function testDes16AnEventStaysOpenWhileOneOfItsCompetitionsIsNotEnded(): void
    {
        $this->connection->executeStatement('INSERT INTO kp_evenement_journee (Id_evenement, Id_journee) VALUES (9801, 9803)');
        $this->endCompetition('NDES');

        $this->create('TADMIN', ['role' => 'JUGE_ARBITRE', 'scopeType' => 'EVENEMENT', 'scopeId' => '9801', 'matric' => 9813], 201);
    }

    public function testDes16NothingIsDesignableOnAnEndedCompetitionAndTheReasonIsGiven(): void
    {
        $url = '/admin/designations/designable?season=2998&scopeType=JOURNEE&scopeId=9801';
        self::assertFalse($this->requestAs('TADMIN', 'GET', $url)['ended']);
        $this->endCompetition('NDES');

        self::assertSame(['roles' => [], 'ended' => true], $this->requestAs('TADMIN', 'GET', $url));
    }

    public function testDesignationsAreListedWithTheHolderAndFiltered(): void
    {
        $this->create('TADMIN', ['role' => 'RESP_EQUIPE', 'scopeType' => 'EQUIPE', 'scopeId' => '9801', 'matric' => 9813], 201);

        $all = $this->requestAs('TADMIN', 'GET', '/admin/designations?season=2998');
        $teams = $this->requestAs('TADMIN', 'GET', '/admin/designations?season=2998&scopeType=EQUIPE&scopeId=9801');

        self::assertSame(['DELEGUE_CNA', 'RC', 'RESP_EQUIPE'], self::column($all['items'], 'role'));
        self::assertSame([9813], self::column($teams['items'], 'matric'));
        self::assertSame('DESIGNE', $teams['items'][0]['lastName']);
        self::assertNull($teams['items'][0]['club']);
        $this->requestAs('TADMIN', 'GET', '/admin/designations', expectedStatus: 400);
    }

    public function testCna04TheListTellsWhetherAHolderHasAnEmail(): void
    {
        $this->create('TSUPER', ['role' => 'MEMBRE_CNA', 'scopeType' => 'NIVEAU', 'scopeId' => 'NATIONAL', 'matric' => 9811], 201);
        $this->create('TSUPER', ['role' => 'MEMBRE_CNA', 'scopeType' => 'NIVEAU', 'scopeId' => 'NATIONAL', 'matric' => 9813], 201);
        $this->connection->executeStatement("UPDATE kp_user SET Mail = 'delegue@example.org' WHERE Code = '9811'");
        $this->connection->executeStatement("DELETE FROM kp_user WHERE Code = '9813'");

        $listed = $this->requestAs('TADMIN', 'GET', '/admin/designations?season=2998&role=MEMBRE_CNA');

        self::assertSame([true, false], self::column($listed['items'], 'hasEmail'));
    }

    public function testCna03OnlyProfileOneWritesTheCnaRoles(): void
    {
        foreach (['BUREAU_CNA', 'MEMBRE_CNA'] as $role) {
            $body = ['role' => $role, 'scopeType' => 'NIVEAU', 'scopeId' => 'NATIONAL', 'matric' => 9812];
            $this->create('TADMIN', $body, 403);
            $created = $this->create('TSUPER', $body, 201);
            $this->requestAs('TADMIN', 'DELETE', '/admin/designations/' . $created['id'], expectedStatus: 403);
        }
    }

    public function testRep01And02ThePreviousSeasonHoldersAreProposedOnTheEquivalentScope(): void
    {
        $this->connection->executeStatement(
            "INSERT INTO kp_competition_equipe (Id, Code_compet, Code_saison, Libelle, Numero) VALUES (99801, 'NDES', '2998', 'Alpha', 77), (99701, 'NDES', '2997', 'Alpha', 77)",
        );
        $this->connection->executeStatement(
            "INSERT INTO kp_designation (saison, role, perimetre_type, perimetre_id, matric, autorite, ordre, created_by) VALUES "
            . "('2997', 'RC', 'COMPETITION', 'NDES', 9813, 'CNA', 2, 'TEST'), ('2997', 'RESP_EQUIPE', 'EQUIPE', '99701', 9812, 'CNA', 1, 'TEST')",
        );

        $competition = $this->requestAs('TADMIN', 'GET', '/admin/designations/previous?season=2998&scopeType=COMPETITION&scopeId=NDES');
        $team = $this->requestAs('TADMIN', 'GET', '/admin/designations/previous?season=2998&scopeType=EQUIPE&scopeId=99801');
        $matrix = $this->requestAs('TADMIN', 'GET', '/admin/designations/coverage?season=2998&competitions=NDES');

        self::assertSame('2997', $competition['season']);
        self::assertSame([9813], self::column($competition['items'], 'matric'));
        self::assertSame([2], self::column($competition['items'], 'order'));
        self::assertSame([9812], self::column($team['items'], 'matric'));
        $ndes = $matrix['competitions'][0];
        self::assertSame([9813], self::column($ndes['cells']['RC']['previous'], 'matric'));
        $alpha = array_values(array_filter($ndes['teams'], static fn (array $t): bool => $t['id'] === 99801))[0];
        self::assertSame([9812], self::column($alpha['cells']['RESP_EQUIPE']['previous'], 'matric'));
    }

    public function testADesignationIsDeletedAndJournalised(): void
    {
        $this->requestAs('TADMIN', 'DELETE', '/admin/designations/9801', expectedStatus: 204);

        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM kp_designation WHERE id = 9801'));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM kp_journal WHERE Actions = 'Suppression Désignation'"));
        $this->requestAs('TADMIN', 'DELETE', '/admin/designations/9801', expectedStatus: 404);
    }

    private function endCompetition(string $code): void
    {
        $this->connection->executeStatement("UPDATE kp_competition SET Statut = 'END' WHERE Code = ? AND Code_saison = '2998'", [$code]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function create(string $user, array $body, int $expectedStatus): array
    {
        return $this->requestAs($user, 'POST', '/admin/designations', $body + ['season' => '2998'], $expectedStatus);
    }
}
