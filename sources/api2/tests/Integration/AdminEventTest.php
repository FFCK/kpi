<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * CRUD des événements (tournois) d'app4 : profil 2 pour écrire, profil 1 pour supprimer.
 *
 * Fixtures : événements 42, 77–81 et 9001–9004 ; 77 regroupe les journées de RCH et RCP.
 */
final class AdminEventTest extends ApiTestCase
{
    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testEventsAreReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/events', expectedStatus: 403);
    }

    public function testListSearchesSortsAndCountsGamedays(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/events?search=Tournoi%20Test&sortBy=Id&sortOrder=asc&limit=2');

        self::assertSame(5, $body['total']);
        self::assertSame(3, $body['totalPages']);
        self::assertSame([42, 9001], self::column($body['items'], 'id'));
    }

    public function testNumericSearchMatchesTheId(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/events?search=77&sortBy=unknown');

        self::assertSame([77], self::column($body['items'], 'id'));
        self::assertGreaterThan(0, $body['items'][0]['nbGamedays']);
    }

    public function testDetailOfAnEvent(): void
    {
        $event = $this->requestAs('TADMIN', 'GET', '/admin/events/9003');

        self::assertSame(['id' => 9003, 'publication' => true, 'app' => false], [
            'id' => $event['id'], 'publication' => $event['publication'], 'app' => $event['app'],
        ]);
        $this->requestAs('TADMIN', 'GET', '/admin/events/999999', expectedStatus: 404);
    }

    public function testCreationValidatesLabelPlaceAndDates(): void
    {
        $this->requestAs('TADMIN', 'POST', '/admin/events', ['libelle' => ''], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/events', ['libelle' => str_repeat('L', 41)], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/events', ['libelle' => 'Ok', 'lieu' => str_repeat('L', 41)], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/events', ['libelle' => 'Ok', 'dateDebut' => '31/12/2999'], 400);
        $this->requestAs('TADMIN', 'POST', '/admin/events', ['libelle' => 'Ok', 'dateFin' => '2999-13-40'], 400);
    }

    public function testCreationStoresAnUnpublishedEvent(): void
    {
        $this->beginWrites();

        $created = $this->requestAs('TADMIN', 'POST', '/admin/events', [
            'libelle' => 'Tournoi créé', 'lieu' => 'Lacville', 'dateDebut' => '2999-09-01', 'dateFin' => '2999-09-02',
        ], 201);

        self::assertFalse($created['publication']);
        self::assertSame('N', $this->db()->fetchOne('SELECT Publication FROM kp_evenement WHERE Id = ?', [$created['id']]));
    }

    public function testUpdateRewritesTheEvent(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'PUT', '/admin/events/9004', ['libelle' => 'Renommé', 'lieu' => '', 'dateDebut' => '2999-03-02']);

        self::assertSame(
            ['Libelle' => 'Renommé', 'Lieu' => null, 'Date_debut' => '2999-03-02'],
            $this->db()->fetchAssociative('SELECT Libelle, Lieu, Date_debut FROM kp_evenement WHERE Id = 9004')
        );
    }

    public function testUpdateValidatesLikeCreation(): void
    {
        $this->requestAs('TADMIN', 'PUT', '/admin/events/999999', ['libelle' => 'x'], 404);
        $this->requestAs('TADMIN', 'PUT', '/admin/events/9004', ['libelle' => ''], 400);
        $this->requestAs('TADMIN', 'PUT', '/admin/events/9004', ['libelle' => str_repeat('L', 41)], 400);
        $this->requestAs('TADMIN', 'PUT', '/admin/events/9004', ['libelle' => 'x', 'lieu' => str_repeat('L', 41)], 400);
        $this->requestAs('TADMIN', 'PUT', '/admin/events/9004', ['libelle' => 'x', 'dateDebut' => 'demain'], 400);
        $this->requestAs('TADMIN', 'PUT', '/admin/events/9004', ['libelle' => 'x', 'dateFin' => 'demain'], 400);
    }

    public function testDeletionIsReservedToTheSuperAdmin(): void
    {
        $this->requestAs('TADMIN', 'DELETE', '/admin/events/9004', expectedStatus: 403);
        $this->requestAs('TADMIN', 'POST', '/admin/events/bulk-delete', ['ids' => [9004]], 403);
    }

    public function testDeletionRemovesTheEvent(): void
    {
        $this->beginWrites();

        $this->requestAs('TSUPER', 'DELETE', '/admin/events/9004', expectedStatus: 204);
        $this->requestAs('TSUPER', 'DELETE', '/admin/events/9004', expectedStatus: 404);
    }

    public function testBulkDeletionKeepsOnlyValidIds(): void
    {
        $this->beginWrites();

        $body = $this->requestAs('TSUPER', 'POST', '/admin/events/bulk-delete', ['ids' => [9003, 9004, 'x', -1]]);

        self::assertSame(['deleted' => 2], $body);
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM kp_evenement WHERE Id IN (9003, 9004)'));
        $this->requestAs('TSUPER', 'POST', '/admin/events/bulk-delete', ['ids' => []], 400);
        $this->requestAs('TSUPER', 'POST', '/admin/events/bulk-delete', ['ids' => ['x', 0]], 400);
    }

    public function testPublicationAndAppFlagsToggle(): void
    {
        $this->beginWrites();

        self::assertTrue($this->requestAs('TADMIN', 'PATCH', '/admin/events/9004/publish')['publication']);
        self::assertTrue($this->requestAs('TADMIN', 'PATCH', '/admin/events/9004/app')['app']);
        self::assertFalse($this->requestAs('TADMIN', 'PATCH', '/admin/events/9004/app')['app']);
        $this->requestAs('TADMIN', 'PATCH', '/admin/events/999999/publish', expectedStatus: 404);
        $this->requestAs('TADMIN', 'PATCH', '/admin/events/999999/app', expectedStatus: 404);
    }
}
