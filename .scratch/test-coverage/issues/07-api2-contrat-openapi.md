# api2 : test de contrat OpenAPI

Status: resolved
Blocked by: —

Spec : [TEST_COVERAGE_STRATEGY.md](../../../DOC/developer/in-progress/TEST_COVERAGE_STRATEGY.md)

app3 et app4 consomment api2 : vérifier que les réponses des endpoints publics respectent le schéma OpenAPI généré (`PublicApiDocumentationTest.php` existe déjà, à étendre).

## Comments

Livré par la PR « api2 : test de contrat OpenAPI » (branche `claude/api2-contrat-openapi`) :

- schémas de réponse dans `sources/api2/config/packages/nelmio_api_doc_public_schemas.yaml`, calqués sur les types
  TypeScript des clients (`kpi-layer/app/utils/results/types.ts`, `app4/composables/useOverlayProgram.ts`) et
  référencés par l'attribut `#[OA\Get(responses: …)]` de chaque contrôleur ;
- `PublicApiDocumentationTest::testResponseMatchesTheDocumentedSchema` valide la réponse réelle (fixtures) contre le
  schéma de `/doc.json` ; validateur minimal `tests/Support/OpenApiSchemaValidator.php` (sans dépendance, testé en
  unitaire, refuse tout mot-clé qu'il ne sait pas lire).

Couverts : app3 `/seasons`, `/group/{season}/{code}/competitions`, `/competition/{season}/{code}` (+ `/games`,
`/charts`, `/ranking`, `/info`, `/stats`, `/stats/{kind}`), `/event/{id}/competitions`, `/calendar/groups` ; app4
`/scoring/program/{event}/{pitch}`.

Restent hors contrat (à ajouter de la même façon : un schéma + une ligne dans `contractedEndpoints()`) : CMS
(`/news`, `/pages`, `/menu`, `/home`…), formulaires, `/calendar`, `/history`, `/teams`, `/clubs`, `/search`,
`/fixtures`, médailles, et `/scoring/state/{matchId}` (pas d'état live dans les fixtures).

