# app2 : décider de son périmètre de tests

Status: resolved
Blocked by: —

Spec : [TEST_COVERAGE_STRATEGY.md](../../../DOC/developer/in-progress/TEST_COVERAGE_STRATEGY.md)

app2 est destinée à être remplacée par app3. Décider (a) de la geler (plancher actuel suffit, correctifs testés) ou (b) de tester composables et stores. Seule l'option (b) justifie un projet `nuxt` comme app3/app4.

## Comments

01/12/2026 — le propriétaire retient l'option (b) : tester composables et stores.

02/12/2026 — livré. Le projet Vitest `nuxt` existait déjà (PR du bandeau PWA). Tous les composables et stores sont testés
(`tests/nuxt/`, `tests/unit/stores.spec.ts`, base IndexedDB simulée par `tests/nuxt/fakeDb.ts`) : 93 à 100 % de lignes
chacun ; app2 passe de 2,9 à 39,8 % de lignes, plancher relevé à 39,8 (ticket 08). Corrigé au passage : les rangs 21, 22,
23… s'affichaient « 21th » en anglais (`useGameDisplay`). Supprimés car jamais importés : `usePrefs`,
`services/idbStorage.js`, `stores/majRefStore.js` (import cassé) et la dépendance `idb`. Restent non testés : composants
et pages (`.vue`), `utils/matomo.ts`, plugin `matomo.client.ts`, middleware.
