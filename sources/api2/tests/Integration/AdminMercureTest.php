<?php

namespace App\Tests\Integration;

use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;

/**
 * Banc d'essai Mercure d'app4 (Opérations › Mercure) : profil 1 seulement, topics « test/ » uniquement.
 * Le hub est remplacé par un MockHub : aucun appel réseau, on vérifie la mise à jour qui lui est remise.
 */
final class AdminMercureTest extends ApiTestCase
{
    /** @var list<Update> */
    private array $published = [];

    private function mockHub(): void
    {
        $this->client->disableReboot();
        static::getContainer()->set(HubInterface::class, new MockHub(
            'http://hub.test/.well-known/mercure',
            new StaticTokenProvider('jwt'),
            function (Update $update): string {
                $this->published[] = $update;

                return 'urn:uuid:test';
            }
        ));
    }

    public function testBenchIsReservedToTheSuperAdmin(): void
    {
        $this->requestAs('TADMIN', 'GET', '/admin/mercure/config', expectedStatus: 403);
    }

    public function testConfigExposesThePublicUrlAndTopicPrefix(): void
    {
        $config = $this->requestAs('TSUPER', 'GET', '/admin/mercure/config');

        self::assertSame('test/', $config['topicPrefix']);
        self::assertSame($config['publicUrl'] !== '', $config['configured']);
    }

    public function testATopicOutsideTheTestPrefixIsRejected(): void
    {
        $this->mockHub();

        $this->requestAs('TSUPER', 'POST', '/admin/mercure/publish', ['topic' => 'scoring/match/1'], 400);

        self::assertSame([], $this->published);
    }

    public function testPublishSendsAPrivateUpdateToTheHub(): void
    {
        $this->mockHub();

        $body = $this->requestAs('TSUPER', 'POST', '/admin/mercure/publish', ['topic' => 'test/bench', 'private' => true, 'data' => ['message' => 'bonjour']]);

        self::assertSame(['success' => true, 'id' => 'urn:uuid:test', 'topic' => 'test/bench', 'private' => true], $body);
        self::assertSame(['test/bench'], $this->published[0]->getTopics());
        self::assertSame('bonjour', json_decode($this->published[0]->getData(), true)['message']);
    }

    public function testPublishDefaultsToAPublicPing(): void
    {
        $this->mockHub();

        $body = $this->requestAs('TSUPER', 'POST', '/admin/mercure/publish');

        self::assertSame(['test/ping', false], [$body['topic'], $body['private']]);
    }
}
