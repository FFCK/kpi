<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Gestion des comptes et des mandats (PAGE_UTILISATEURS.md, DROITS_PAR_PROFIL.md).
 *
 * Fixtures : TSUPER (profil 1), TADMIN (2), TDIV (3, mandats 9701/9702/9801/9802), TRSFA (4), TCLUB (7),
 * TEDIT (8). Chaque test qui écrit tourne dans une transaction annulée (ApiTestCase::beginWrites()).
 */
final class AdminUsersTest extends ApiTestCase
{
    private const STRONG_PASSWORD = 'Abcdef12!x';

    /** @return array<string, mixed> */
    private static function newUser(array $overrides = []): array
    {
        return array_merge([
            'code' => 'TNEW',
            'identite' => 'Nouveau Test',
            'mail' => 'new@example.test',
            'niveau' => 8,
            'filtreSaison' => '|2999|',
            'filtreCompetition' => '|RCH|',
        ], $overrides);
    }

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    // ------------------------------------------------------------------ § 2.1 liste

    public function testListIsDeniedAboveProfile4(): void
    {
        $this->requestAs('TEDIT', 'GET', '/admin/users', expectedStatus: 403);
    }

    public function testListHidesUsersWithAHigherPrivilegeThanTheAdmin(): void
    {
        $codes = self::column($this->requestAs('TADMIN', 'GET', '/admin/users?limit=0')['items'], 'code');

        self::assertContains('TADMIN', $codes);
        self::assertNotContains('TSUPER', $codes);
    }

    public function testProfiles3And4AlsoSeeProfile3Users(): void
    {
        $codes = self::column($this->requestAs('TRSFA', 'GET', '/admin/users?limit=0')['items'], 'code');

        self::assertContains('TDIV', $codes);
        self::assertNotContains('TADMIN', $codes);
    }

    public function testListSearchesAndPaginates(): void
    {
        $body = $this->requestAs('TSUPER', 'GET', '/admin/users?search=TSCRUT&limit=1&page=2');

        self::assertSame(2, $body['total']);
        self::assertSame(2, $body['totalPages']);
        self::assertCount(1, $body['items']);
    }

    public function testProfileFilterMatchesTheBaseProfileOrOneOfTheMandates(): void
    {
        $body = $this->requestAs('TSUPER', 'GET', '/admin/users?profile=4&season=2999&competition=TSTRN&limit=0');

        $byCode = array_column($body['items'], null, 'code');
        self::assertArrayHasKey('TRSFA', $byCode);
        self::assertArrayHasKey('TDIV', $byCode, 'mandat 9801 : profil 4, saison 2999, TSTRN');
        self::assertArrayNotHasKey('TRSFP', $byCode, 'saison 2998 seulement');
        self::assertSame(4, $byCode['TDIV']['mandateCount']);
    }

    // ------------------------------------------------------------------ § 2.1.1 filtres club et journée

    public function testClubFilterKeepsOnlyTheAccountsThatNameTheClub(): void
    {
        $codes = self::column($this->requestAs('TSUPER', 'GET', '/admin/users?club=C002&limit=0')['items'], 'code');

        self::assertContains('TCLUB', $codes);
        self::assertNotContains('TCLUBA', $codes);
        self::assertNotContains('TADMIN', $codes, 'un filtre club vide (tous) ne correspond pas');
    }

    public function testClubFilterMatchesAWholeValueOfTheCommaList(): void
    {
        $this->beginWrites();
        $this->db()->executeStatement("UPDATE kp_user SET Limitation_equipe_club = '7603, 4404' WHERE Code = 'TCLUB'");

        self::assertSame(1, $this->requestAs('TSUPER', 'GET', '/admin/users?club=4404')['total']);
        self::assertSame(0, $this->requestAs('TSUPER', 'GET', '/admin/users?club=760')['total']);
    }

    public function testGamedayFilterAlsoMatchesAMandate(): void
    {
        $codes = self::column($this->requestAs('TSUPER', 'GET', '/admin/users?gameday=9272&limit=0')['items'], 'code');

        self::assertContains('TDIV', $codes);
        self::assertNotContains('TCLUB', $codes);
    }

    public function testMandateScopesFilterByGameday(): void
    {
        $body = $this->requestAs('TSUPER', 'GET', '/admin/users/mandate-scopes?search=TDIV&gameday=9272');

        self::assertSame([9702], self::column($body['items'], 'mandateId'));
    }

    public function testMandateScopesFilterByClubKeepTheMatchingBaseProfile(): void
    {
        $body = $this->requestAs('TSUPER', 'GET', '/admin/users/mandate-scopes?search=TCLUB&club=C002');

        self::assertSame(['base'], self::column($body['items'], 'scopeType'));
        self::assertSame('TCLUB', $body['items'][0]['userCode']);
    }

    public function testGamedayAndProfileFiltersMustHoldOnTheSameScope(): void
    {
        // TDIV : la journée 9272 est sur un mandat de profil 3, le profil 4 sur d'autres mandats
        $query = 'search=TDIV&gameday=9272&profile=4';

        self::assertSame(0, $this->requestAs('TSUPER', 'GET', "/admin/users?$query")['total']);
        self::assertSame(0, $this->requestAs('TSUPER', 'GET', "/admin/users/mandate-scopes?$query")['total']);
    }

    public function testExportAppliesTheGamedayFilter(): void
    {
        $this->client->request('GET', '/admin/users/export?gameday=9272', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TSUPER'),
        ]);
        $lines = array_values(array_filter(explode("\n", $this->client->getInternalResponse()->getContent())));

        self::assertCount(2, $lines);
        self::assertStringContainsString('"Mandat journée SCB"', $lines[1]);
    }

    // ------------------------------------------------------------------ détail

    public function testDetailOfAnUnknownUserIsNotFound(): void
    {
        $this->requestAs('TADMIN', 'GET', '/admin/users/TNOBODY', expectedStatus: 404);
    }

    public function testDetailOfAMorePrivilegedUserIsDenied(): void
    {
        $this->requestAs('TADMIN', 'GET', '/admin/users/TSUPER', expectedStatus: 403);
    }

    public function testDetailReturnsTheAccountFilters(): void
    {
        $user = $this->requestAs('TDIV', 'GET', '/admin/users/TRSFA');

        self::assertSame(4, $user['niveau']);
        self::assertSame('|2999|', $user['filtreSaison']);
        self::assertSame('|TSTRN|TSTRB|', $user['filtreCompetition']);
    }

    // ------------------------------------------------------------------ § 2.2 création

    public function testCreationIsDeniedAboveProfile3(): void
    {
        $this->requestAs('TRSFA', 'POST', '/admin/users', self::newUser(), 403);
    }

    public function testCreationValidatesCodeAndEmail(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['code' => '']), 400);
        $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['code' => 'TOOLONGCODE']), 400);
        $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['mail' => 'not-an-email']), 400);
    }

    public function testAnAdminCannotGrantAProfileAboveItsOwnReach(): void
    {
        $body = $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['niveau' => 2]), 403);

        self::assertSame('PROFILE_RESTRICTED', $body['code']);
    }

    public function testOnlyProfiles1And2CanGrantTheScrutineerProfile(): void
    {
        $this->requestAs('TDIV', 'POST', '/admin/users', self::newUser([
            'niveau' => 10, 'filtreSaison' => '|2997|', 'filtreCompetition' => '|SCA|',
        ]), 403);
    }

    public function testProfiles3AndAboveNeedASeasonAndACompetition(): void
    {
        $noSeason = $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['niveau' => 4, 'filtreSaison' => '']), 400);
        $noCompetition = $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['niveau' => 4, 'filtreCompetition' => '']), 400);
        $noGameday = $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser([
            'niveau' => 5, 'filtreSaison' => '|2999|', 'filtreCompetition' => '|RCH|',
        ]), 400);
        $noClub = $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser([
            'niveau' => 7, 'filtreSaison' => '|2999|', 'filtreCompetition' => '|RCH|',
        ]), 400);

        self::assertSame(['FILTER_REQUIRED'], array_values(array_unique(array_column([$noSeason, $noCompetition, $noGameday, $noClub], 'code'))));
    }

    public function testCreationStoresTheAccountAndRejectsADuplicateCode(): void
    {
        $db = $this->beginWrites();
        $payload = self::newUser(['niveau' => 4, 'filtreSaison' => '|2999|', 'filtreCompetition' => '|TSTRN|']);

        $created = $this->requestAs('TADMIN', 'POST', '/admin/users', $payload, 201);
        $this->requestAs('TADMIN', 'POST', '/admin/users', $payload, 409);

        self::assertSame('TNEW', $created['code']);
        $row = $db->fetchAssociative('SELECT Niveau, Mail, Filtre_competition FROM kp_user WHERE Code = ?', ['TNEW']);
        self::assertSame(['Niveau' => 4, 'Mail' => 'new@example.test', 'Filtre_competition' => '|TSTRN|'], $row);
    }

    public function testVirtualUserGetsANonFederalLicence(): void
    {
        $db = $this->beginWrites();

        $created = $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser([
            'code' => '', 'createLicence' => true, 'nom' => 'Virtuel', 'prenom' => 'Compte',
        ]), 201);

        self::assertGreaterThanOrEqual(2000000, (int) $created['code']);
        self::assertSame('VIRTUEL COMPTE', $created['identite']);
        self::assertSame('VIRTUEL', $db->fetchOne('SELECT Nom FROM kp_licence WHERE Matric = ?', [$created['code']]));
    }

    public function testVirtualUserNeedsANameAndFirstName(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['createLicence' => true, 'nom' => 'Seul']), 400);
    }

    public function testCreationWithResetEmailStoresAResetToken(): void
    {
        $db = $this->beginWrites();

        $this->requestAs('TADMIN', 'POST', '/admin/users', self::newUser(['sendResetEmail' => true]), 201);

        self::assertSame(64, strlen((string) $db->fetchOne('SELECT token FROM kp_user_token WHERE user = ?', ['TNEW'])));
    }

    public function testSuperAdminForcedPasswordMustBeStrong(): void
    {
        $body = $this->requestAs('TSUPER', 'POST', '/admin/users', self::newUser(['forcedPassword' => 'weak']), 400);

        self::assertSame('WEAK_PASSWORD', $body['code']);
    }

    public function testSuperAdminCanForceAStrongPassword(): void
    {
        $db = $this->beginWrites();

        $this->requestAs('TSUPER', 'POST', '/admin/users', self::newUser(['forcedPassword' => self::STRONG_PASSWORD]), 201);

        self::assertTrue(password_verify(self::STRONG_PASSWORD, (string) $db->fetchOne('SELECT Pwd FROM kp_user WHERE Code = ?', ['TNEW'])));
    }

    // ------------------------------------------------------------------ modification

    public function testProfiles3And4CanOnlyManageMandates(): void
    {
        $this->requestAs('TDIV', 'PUT', '/admin/users/TEDIT', ['mail' => 'x@example.test'], 403);
    }

    public function testUpdateOfAnUnknownUserIsNotFound(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/users/TNOBODY', ['mail' => 'x@example.test'], 404);
    }

    public function testAnAdminCannotUpdateAnEquallyPrivilegedUser(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/users/TADMIN', ['mail' => 'x@example.test'], 403);
    }

    public function testUpdateRejectsAnInvalidEmail(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/users/TEDIT', ['mail' => 'nope'], 400);
    }

    public function testUpdateRewritesTheProfileAndFilters(): void
    {
        $db = $this->beginWrites();

        $this->requestAs('TADMIN', 'PUT', '/admin/users/TEDIT', [
            'mail' => 'edit2@example.test', 'niveau' => 4, 'filtreSaison' => '|2999|', 'filtreCompetition' => '|RCH|',
            'identite' => 'Ignorée pour un profil 2', 'idEvenement' => '|77|',
        ]);

        $row = $db->fetchAssociative('SELECT Mail, Niveau, Filtre_competition, Identite, Id_Evenement FROM kp_user WHERE Code = ?', ['TEDIT']);
        self::assertSame([
            'Mail' => 'edit2@example.test', 'Niveau' => 4, 'Filtre_competition' => '|RCH|',
            'Identite' => 'Rédacteur Test', 'Id_Evenement' => '|77|',
        ], $row);
    }

    public function testSuperAdminUpdatesIdentityAndPassword(): void
    {
        $db = $this->beginWrites();

        $this->requestAs('TSUPER', 'PUT', '/admin/users/TEDIT', [
            'mail' => 'edit@example.test', 'niveau' => 8, 'filtreSaison' => '|2999|', 'filtreCompetition' => '|RCH|',
            'identite' => 'Renommé', 'forcedPassword' => self::STRONG_PASSWORD,
        ]);

        $row = $db->fetchAssociative('SELECT Identite, Pwd FROM kp_user WHERE Code = ?', ['TEDIT']);
        self::assertSame('Renommé', $row['Identite']);
        self::assertTrue(password_verify(self::STRONG_PASSWORD, $row['Pwd']));
    }

    // ------------------------------------------------------------------ suppression

    public function testDeletionIsDeniedAboveProfile2(): void
    {
        $this->requestAs('TDIV', 'DELETE', '/admin/users/TEDIT', expectedStatus: 403);
    }

    public function testDeletionOfAnEquallyPrivilegedUserIsDenied(): void
    {
        $this->requestAs('TADMIN', 'DELETE', '/admin/users/TADMIN', expectedStatus: 403);
        $this->requestAs('TADMIN', 'DELETE', '/admin/users/TNOBODY', expectedStatus: 404);
    }

    public function testDeletionRemovesTheAccount(): void
    {
        $db = $this->beginWrites();

        $this->requestAs('TADMIN', 'DELETE', '/admin/users/TEDIT', expectedStatus: 204);

        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM kp_user WHERE Code = ?', ['TEDIT']));
    }

    public function testBulkDeletionSkipsMorePrivilegedAndUnknownUsers(): void
    {
        $db = $this->beginWrites();

        $body = $this->requestAs('TADMIN', 'POST', '/admin/users/bulk-delete', ['codes' => ['TEDIT', 'TVIEW', 'TSUPER', 'TNOBODY', '']]);

        self::assertSame(['deleted' => 2], $body);
        self::assertSame(1, (int) $db->fetchOne("SELECT COUNT(*) FROM kp_user WHERE Code = 'TSUPER'"));
    }

    public function testBulkDeletionNeedsCodes(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/users/bulk-delete', ['codes' => []], 400);
        $this->requestAs('TDIV', 'POST', '/admin/users/bulk-delete', ['codes' => ['TEDIT']], 403);
    }

    // ------------------------------------------------------------------ § 2.4 export CSV

    public function testExportIsDeniedAboveProfile2(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/users/export', expectedStatus: 403);
    }

    public function testExportWritesOneLinePerMatchingScope(): void
    {
        $this->client->request('GET', '/admin/users/export?search=TDIV&season=2999', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenFor('TSUPER'),
        ]);
        $response = $this->client->getResponse();
        $csv = $this->client->getInternalResponse()->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        self::assertStringStartsWith("\xEF\xBB\xBFLicence;", $csv);
        $lines = array_values(array_filter(explode("\n", $csv)));
        // en-tête + mandat 9801 (2999) ; le profil de base (2997) et les mandats 2997/2998 sont exclus
        self::assertCount(2, $lines);
        self::assertStringContainsString('"Mandat régional actif"', $lines[1]);
    }

    // ------------------------------------------------------------------ § 2.6 vue mandats

    public function testMandateScopesListBaseProfilesAndMandates(): void
    {
        $body = $this->requestAs('TSUPER', 'GET', '/admin/users/mandate-scopes?search=TDIV');

        self::assertSame(5, $body['total']);
        self::assertSame(['base', 'mandate', 'mandate', 'mandate', 'mandate'], self::column($body['items'], 'scopeType'));
        self::assertSame(9701, $body['items'][1]['mandateId']);
    }

    public function testMandateScopesFilterByProfile(): void
    {
        $body = $this->requestAs('TSUPER', 'GET', '/admin/users/mandate-scopes?search=TDIV&profile=4&competition=TSTRN');

        self::assertSame([9801, 9802], self::column($body['items'], 'mandateId'));
    }

    public function testMandateScopesAreDeniedAboveProfile4(): void
    {
        $this->requestAs('TEDIT', 'GET', '/admin/users/mandate-scopes', expectedStatus: 403);
    }

    // ------------------------------------------------------------------ § 2.7 ajout de saison en masse

    public function testBulkAddSeasonReportsUpdatedAlreadyPresentAndRestrictedScopes(): void
    {
        $db = $this->beginWrites();

        $body = $this->requestAs('TADMIN', 'POST', '/admin/users/bulk-add-season', [
            'season' => '2999',
            'scopes' => [
                ['type' => 'base', 'userCode' => 'TRSFP'],                        // |2998| → |2998|2999|
                ['type' => 'base', 'userCode' => 'TRSFA'],                        // déjà présente
                ['type' => 'base', 'userCode' => 'TEDIT'],                        // « toutes » → restreinte
                ['type' => 'base', 'userCode' => 'TADMIN'],                       // même profil : ignoré
                ['type' => 'mandate', 'userCode' => 'TDIV', 'mandateId' => 9802], // |2998| → |2998|2999|
                ['type' => 'unknown', 'userCode' => 'TDIV'],
            ],
        ]);

        self::assertSame(['updated' => 3, 'alreadyPresent' => 1, 'restricted' => 1], [
            'updated' => $body['updated'], 'alreadyPresent' => $body['alreadyPresent'], 'restricted' => $body['restricted'],
        ]);
        self::assertSame('|2998|2999|', $db->fetchOne("SELECT Filtre_saison FROM kp_user WHERE Code = 'TRSFP'"));
        self::assertSame('|2998|2999|', $db->fetchOne('SELECT filtre_saison FROM kp_user_mandat WHERE id = 9802'));
        self::assertSame('TEDIT', $body['details']['restricted'][0]['userCode']);
    }

    public function testBulkAddSeasonNeedsASeasonAndScopes(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/users/bulk-add-season', ['season' => '', 'scopes' => [['type' => 'base']]], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/users/bulk-add-season', ['season' => '2999', 'scopes' => []], 400);
        $this->requestAs('TDIV', 'POST', '/admin/users/bulk-add-season', ['season' => '2999', 'scopes' => []], 403);
    }

    // ------------------------------------------------------------------ réinitialisation du mot de passe

    public function testResetPasswordStoresAFreshToken(): void
    {
        $db = $this->beginWrites();

        $body = $this->requestAs('TDIV', 'POST', '/admin/users/TEDIT/reset-password', ['includeDocLink' => true]);

        self::assertSame('edit@example.test', $body['email']);
        self::assertSame(1, (int) $db->fetchOne("SELECT COUNT(*) FROM kp_user_token WHERE user = 'TEDIT'"));
    }

    public function testResetPasswordIsDeniedAboveProfile3AndNeedsAnExistingUser(): void
    {
        $this->requestAs('TRSFA', 'POST', '/admin/users/TEDIT/reset-password', expectedStatus: 403);
        $this->requestAs('TDIV', 'POST', '/admin/users/TNOBODY/reset-password', expectedStatus: 404);
    }

    // ------------------------------------------------------------------ § 3.1.5 CRUD des mandats

    public function testMandatesOfAUserAreListed(): void
    {
        $body = $this->requestAs('TRSFA', 'GET', '/admin/users/TDIV/mandats');

        self::assertSame([9701, 9702, 9801, 9802], self::column($body['mandats'], 'id'));
        $this->requestAs('TRSFA', 'GET', '/admin/users/TNOBODY/mandats', expectedStatus: 404);
        $this->requestAs('TEDIT', 'GET', '/admin/users/TDIV/mandats', expectedStatus: 403);
    }

    public function testAMandateNeedsALabelAndASeason(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/users/TEDIT/mandats', ['niveau' => 8], 400);
        $body = $this->requestAs('TADMIN', 'POST', '/admin/users/TEDIT/mandats', ['libelle' => 'Sans saison', 'niveau' => 8], 400);

        self::assertSame('FILTER_REQUIRED', $body['code']);
        $this->requestAs('TADMIN', 'POST', '/admin/users/TNOBODY/mandats', ['libelle' => 'x'], 404);
    }

    public function testMandateLifecycle(): void
    {
        $db = $this->beginWrites();
        $mandate = ['libelle' => 'Mandat test', 'niveau' => 4, 'filtreSaison' => '|2999|', 'filtreCompetition' => '|RCH|'];

        $id = $this->requestAs('TADMIN', 'POST', '/admin/users/TEDIT/mandats', $mandate, 201)['id'];
        $this->requestAs('TADMIN', 'PUT', "/admin/users/TEDIT/mandats/$id", ['libelle' => 'Renommé'] + $mandate);
        self::assertSame('Renommé', $db->fetchOne('SELECT libelle FROM kp_user_mandat WHERE id = ?', [$id]));

        $this->requestAs('TADMIN', 'DELETE', "/admin/users/TEDIT/mandats/$id", expectedStatus: 204);
        self::assertFalse($db->fetchOne('SELECT id FROM kp_user_mandat WHERE id = ?', [$id]));
    }

    public function testMandateUpdateChecksOwnershipAndProfile(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/users/TEDIT/mandats/9701', ['libelle' => 'x'], 404);
        $this->requestAs('TADMIN', 'PUT', '/admin/users/TDIV/mandats/9701', ['libelle' => '', 'niveau' => 3], 400);
        $this->requestAs('TADMIN', 'PUT', '/admin/users/TDIV/mandats/9701', ['libelle' => 'x', 'niveau' => 1], 403);
    }

    public function testProfile4CannotDeleteAMandateOfItsOwnLevel(): void
    {
        $this->requestAs('TRSFA', 'DELETE', '/admin/users/TDIV/mandats/9801', expectedStatus: 403);
        $this->requestAs('TRSFA', 'DELETE', '/admin/users/TDIV/mandats/1', expectedStatus: 404);
    }
}
