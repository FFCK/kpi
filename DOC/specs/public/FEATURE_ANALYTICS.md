# Mesure d'audience (Matomo)

**Phase** : 5 (bascule), en service dès la beta — **Statut** : ✅ Validée (12/11/2026) — ✅ En service (PR #395, checklist close le 14/11/2026) —
**Applications** : app3 (site public), app2 (résultats), app4 (administration), legacy (Smarty)

Mise en production : [MATOMO_ROLLOUT_CHECKLIST.md](../../developer/archive/infrastructure/MATOMO_ROLLOUT_CHECKLIST.md).

## 1. Objectif

Mesurer l'usage du site public (app3), de l'application de résultats (app2) et de l'administration (app4) dans
Matomo (`https://matomo.kayak-polo.info`), **sans cookie** et sans appel à un tiers, de façon à :

- connaître les pages réellement consultées et le parcours des visiteurs ;
- repérer les liens cassés après la bascule (404, en particulier les anciennes URL non redirigées) ;
- comparer, au niveau global, l'audience avant et après la bascule de `www`.

## 2. Constat (12/11/2026)

| Site Matomo | Nom | Alimenté par | État avant correction |
|---|---|---|---|
| 1 | kayak-polo.info | Legacy public (`kp*.php`, Smarty) + WordPress (« Connect Matomo ») | avec cookie |
| 2 | KPI back-office | Legacy admin (Smarty) | avec cookie |
| 3 | PREPROD Kayak-polo.info | Legacy en préprod | app2/app4 coupés (`MATOMO_ENABLED=false`) |
| 4 | DEV Kayak-polo.info | Legacy en dev (optionnel) | — |
| 5 | KPI Old dev | — | inutilisé |
| 6 | KPI App | app2 `app.kayak-polo.info` | avec cookie |
| 7 | KPI Admin2 | app4 `/admin2` | avec cookie, **URL fausses** |
| — | — | app3 `beta.kayak-polo.info` | **aucun suivi** |

Défauts relevés en production sur le plugin commun à app2 et app4 :

1. **app4 compte deux pages vues** quand une redirection a lieu (`/admin2/` → `/admin2/login`), et **toutes les
   navigations internes sont enregistrées sans le préfixe `/admin2`** : `setCustomUrl(to.fullPath)` reçoit `/login`,
   que Matomo résout en `https://www.kayak-polo.info/login`.
2. **Le titre envoyé est celui de la page précédente**, ou vide (`action_name=` sur app2) : `document.title` est lu
   dans `router.afterEach`, avant que la nouvelle page ait rendu son titre.
3. **Cookies déposés** (`cookie=1`) sans bandeau de consentement.
4. `useMatomo()` n'était utilisé nulle part ; les `.env.dist` indiquaient les sites 1 et 2 au lieu de 6 et 7.

> Sur app2, les deux appels identiques de l'onglet Réseau (même `r`, même `pv_id`) sont **une seule requête**
> vue deux fois parce qu'elle traverse le service worker de la PWA. Matomo n'enregistre qu'une page vue.

## 3. Décisions (12/11/2026)

- **app3 a son propre site Matomo** (« KPI Site public »), alimenté dès la beta. Le site 1 garde son historique et
  continue de mesurer le legacy public et WordPress jusqu'à leur retrait. Raisons : URL entièrement différentes
  (rapports de pages non comparables ligne à ligne), changement du comptage des visiteurs uniques avec le passage
  sans cookie, double comptage des visiteurs passant d'un site à l'autre pendant la beta. La comparaison se fait sur
  les indicateurs globaux (tableau de bord « Tous les sites ») avec une **annotation** à la date de la bascule.
- **Sans cookie partout** : app2, app3, app4, legacy Smarty et WordPress.
- **Préprod** : toutes les applications envoient vers le site 3. **Dev** : suivi coupé (valeurs vides).

## 4. Architecture

| Élément | Emplacement | Rôle |
|---|---|---|
| `utils/matomo.ts` | `sources/kpi-layer/app/` | Logique pure (navigateur injecté) : configuration → commandes `_paq`, page vue dédupliquée, 404, recherche, événements. |
| `plugins/matomo.client.ts` | `sources/kpi-layer/app/` | Charge `matomo.js`, envoie une page vue à chaque `page:finish`, écoute les clics sur les éléments `data-analytics-*`. |
| `composables/useMatomo.ts` | `sources/kpi-layer/app/` | `trackNotFound`, `trackSiteSearch`, `trackEvent` pour les pages. Sans effet côté serveur ou si le suivi est coupé. |

app3 les reçoit par le layer. **app2 et app4 utilisent une copie identique** de `utils/matomo.ts` et
`plugins/matomo.client.ts` (vérifiée par un test) jusqu'à leur adoption du layer en phase 6 ; app2 a aussi la copie de
`composables/useMatomo.ts` (partage des médailles).

Legacy Smarty : chaque gabarit et `utyGetMatomoScript()` envoient `disableCookies` avant la page vue. WordPress : réglage
du module « Connect Matomo » (checklist).

## 5. Configuration

Clés `runtimeConfig.public.matomoUrl` et `matomoSiteId`. **Le suivi est actif si et seulement si les deux sont
renseignés** ; `MATOMO_ENABLED` est supprimé.

| Application | Où | Variables | Dev | Préprod | Prod |
|---|---|---|---|---|---|
| app3 | `docker/.env` → conteneur (exécution) | `MATOMO_URL`, `APP3_MATOMO_SITE_ID` (→ `NUXT_PUBLIC_MATOMO_URL`, `NUXT_PUBLIC_MATOMO_SITE_ID`) | vides | 3 | nouveau site |
| app2 | `sources/app2/.env.preprod`, `.env.production` (build) | `MATOMO_URL`, `MATOMO_SITE_ID` | vides | 3 | 6 |
| app4 | `sources/app4/.env` (build) | `MATOMO_URL`, `MATOMO_SITE_ID` | vides | 3 | 7 |
| Legacy | `sources/commun/MyParams.php` | `MATOMO_SERVER_URL`, `MATOMO_SITE_ID_PUBLIC`, `MATOMO_SITE_ID_ADMIN` | 4 | 3 | 1, 2 |

`MATOMO_URL` vaut `https://matomo.kayak-polo.info`. Pour app3, c'est une exception à la règle « aucune nouvelle
variable » de SITE_PLATFORM.md § 3 : le numéro de site ne se déduit pas du domaine.

## 6. Comportement

### 6.1 Initialisation
- Avant toute page vue : `disableCookies`, `setTrackerUrl`, `setSiteId`, `addDownloadExtensions` (`ics`),
  `enableLinkTracking` (liens sortants et téléchargements), `enableHeartBeatTimer` (temps passé sur la dernière page).
- `matomo.js` est chargé une fois, en asynchrone ; s'il est bloqué, l'application fonctionne normalement.
- Rien n'est exécuté côté serveur (SSR).

### 6.2 Pages vues
- **Une page vue par page affichée**, envoyée à la fin du rendu (`page:finish`) puis après le rendu de l'en-tête :
  le titre est celui de la nouvelle page. Une redirection ne produit que la page finale.
- URL : `window.location.href` **complète** (préfixe `/admin2`, langue `/en`). Référent : la page précédente pour une
  navigation interne, `document.referrer` pour la première.
- Même origine et même chemin = même page : un changement de query ou de hash (onglet, filtre) n'est pas une page vue.

### 6.3 Erreurs (app3)
- 404 : page vue au titre `404/URL = {chemin encodé}/From = {référent encodé}` (rapport « Pages introuvables »).
- Autres erreurs : événement `Erreur` / `{code}` / `{chemin}`.

### 6.4 Recherche (app3)
- `/search?q=` envoie `trackSiteSearch(q, catégorie filtrée ou false, nombre de résultats)` **à la place** de la page
  vue (`definePageMeta({ analytics: 'manual' })`), une fois par mot-clé et par filtre.

### 6.5 Événements (app3)
Déclarés sur l'élément cliqué par `data-analytics-category`, `-action`, `-name` et, si besoin, `-value` (nombre ;
envoyé seulement avec un nom, à la position que Matomo lui donne), ou envoyés par `trackEvent({ category, action, name, value })` :

| Catégorie | Action | Nom | Élément |
|---|---|---|---|
| `Direct` | `Suivre en direct` | URL app2 visée | Boutons « Suivre en direct » (accueil, compétition, événement, groupe) |
| `Calendrier` | `Abonnement` / `Copie du lien` | URL du flux ICS | Bloc « Dans votre agenda » (le téléchargement `.ics` est compté comme téléchargement) |
| `Partage` | `facebook`, `email`… / `copie` / `natif` | URL partagée (article, page, album, photo) | Bouton « Partager » |
| `Médaille` | `ouvrir` | code de la médaille | Fenêtre Médaille (app2, app3 ; [FEATURE_MEDAL_SHARING.md](FEATURE_MEDAL_SHARING.md) § 12) |
| `Partage` | `natif`, `facebook`, `x`, `linkedin`, `whatsapp`, `email`, `copie`, `telechargement` | code de la médaille, **valeur** 1 (carré) ou 2 (story) | Actions de la fenêtre Médaille |
| `Langue` | `fr` / `en` | — | Sélecteur de langue |

### 6.6 Campagnes, QR codes et application installée (app2, app3, app4, api2)

Le plan de communication ([PLAN_COMMUNICATION_SAISON_2027.md](../../developer/in-progress/PLAN_COMMUNICATION_SAISON_2027.md) § 2)
marque chaque lien `?mtm_campaign=…&mtm_source=…&mtm_content=…`. Matomo lit ces paramètres dans l'URL de la page vue.

**Paramètres conservés après une redirection.** La première page vue d'une visite reprend les paramètres de campagne
(`mtm_*`, `utm_*`, `pk_*`, `matomo_*`, `piwik_*`) de l'URL d'arrivée quand une redirection côté client les a retirés
(`/admin2?mtm_…` → `/admin2/login`). Elle les ajoute seulement s'ils manquent à l'URL finale. Les pages suivantes ne
les portent pas.

**QR codes marqués.** L'adresse encodée dans un QR code généré par KPI porte une campagne permanente ;
l'adresse **écrite** à côté du QR code reste l'adresse propre, sans paramètres.

| QR code | Généré par | Paramètres ajoutés |
|---|---|---|
| Affiches d'un événement : site public (`qrcodes`) et application (`qrcode-app`) | api2, `EventQrCodesDocument` | `mtm_campaign=qrcode&mtm_medium=qr&mtm_source=affiche&mtm_content=evt-{id}` |
| Pied de page des PDF publics (PDF-DESIGN-08) | api2, `PdfRenderer` | `mtm_campaign=qrcode&mtm_medium=qr&mtm_source=pdf` |
| « Partager » d'app2 : événement ou groupe sélectionné | app2, `EventQrCode.vue` | `mtm_campaign=qrcode&mtm_medium=qr&mtm_source=app2&mtm_content=evt-{id}` ou `grp-{saison}-{code}` |
| Cartes de médailles : QR code et adresse écrite `/m/{jeton}` ([FEATURE_MEDAL_SHARING.md](FEATURE_MEDAL_SHARING.md) § 8) | api2 (`MedalCardText::qrUrl`), app3 (`server/routes/m/[token].get.ts`, 301) | `mtm_campaign=medailles&mtm_medium=qr&mtm_source=carte&mtm_content={code}&mtm_keyword={app2\|app3\|dernieres}` ; adresse tapée : `mtm_medium=carte&mtm_source=adresse` |

Non marqués : le QR code de la feuille de marque vers la console de scoring (outil interne) et les QR codes des
supports de communication, qui portent déjà leur propre campagne (kit de relais).

**Application installée (app2).** Le manifeste de la PWA lance `start_url` = `{scope}?mtm_campaign=pwa&mtm_source=ecran-accueil` :
chaque ouverture depuis l'icône est une visite de la campagne `pwa`. Le manifeste fixe `id` = `{scope}` (l'ancien
`start_url`), pour que les applications déjà installées restent la même application.

## 7. Vie privée

- Aucun cookie, aucun identifiant utilisateur (`setUserId` jamais utilisé, y compris dans app4).
- Côté Matomo (configuration) : IP anonymisée sur 2 octets, suppression des journaux bruts au-delà de 13 mois. Avec
  l'absence de cookie, ces réglages permettent l'exemption de consentement de la CNIL.
- La page « Données personnelles » d'app3 mentionne la mesure d'audience et propose l'opposition (iframe d'opt-out).

## 8. Critères d'acceptation

| ID | Critère |
|---|---|
| ANA-01 | Sans URL ou sans numéro de site, aucun script Matomo n'est chargé et aucune commande n'est envoyée. |
| ANA-02 | Avec la configuration, `matomo.js` est chargé une fois et `disableCookies`, `setTrackerUrl`, `setSiteId` précèdent la première page vue. |
| ANA-03 | Le premier chargement d'une page produit exactement une page vue. |
| ANA-04 | Une navigation suivie d'une redirection produit exactement une page vue, celle de la page finale. |
| ANA-05 | L'URL envoyée contient le préfixe de base de l'application (`/admin2/login` pour app4). |
| ANA-06 | Le titre envoyé est celui de la page affichée, pas celui de la précédente. |
| ANA-07 | Après une navigation interne, le référent est l'URL de la page précédente. |
| ANA-08 | Un changement de query ou de hash sur la même page ne produit pas de page vue. |
| ANA-09 | Le rendu serveur (SSR) d'app3 ne contient aucun appel à Matomo. |
| ANA-10 | La page 404 d'app3 envoie le titre `404/URL = …/From = …`. |
| ANA-11 | La page de recherche envoie une recherche interne avec le mot-clé, le filtre et le nombre de résultats, sans page vue en double. |
| ANA-12 | Les fichiers `.ics` sont comptés comme téléchargements. |
| ANA-13 | Les événements du § 6.5 sont envoyés avec les catégories, actions et noms indiqués. |
| ANA-14 | app2 et app4 utilisent une copie identique du code du layer. |
| ANA-15 | Les gabarits legacy envoient `disableCookies` avant la page vue. |
| ANA-16 | Une commande envoyée après le chargement de `matomo.js` (qui remplace `window._paq`) atteint Matomo : les navigations suivantes sont comptées. |
| ANA-17 | Une arrivée sur une URL avec paramètres de campagne, suivie d'une redirection côté client, produit une page vue dont l'URL porte ces paramètres. |
| ANA-18 | Les paramètres de campagne ne sont ajoutés qu'à la première page vue, et jamais quand l'URL finale porte déjà les siens. |
| ANA-19 | Le QR code d'une affiche d'événement encode l'adresse marquée `mtm_source=affiche&mtm_content=evt-{id}` ; l'adresse écrite sous le QR code n'a pas de paramètre. |
| ANA-20 | Le QR code du pied de page d'un PDF public encode l'adresse marquée `mtm_source=pdf` ; l'adresse écrite dans le pied de page n'a pas de paramètre. |
| ANA-21 | Le QR code « Partager » d'app2 encode l'adresse de l'événement ou du groupe marquée `mtm_source=app2`. |
| ANA-22 | Le manifeste d'app2 a `start_url` marquée `mtm_campaign=pwa&mtm_source=ecran-accueil` et `id` égal au scope. |

Vérification en navigateur (12/11/2026, builds locaux, Matomo simulé) : app4 `/admin2/` → `/admin2/login` = 1 page vue
avec `/admin2` ; app3 accueil → navigation → redirection, recherche, 404 et rendu serveur conformes.

## 9. Hors périmètre

- Tableau de bord Matomo intégré à app4.
- Mesure côté serveur (journaux Traefik) et suivi de l'API api2.
- Événements dans app2 et app4 (pages vues seulement ; le marquage du § 6.6 passe par l'URL).
