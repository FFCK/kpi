# Spec — Note de l'application bord de terrain (app2, page « À propos »)

**Statut** : livré (2026-12-05).
**Périmètre** : `sources/app2/pages/about.vue`, `components/Rating.vue`, `composables/useApi.js` ; api2 `PublicController`
(`GET /stars`, `POST /rating`), table `kp_app_rating`.

## 1. Contexte

La page « À propos » propose de noter l'application de 1 à 5 étoiles et affiche la moyenne des notes. Depuis la
suppression de l'authentification d'app2 (#355, octobre 2026), `useApi()` n'exposait plus `postApi` : un clic sur une
étoile affichait « Merci » mais **aucune note n'était envoyée** (l'erreur était avalée en console).

## 2. Contrat api2 (inchangé)

| Appel | Corps | Réponse |
|---|---|---|
| `GET /stars` | — | `{ "average": "4.2", "count": 150 }` |
| `POST /rating` | `{ "uid": "<uuid v4, 36 caractères>", "stars": 1..5 }` | `200 { "success": true }`, `405` si données invalides |

`uid` est l'identifiant anonyme de l'appareil, créé à la première visite (préférence `uid`, IndexedDB). Aucune
donnée personnelle n'est envoyée.

## 3. Critères d'acceptation

| ID | Critère |
|---|---|
| RATE-01 | `useApi()` expose `postApi(url, data, options)` : `POST` JSON (`Content-Type: application/json`) sur `apiBaseUrl + url`, avec la même gestion d'erreurs que `getApi` (rejet sur HTTP ≠ 2xx, toast sauf `silentErrors`). |
| RATE-02 | Un clic sur une étoile envoie `POST /rating` avec `{ uid, stars }` (l'`uid` de l'appareil). |
| RATE-03 | Si l'envoi réussit : la note est gardée dans la préférence `stars`, la moyenne est rechargée depuis `GET /stars` (sans attendre les 5 minutes de cache) et « Merci » s'affiche ; les étoiles ne sont plus cliquables. |
| RATE-04 | Si l'envoi échoue (réseau, HTTP) : pas de « Merci », la préférence `stars` n'est pas modifiée, les étoiles restent cliquables pour réessayer ; le toast d'erreur vient de `useApi`. |
| RATE-05 | À la visite suivante, la note déjà donnée (préférence `stars`) est affichée. |
| RATE-06 | La moyenne vient de `GET /stars`, mise en cache dans IndexedDB (`stars.rating`) ; l'API n'est rappelée qu'après 5 minutes (préférence `stars_last_api_load`). |

## 4. Tests

- `tests/nuxt/use-api.spec.ts` : RATE-01.
- `tests/nuxt/about-page.spec.ts` : RATE-02 à RATE-06.
