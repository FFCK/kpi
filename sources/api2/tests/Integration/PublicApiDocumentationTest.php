<?php

namespace App\Tests\Integration;

use App\Tests\Support\OpenApiSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * API-11 / API3-09 : les endpoints du site public sont documentés dans /doc, sous leur propre tag.
 *
 * Contrat OpenAPI (ticket test-coverage 07) : les réponses réelles des endpoints publics consommés par app3
 * (site public) et app4 (incrustation vidéo) respectent le schéma documenté dans /doc.json
 * (config/packages/nelmio_api_doc_public_schemas.yaml). Un champ renommé, retypé ou devenu nullable casse ce
 * test au lieu de casser le client en production.
 */
final class PublicApiDocumentationTest extends ApiTestCase
{
    private const TAG = '7. Site public';

    /** Jeton d'affichage des fixtures pour l'événement 77 (cf. ScoringPublicEndpointsTest). */
    private const DISPLAY_TOKEN = 'tsttok-valid-event-77';

    public function testPublicSiteEndpointsAreDocumentedUnderTheirTag(): void
    {
        $paths = $this->getJson('/doc.json')['paths'];

        $documented = [];
        foreach ($paths as $path => $operations) {
            foreach ($operations as $operation) {
                if (in_array(self::TAG, $operation['tags'] ?? [], true)) {
                    $documented[] = $path;
                }
            }
        }

        // Same set, whatever the registration order (routes with a priority come first).
        self::assertEqualsCanonicalizing([
            // Phase 4 (FEATURE_CMS.md § 5.1, FEATURE_FORMS.md § 4)
            '/news/categories',
            '/news',
            '/news/{slug}',
            '/pages/{slug}',
            '/menu',
            '/home',
            '/albums',
            '/albums/{slug}',
            '/rss.xml',
            '/sitemap/content.xml',
            '/redirect',
            '/forms',
            '/forms/options/competitions',
            '/forms/{slug}',
            '/forms/{slug}/submissions',
            '/forms/{slug}/entries',
            // Phase 2
            '/seasons',
            '/group/{season}/{code}/competitions',
            '/competition/{season}/{code}',
            '/competition/{season}/{code}/games',
            '/competition/{season}/{code}/charts',
            '/competition/{season}/{code}/ranking',
            '/competition/{season}/{code}/info',
            '/competition/{season}/{code}/stats',
            '/competition/{season}/{code}/stats/{kind}',
            '/event/{id}/competitions',
            // Phase 3 (API_PUBLIC_TRANSVERSE.md, API3-09)
            '/calendar',
            '/calendar/groups',
            '/competition/{season}/{code}/calendar.ics',
            '/gameday/{id}.ics',
            '/gameday/{id}/current',
            '/event/{id}/calendar.ics',
            '/history',
            '/history/{group}',
            '/teams',
            '/team/{number}',
            '/team/{number}/roster/{season}/{code}',
            '/clubs',
            '/club/{code}',
            '/search',
            // Accueil app3 / app2 (PAGE_HOME.md HOME-09, HOME-10)
            '/fixtures/{scope}',
            // Médailles de match (FEATURE_MATCH_MEDALS.md § 6.4)
            '/competition/{season}/{code}/labels',
            '/medals/catalog',
            // FEATURE_MEDAL_SHARING.md § 11.2
            '/medals/shares/{token}',
            '/medals/latest',
            '/medals/cards/{token}/{format}.jpg',
            '/medals/fallback/{code}/{format}.jpg',
            '/team/{number}/medals',
        ], $documented);
    }

    /**
     * Endpoints sous contrat : chemin documenté → URL réelle sur les fixtures (SQL/fixtures/), choisie pour
     * remplir la réponse (classement avec détails, tableaux avec phases, journées avec officiels…).
     *
     * @return iterable<string, array{string, string}>
     */
    public static function contractedEndpoints(): iterable
    {
        // app3 — résultats (kpi-layer/app/utils/results/types.ts)
        yield 'saisons' => ['/seasons', '/seasons'];
        yield 'compétitions d\'un groupe' => ['/group/{season}/{code}/competitions', '/group/2999/TSTRES/competitions'];
        yield 'compétition (coupe)' => ['/competition/{season}/{code}', '/competition/2999/RCP'];
        yield 'compétition (championnat)' => ['/competition/{season}/{code}', '/competition/2999/RCH'];
        yield 'matchs' => ['/competition/{season}/{code}/games', '/competition/2999/RCH/games'];
        yield 'tableaux' => ['/competition/{season}/{code}/charts', '/competition/2999/RCP/charts'];
        yield 'classement (championnat)' => ['/competition/{season}/{code}/ranking', '/competition/2999/RCH/ranking'];
        yield 'classement (coupe)' => ['/competition/{season}/{code}/ranking', '/competition/2999/RCP/ranking'];
        yield 'classement (multi)' => ['/competition/{season}/{code}/ranking', '/competition/2999/RMU/ranking'];
        yield 'infos' => ['/competition/{season}/{code}/info', '/competition/2999/RCH/info'];
        yield 'statistiques disponibles' => ['/competition/{season}/{code}/stats', '/competition/2999/RCH/stats'];
        yield 'statistique' => ['/competition/{season}/{code}/stats/{kind}', '/competition/2999/RCH/stats/scorers'];
        yield 'compétitions d\'un événement' => ['/event/{id}/competitions', '/event/77/competitions'];
        yield 'groupes du calendrier' => ['/calendar/groups', '/calendar/groups'];
        // app4 — incrustation vidéo (app4/composables/useOverlayProgram.ts)
        yield 'programme d\'un terrain' => ['/scoring/program/{event}/{pitch}', '/scoring/program/77/1?token=' . self::DISPLAY_TOKEN];
    }

    #[DataProvider('contractedEndpoints')]
    public function testResponseMatchesTheDocumentedSchema(string $documentedPath, string $uri): void
    {
        $document = $this->getJson('/doc.json');
        $schema = $document['paths'][$documentedPath]['get']['responses']['200']['content']['application/json']['schema'] ?? null;
        self::assertIsArray($schema, sprintf('GET %s : aucun schéma de réponse 200 documenté', $documentedPath));

        $this->client->request('GET', $uri);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode(), sprintf('GET %s : %s', $uri, substr((string) $response->getContent(), 0, 500)));
        // Objets décodés en stdClass : c'est ce qui distingue un objet JSON d'un tableau (`{}` de `[]`).
        $body = json_decode((string) $response->getContent(), false, 512, JSON_THROW_ON_ERROR);
        self::assertNotEmpty($body, sprintf('GET %s : réponse vide, le contrat ne vérifierait rien', $uri));

        $errors = (new OpenApiSchemaValidator($document))->validate($body, $schema);

        self::assertSame([], $errors, sprintf("GET %s ne respecte pas son schéma OpenAPI :\n%s", $uri, implode("\n", $errors)));
    }
}
