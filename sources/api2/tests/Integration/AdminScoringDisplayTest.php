<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

/**
 * Jetons et réglages d'enchaînement des incrustations (PAGE_INCRUSTATION.md) : profil 2 minimum.
 *
 * Fixtures : 4 jetons pour l'événement 77 (valide, terrain 1, expiré, révoqué) et 1 pour l'événement 78.
 */
final class AdminScoringDisplayTest extends ApiTestCase
{
    private const EVENT = 77;

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    public function testDisplaysAreReservedToAdmins(): void
    {
        $this->requestAs('TDIV', 'GET', '/admin/scoring/displays/77', expectedStatus: 403);
    }

    public function testTokensListActiveFirstWithTheDefaults(): void
    {
        $body = $this->requestAs('TADMIN', 'GET', '/admin/scoring/displays/77');

        self::assertCount(4, $body['tokens']);
        self::assertSame('Test revoque', end($body['tokens'])['label'], 'le jeton révoqué passe en dernier');
        self::assertSame([], $body['settings']);
        self::assertNotEmpty($body['defaults']);
    }

    public function testTokenCreationClampsItsLifetime(): void
    {
        $this->beginWrites();

        $token = $this->requestAs('TADMIN', 'POST', '/admin/scoring/displays/77/tokens', ['pitch' => 2, 'label' => 'Régie', 'days' => 9999], 201);

        self::assertSame(48, strlen($token['token']));
        self::assertSame('2', $token['pitch']);
        $days = (int) $this->db()->fetchOne('SELECT DATEDIFF(expires_at, NOW()) FROM scoring_display_token WHERE token = ?', [$token['token']]);
        self::assertSame(365, $days);
    }

    /** Régression : l'id renvoyé était celui de la ligne de journal écrite juste après le jeton. */
    public function testTokenCreationReturnsTheIdOfTheToken(): void
    {
        $this->beginWrites();

        $token = $this->requestAs('TADMIN', 'POST', '/admin/scoring/displays/77/tokens', ['label' => 'Régie'], 201);

        self::assertSame($token['token'], $this->db()->fetchOne('SELECT token FROM scoring_display_token WHERE id = ?', [$token['id']]));
    }

    public function testTokenWithoutPitchCoversTheWholeEvent(): void
    {
        $this->beginWrites();

        $token = $this->requestAs('TADMIN', 'POST', '/admin/scoring/displays/77/tokens', ['pitch' => ''], 201);

        self::assertNull($token['pitch']);
    }

    public function testRevokingAToken(): void
    {
        $this->beginWrites();
        $id = (int) $this->db()->fetchOne("SELECT id FROM scoring_display_token WHERE token = 'tsttok-valid-event-77'");

        $this->requestAs('TADMIN', 'DELETE', "/admin/scoring/displays/tokens/$id");

        self::assertNotNull($this->db()->fetchOne('SELECT revoked_at FROM scoring_display_token WHERE id = ?', [$id]));
        $this->requestAs('TADMIN', 'DELETE', '/admin/scoring/displays/tokens/999999', expectedStatus: 404);
    }

    public function testEventSettingsAreCreatedThenUpdatedInPlace(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'PUT', '/admin/scoring/displays/77/settings', ['finalScoreDelay' => 5, 'background' => '']);
        $this->requestAs('TADMIN', 'PUT', '/admin/scoring/displays/77/settings', ['finalScoreDelay' => 8]);

        $rows = $this->db()->fetchAllAssociative('SELECT pitch, final_score_delay, background FROM scoring_display_settings WHERE id_event = ?', [self::EVENT]);
        self::assertSame([['pitch' => null, 'final_score_delay' => 8, 'background' => null]], $rows);
    }

    public function testPitchSettingsAreUpserted(): void
    {
        $this->beginWrites();

        $this->requestAs('TADMIN', 'PUT', '/admin/scoring/displays/77/settings', ['pitch' => '1', 'nextGameDelay' => 30]);
        $this->requestAs('TADMIN', 'PUT', '/admin/scoring/displays/77/settings', ['pitch' => '1', 'nextGameDelay' => 45]);
        $body = $this->requestAs('TADMIN', 'GET', '/admin/scoring/displays/77');

        self::assertSame([['1', 45]], array_map(fn (array $s) => [$s['pitch'], (int) $s['next_game_delay']], $body['settings']));
    }
}
