<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Droits arbitrés le 2026-12-29 (FEATURE_ACCESS_RIGHTS_DISPLAY.md § 10) : concordance api2 ↔ app4.
 *
 * Comptes : TSUPER (profil 1), TADMIN (profil 2), TDIV (profil 3).
 */
final class AdminAccessRightsTest extends ApiTestCase
{
    private const SEASON = '2997';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->beginWrites();
    }

    /** D1 : supprimer une compétition, profils 1 et 2. */
    public function testD1ProfileTwoDeletesAnEmptyCompetition(): void
    {
        $this->insertEmptyCompetition('TDEL');

        $this->requestAs('TDIV', 'DELETE', '/admin/competitions/TDEL?season=' . self::SEASON, expectedStatus: 403);
        $this->requestAs('TADMIN', 'DELETE', '/admin/competitions/TDEL?season=' . self::SEASON, expectedStatus: 204);

        self::assertSame(0, $this->countCompetitions('TDEL'));
    }

    public function testD1ProfileTwoBulkDeletesEmptyCompetitions(): void
    {
        $this->insertEmptyCompetition('TDEL');
        $body = ['codes' => ['TDEL'], 'season' => self::SEASON];

        $this->requestAs('TDIV', 'POST', '/admin/competitions/bulk-delete', $body, 403);
        $this->requestAs('TADMIN', 'POST', '/admin/competitions/bulk-delete', $body);

        self::assertSame(0, $this->countCompetitions('TDEL'));
    }

    /** D3 : associer des journées à un événement, profils 1 et 2. */
    public function testD3GamedayAssociationIsReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'PUT', '/admin/gamedays/9803/event/9801', expectedStatus: 403);
        $this->requestAs('TDIV', 'DELETE', '/admin/gamedays/9803/event/9801', expectedStatus: 403);
        $this->requestAs('TADMIN', 'PUT', '/admin/gamedays/9803/event/9801');
        $this->requestAs('TADMIN', 'DELETE', '/admin/gamedays/9803/event/9801');
    }

    /** Copie d'une compétition des fixtures (colonnes obligatoires), sans équipe ni journée. */
    private function insertEmptyCompetition(string $code): void
    {
        $row = $this->connection->fetchAssociative("SELECT * FROM kp_competition WHERE Code = 'SCA' AND Code_saison = ?", [self::SEASON]);
        $this->connection->insert('kp_competition', ['Code' => $code] + $row);
    }

    private function countCompetitions(string $code): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM kp_competition WHERE Code = ? AND Code_saison = ?',
            [$code, self::SEASON],
        );
    }
}
