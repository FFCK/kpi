<?php

namespace App\Tests\Integration;

/**
 * Liste et bascule des mandats de l'utilisateur connecté (PAGE_UTILISATEURS.md § 3.1.2).
 *
 * Fixtures : TDIV (profil 3) porte les mandats 9701, 9702, 9801 et 9802 ; TADMIN n'en a aucun.
 */
final class AdminAuthMandateTest extends ApiTestCase
{
    private const MANDATE_SCC = 9701;

    public function testAnonymousCallerIsRejected(): void
    {
        $this->client->request('GET', '/auth/mandates');

        self::assertSame(401, $this->client->getResponse()->getStatusCode());
    }

    public function testMandatesListsTheBaseProfileAndParsedFiltersOfEachMandate(): void
    {
        $body = $this->requestAs('TDIV', 'GET', '/auth/mandates');

        self::assertSame(3, $body['baseProfile']['niveau']);
        $byId = array_column($body['mandates'], null, 'id');
        self::assertSame([self::MANDATE_SCC, 9702, 9801, 9802], array_keys($byId));
        self::assertSame(['2997'], $byId[self::MANDATE_SCC]['filters']['seasons']);
        self::assertSame(['SCC'], $byId[self::MANDATE_SCC]['filters']['competitions']);
        self::assertNull($byId[self::MANDATE_SCC]['filters']['clubs']);
        self::assertSame([9272], $byId[9702]['filters']['journees']);
    }

    public function testUserWithoutMandateGetsAnEmptyList(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/auth/mandates');

        self::assertSame([], $body['mandates']);
    }

    public function testSwitchingToAMandateAppliesItsProfileAndFilters(): void
    {
        $db = $this->beginWrites();

        $body = $this->requestAs('TDIV', 'POST', '/auth/switch-mandate', ['mandateId' => self::MANDATE_SCC]);

        self::assertNotEmpty($body['token']);
        self::assertSame(['id' => self::MANDATE_SCC, 'libelle' => 'Mandat SCC'], $body['user']['activeMandate']);
        self::assertSame(3, $body['user']['effectiveProfile']);
        self::assertSame(['SCC'], $body['user']['effectiveFilters']['competitions']);
        self::assertSame(
            'Mandat: Mandat SCC (niveau 3)',
            $db->fetchOne("SELECT Journal FROM kp_journal WHERE Users = 'TDIV' AND Actions = 'Connexion' ORDER BY Id DESC LIMIT 1")
        );
    }

    public function testSwitchingBackWithoutMandateRestoresTheBaseProfile(): void
    {
        $this->beginWrites();

        $body = $this->requestAs('TDIV', 'POST', '/auth/switch-mandate', ['mandateId' => null]);

        self::assertNull($body['user']['activeMandate']);
        self::assertSame(3, $body['user']['effectiveProfile']);
        self::assertSame(['SCA', 'SCB'], $body['user']['effectiveFilters']['competitions']);
    }

    public function testSwitchingToAMandateOfAnotherUserIsNotFound(): void
    {
        $this->requestAs('TADMIN', 'POST', '/auth/switch-mandate', ['mandateId' => self::MANDATE_SCC], 404);
    }
}
