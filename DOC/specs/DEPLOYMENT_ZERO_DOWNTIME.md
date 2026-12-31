# Spécification — Déploiements sans coupure et builds sur GitHub

> **Statut** : ✅ Lot L1 en prod depuis le 2026-12-20 (v3.0.6 ; KPI #509, #512, #513, #517 ; `vps-manager` #4),
> bilans au § 7, checklist close : [DEPLOYMENT_ZERO_DOWNTIME_ROLLOUT_CHECKLIST.md](../developer/archive/infrastructure/DEPLOYMENT_ZERO_DOWNTIME_ROLLOUT_CHECKLIST.md).
> ✅ Lot L2 en prod depuis le 2026-12-21 (KPI #526, #527 ; `vps-manager` #7, #8), RTC-01 à RTC-07 vérifiés, checklist
> close : [DEPLOYMENT_ZERO_DOWNTIME_L2_ROLLOUT_CHECKLIST.md](../developer/archive/infrastructure/DEPLOYMENT_ZERO_DOWNTIME_L2_ROLLOUT_CHECKLIST.md).
> Lot L3 : codé le 2026-12-30 (branche `feat/github-builds-l3`, `vps-manager` `feat/github-builds-l3`), checklist :
> [DEPLOYMENT_ZERO_DOWNTIME_L3_ROLLOUT_CHECKLIST.md](../developer/in-progress/DEPLOYMENT_ZERO_DOWNTIME_L3_ROLLOUT_CHECKLIST.md).
> **Origine** : [DEPLOYMENT_DOWNTIME_STUDY.md](../developer/in-progress/DEPLOYMENT_DOWNTIME_STUDY.md), pistes 1 et 2 avec
> l'option B (config lue au démarrage pour app2 et app4).
> **Périmètre** : dépôt KPI (Makefile, `scripts/deploy/`, `docker/`, app2, app4, app3, workflows) et dépôt
> `vps-manager` (`deploy-wrapper.sh`, `.env` du VPS). Le développement local n'est pas modifié.
> **Hors périmètre** : images Docker sur GHCR (piste 3), blue/green (piste 4), retrait de WordPress (étude § 5).

## 1. Objectif

Un déploiement en préprod ou en prod :

- ne coupe **ni** l'admin2, **ni** le bord de terrain, **ni** api2, **ni** le legacy ;
- coupe le site public (app3) **5 s au plus** (redémarrage de son serveur Node) ;
- ne compile plus rien sur le VPS quand le workflow GitHub fournit les builds ;
- installe pour app2 et app4 un build **indépendant de l'environnement** : le même build convient à la préprod et à la prod.

## 2. Vue d'ensemble

Trois lots, livrables et déployables séparément, dans cet ordre :

| Lot | Contenu | Gain | Dépend de |
|---|---|---|---|
| **L1** — Bascule sans coupure | Builds dans des dossiers de version + bascule atomique d'un lien ; plus de redémarrage global ; images reconstruites avant d'arrêter quoi que ce soit ; app3 bloquant | Coupure → ≈ 0 | — |
| **L2** — Config au démarrage | app2 et app4 lisent `runtime-config.json`, écrit sur le serveur, au lieu de valeurs figées au build | Build indépendant de l'environnement | — (parallélisable avec L1) |
| **L3** — Builds sur GitHub | Le workflow de déploiement construit app2, app3 et app4, les transmet au VPS, qui les installe avec la mécanique de L1 | Déploiement ~7 min → < 1 min ; « déployé = testé » | L1, L2 |

Le build sur le VPS reste comme **solution de repli**. Il sert quand aucun build n'est fourni : cron de retour
automatique de la préprod expérimentale, déploiement manuel en SSH.

## 3. Glossaire

- **Version (release)** : le résultat d'un build d'une app pour un commit, rangé dans `sources/<app>/.releases/<id>/`,
  avec `<id>` = `<AAAAMMJJHHMMSS>-<sha12>` (l'ordre alphabétique est l'ordre chronologique ; deux builds du même
  commit ne se marchent pas dessus). Son contenu a la forme de l'ancien `.output/` (`public/` pour app2/app4,
  `public/` + `server/` pour app3), plus `RELEASE` (app, sha, env, date) et `ASSETS` (fichiers `_nuxt/` produits par
  cette version).
- **Version active** : celle désignée par le lien symbolique `sources/<app>/.output` → `.releases/<id>`. nginx et
  app3 lisent toujours `.output`, comme aujourd'hui.
- **Bascule** : remplacement atomique du lien `.output` (`ln -sfn` vers un lien temporaire puis `mv -T`). Il n'existe
  aucun instant où `.output` est absent ou à moitié rempli.
- **Config d'exécution** : `sources/<app>/runtime-config.json`, propre à l'environnement, lu par app2/app4 au démarrage.

## 4. Lot L1 — Bascule sans coupure

### 4.1 Dossiers de version et bascule (app2, app3, app4)

Nouveau script versionné dans le dépôt KPI, **`scripts/deploy/release.sh`**, appelé par le Makefile (et non par
le wrapper directement). Sous-commandes :

| Commande | Effet |
|---|---|
| `release.sh build <app> <env> <sha>` | Copie `sources/<app>/` (et `sources/kpi-layer/` pour app3) dans `.releases/.build-<id>/`, **sans** `node_modules`, `.output`, `.releases` ni `.nuxt`, avec le `package-lock.json` versionné (`git show HEAD:`). Y lance le build dans un conteneur `node:22-alpine` jetable, **sous l'utilisateur courant** (pas root) : même commande que les anciennes cibles `app*_generate_<env>` (`APP_ENV=<env>`, `.env.<env>` pour app2, `nuxt build` pour app3). Déplace la sortie dans `.releases/<id>/` et affiche `<id>` sur stdout. Le dossier servi n'est jamais touché. |
| `release.sh install <app> <sha> <archive.tar.gz>` | (L3) Décompresse une archive fournie dans `.releases/<id>/` après vérification (§ 6.4). |
| `release.sh adopt <app>` | Si `.output` est un dossier réel (serveurs d'avant L1), le range dans `.releases/<date>-initial/` et crée le lien. Reprend d'abord la propriété des fichiers construits en root (conteneur jetable `alpine chown`). Idempotent. |
| `release.sh activate <app> <id>` | `adopt`, puis copie dans la nouvelle version les fichiers listés dans `ASSETS` de la version active encore absents (liens physiques), puis bascule `.output`. |
| `release.sh current <app>` | Affiche l'`<id>` de la version active (vide si `.output` n'est pas un lien). |
| `release.sh prune <app>` | Garde la version active et les **2** plus récentes autres ; supprime les autres et les `.build-*` restés. |

Cibles Makefile : `make release_deploy app=… env=…` (build sur le commit courant + bascule + nettoyage), utilisée
par `app2_generate_<env>`, `app4_generate_<env>`, `app3_generate_<env>` (+ redémarrage d'app3) ;
`release_current`, `release_list`, `release_activate app=… id=…` (rollback manuel). Le wrapper appelle
`release.sh` directement (il lui faut l'`<id>`).

- **Premier passage** : `adopt` (appelé par le wrapper juste après le `git reset`, puis par chaque `activate`).
- **Anciens chunks conservés** : grâce au report des fichiers de `ASSETS` lors de `activate`, un onglet resté
  ouvert sur l'ancienne version trouve encore ses fichiers JS. Le report se limite à **une** version : seuls les
  fichiers produits par la version active sont repris, pas ceux qu'elle avait elle-même hérités. Cela corrige le
  constat de [PWA_AUTO_UPDATE.md § 6](PWA_AUTO_UPDATE.md).
- Ce mode est **réservé à la préprod et à la prod** : en dev, `.output` reste un dossier ordinaire produit par
  `nuxt generate` / les serveurs de dev. Les cibles `app*_generate_*` existantes restent disponibles pour le dev.
- `.releases/` est ajouté aux `.gitignore` (racine et apps).

### 4.2 app3 : lire la version active au démarrage

Montage et commande du conteneur `app3` (`compose.preprod.yaml`, `compose.prod.yaml`) :

- monter `../sources/app3:/srv/app3:ro` au lieu de `../sources/app3/.output:/app/.output:ro`. Un montage pointant
  sur un lien symbolique serait figé à la création du conteneur ;
- commande : `cd "$(readlink -f /srv/app3/.output)" && exec node server/index.mjs`. Le processus travaille sur le chemin
  **réel** de sa version. Une bascule pendant qu'il tourne ne mélange donc pas les fichiers de deux versions.
  La nouvelle version est prise au redémarrage qui suit la bascule (`docker restart ${APPLICATION_NAME}_app3`).
- Le message « app3 non construit » est conservé quand `.output` n'existe pas.

### 4.3 Ne plus redémarrer toute la pile

Dans `deploy-wrapper.sh`, l'étape finale `make docker_<env>_restart` est **supprimée**. Seuls les composants qui
en ont besoin sont relancés :

| Composant | Prise en compte du nouveau code | Action |
|---|---|---|
| Legacy PHP (`kpi`) | opcache revalide les fichiers (réglage par défaut) | aucune |
| api2 | `make api2_cache_clear` (recyclage à chaud, déjà en place) | inchangé |
| `event-cache-worker` | démon CLI qui garde le code en mémoire | `docker restart ${APPLICATION_NAME}_event_cache_worker` si `sources/api2/` a changé (pas de trafic HTTP, donc pas de coupure visible) |
| app2 / app4 | nginx sert la version active à la requête suivante | aucune (la bascule suffit) |
| app3 | serveur Node | redémarrage après bascule (§ 4.2) |
| `db`, `dbwp`, `gotenberg`, `nginx_static` | — | **jamais** redémarrés par un déploiement, sauf si leur image ou leur config change (§ 4.4) |

Une config nginx modifiée reste prise en compte par `make nginx_static_reload` (rechargement sans coupure).
Le wrapper l'appelle quand `docker/config/nginx-static/` change (conf montée par dossier : `nginx -s reload` relit bien la nouvelle version, ce qu'un montage de fichier empêchait).

### 4.4 Construire les images avant d'arrêter

`make docker_<env>_rebuild` devient :

1. `docker compose -f docker/compose.<env>.yaml build` (avec le cache Docker) **pendant que l'ancienne pile tourne** ;
2. `docker compose -f docker/compose.<env>.yaml up -d --remove-orphans`. Il ne recrée que les conteneurs dont
   l'image ou la config a changé.

Il n'y a plus de `down`. L'ancien comportement (`down` + `build --no-cache` + `up`) reste disponible sous
`make docker_<env>_rebuild_full`, pour un usage manuel exceptionnel. Le déploiement ne l'appelle jamais.

### 4.5 Ordre des étapes du wrapper

1. Snapshot du SHA courant ; refus immédiat, sans rien modifier, si le SHA cible n'a pas `scripts/deploy/release.sh` ;
2. `git fetch` + `git reset --hard <sha>` (inchangé), puis `release.sh adopt` et `current` pour chaque app (versions
   actives notées pour le rollback) ;
3. si `docker/` a changé : `docker_<env>_rebuild` (§ 4.4) ;
4. **builds** des apps concernées (L3 : `release_install` ; sinon `release_build`). Aucun service n'est touché à ce stade ;
5. composer legacy, puis api2 (composer, backup DB en prod, migrations, `api2_cache_clear`) : inchangé ;
6. **bascules** : `release_activate` pour chaque app construite, redémarrage d'app3 si elle a basculé,
   `event-cache-worker` si besoin (§ 4.3) ;
7. smoke tests (avec `www` inclus, § 4.6) ;
8. succès → `release_prune` ; échec → rollback (§ 4.7).

Les bascules sont regroupées **après** les étapes longues : le changement visible tient en quelques secondes.

### 4.6 app3 devient bloquant

app3 sert `www` depuis le 2026-12-07. La règle « app3 non bloquant tant que le site n'a pas basculé sur www »
(`SITE_PLATFORM.md` § 6, rappelée dans le wrapper) a donc atteint sa condition de fin. Un échec de build ou
d'installation d'app3 met `deploy_ok=0` comme pour les autres briques.

L'URL `https://www.<domaine>/healthz` (préprod : `https://preprod.kayak-polo.info/healthz`) est ajoutée à
`SMOKE_URLS_PRODUCTION` / `SMOKE_URLS_PREPROD` (`.env` du VPS), comme prévu par `SITE_PLATFORM.md` § 6 pour la
phase 5. Le smoke test vérifiera aussi `/runtime-config.json` d'app2 et `/admin2/runtime-config.json` (après L2).

### 4.7 Rollback

Le rollback **re-bascule** les liens sur les versions actives notées au snapshot (opération immédiate, sans
rebuild), puis :

- `git reset --hard` sur l'ancien SHA (inchangé) ;
- si les images ont été reconstruites : `docker_<env>_rebuild` sur l'ancien code (§ 4.4, toujours sans `down`) ;
- si api2 a changé : `api2_cache_clear` (inchangé) ;
- redémarrage d'app3 si elle avait basculé.

Une version qui n'a jamais été activée reste dans `.releases/`. `release_prune` l'éliminera au déploiement suivant.

### 4.8 Sonde de mesure

**`scripts/deploy/downtime-probe.sh <durée_s> <url>…`** interroge chaque URL toutes les secondes pendant la durée
donnée, puis affiche par URL le nombre de mesures en échec (réussite = 2xx ou 3xx : la redirection de `/admin/` vers la connexion prouve que le service répond) et chaque coupure avec sa durée et ses codes. Elle se lance
depuis le poste du propriétaire pendant un déploiement préprod. Une mesure de référence est prise **avant** L1.

## 5. Lot L2 — Config lue au démarrage (app2, app4)

### 5.1 Contenu de la config

Clés acceptées (liste blanche). Ce sont les clés actuelles de `runtimeConfig.public`, toutes de type chaîne :

| app2 | app4 |
|---|---|
| `apiBaseUrl`, `backendBaseUrl`, `publicSiteUrl`, `matomoUrl`, `matomoSiteId`, `appEnv` | `api2BaseUrl`, `legacyBaseUrl`, `app2BaseUrl`, `publicSiteUrl`, `matomoUrl`, `matomoSiteId`, `appEnv` |

`baseUrl` reste fixé au build : il vaut la même chose partout, et le manifest PWA ainsi que les chemins des
assets en dépendent.

### 5.2 Chargement dans les apps

- Nouveau plugin **`plugins/00.runtime-config.client.ts`** dans app2 et app4 (`enforce: 'pre'`, asynchrone, attendu).
  Il s'exécute avant `matomo.client.ts`, `token-refresh.client.ts` et tout appel d'API.
- Il lit `<baseURL>runtime-config.json` avec `cache: 'no-store'`, ne retient que les clés de la liste blanche
  dont la valeur est une chaîne, et les écrit dans `useRuntimeConfig().public`.
- **Repli**, dans cet ordre :
  1. fichier absent (404, cas du dev) → valeurs du build (celles de `.env.development` en dev) ;
  2. erreur réseau (hors ligne) → dernière config valide, gardée dans `localStorage` (`kpi-runtime-config`) ;
  3. sinon, valeurs du build.

  Une réponse valide met à jour `localStorage`.
- La logique (lecture, liste blanche, repli) vit dans une fonction pure `utils/runtimeConfig.ts`, testée
  unitairement. Le plugin ne fait que l'appeler.
- Audit à faire : aucun module ne doit lire `useRuntimeConfig()` au **chargement** (hors fonction), car il
  capturerait les valeurs du build. Les cas trouvés sont corrigés.
- Le fichier reste **hors du service worker** : aucune règle `runtimeCaching` ne correspond aux `.json`, et le
  precache est vide. Un test vérifie que le `sw.js` généré ne le mentionne pas.

### 5.3 Ce qui dépendait encore de l'environnement au build

- **app2, `workbox.runtimeCaching`** : la règle « API toujours sur le réseau » est construite depuis
  `apiBaseUrl`. Elle est remplacée par une règle sur le chemin, quel que soit le domaine :
  `({ url }) => /^\/api2?\//.test(url.pathname)` → `NetworkOnly`.
- `APP_ENV` / `appEnv` : il passe dans la config d'exécution. Le build de CI ne fixe plus `APP_ENV=production`, et
  le bandeau « préprod expérimentale » lit `appEnv` après le chargement de la config.

### 5.4 Écriture du fichier sur le serveur

- Nouveau script **`scripts/deploy/write-runtime-config.sh <app>`** et cible **`make runtime_config_write`**
  (écrit les deux fichiers). Ils lisent `docker/.env` (déjà inclus par le Makefile) et écrivent
  `sources/app2/runtime-config.json` et `sources/app4/runtime-config.json` (gitignorés), avec un JSON trié et
  stable.
- **Validation** avant écriture, sinon échec et fichier existant conservé :
  - URL : `^https?://[^"\\ ]+$`, sans `/` final ;
  - site Matomo : `^[0-9]*$` ;
  - `appEnv` : `preprod` ou `production`.
- Nouvelles variables de `docker/.env` (et de `.env.dist`, avec des exemples) :

  | Variable | Clé |
  |---|---|
  | `KPI_ENV` (`preprod` / `production`) | `appEnv` (les deux apps) |
  | `MATOMO_URL` (existe déjà) | `matomoUrl` (les deux apps) |
  | `APP2_API_BASE_URL`, `APP2_BACKEND_BASE_URL`, `APP2_PUBLIC_SITE_URL`, `APP2_MATOMO_SITE_ID` | clés d'app2 |
  | `APP4_API2_BASE_URL`, `APP4_LEGACY_BASE_URL`, `APP4_APP2_BASE_URL`, `APP4_PUBLIC_SITE_URL`, `APP4_MATOMO_SITE_ID` | clés d'app4 |

  Valeurs initiales : **recopiées des fichiers `sources/app2/.env.production|.env.preprod` et
  `sources/app4/.env` présents aujourd'hui sur chaque VPS**. Ils font foi, pas les copies locales. Exception :
  `APP2_PUBLIC_SITE_URL`, absente en préprod (le build retombait sur `https://kpi.localhost`) et restée sur
  `https://beta.kayak-polo.info` en prod (redirigé vers `www` depuis la phase 5) : elle vaut l'adresse du site
  public (`https://preprod.kayak-polo.info`, `https://www.kayak-polo.info`). Relevé du 2026-12-20 dans la checklist.
- Le wrapper appelle `make runtime_config_write` à chaque déploiement, avant les bascules. Changer une valeur
  hors déploiement : modifier `docker/.env` puis lancer `make runtime_config_write`. Il n'y a ni rebuild ni
  redémarrage.

### 5.5 nginx

Dans `nginx-static/prod/default.conf`, un bloc par app : app2 (`server_name ~^app\.`) et app4 (`default_server`,
préfixe `/admin2` déjà retiré par Traefik) :

```nginx
location = /runtime-config.json {
    alias /srv/app2/runtime-config.json;   # /srv/app4/… dans le bloc app4
    default_type application/json;
}
```

`Cache-Control: no-store` vient du `map` des politiques de cache (une ligne `runtime-config.json`), pas d'un
`add_header` dans la `location` : il y annulerait tous ceux du `server`, en-têtes de sécurité compris. La config
de dev (`nginx-static/dev/default.conf`) reçoit le même bloc et la même ligne. Le fichier absent répond 404, ce qui déclenche
le repli sur les valeurs du build.

### 5.6 Fin des fichiers `.env.production` / `.env.preprod` des apps

Pendant L2, le build sur le VPS (`release.sh build`) les lit encore : si la config d'exécution ne se charge pas
(erreur HTTP, première visite hors ligne), l'app garde au moins les valeurs de son environnement. Le build de L3
(GitHub, un seul build pour la préprod et la prod) ne les utilise plus ; ils restent sur les serveurs jusqu'à la
clôture de L3 (rollback possible), puis sont supprimés (checklist).
`.env.development` reste la source des valeurs de dev.

## 6. Lot L3 — Builds sur GitHub

### 6.1 Workflow réutilisable de build

Nouveau **`.github/workflows/build-releases.yml`** (`on: workflow_call`, entrée `sha`) :

- matrice `app2`, `app3`, `app4`, Node 22, cache npm ;
- `npm ci` puis `nuxt generate` (app2/app4) ou `nuxt build` (app3), **sans aucune variable propre à un
  environnement** (seulement `NODE_ENV=production`) ;
- contrôles existants rejoués : `check-sw-prompt.mjs`, `check-html-shell.mjs` ;
- archive `<app>-<sha>.tar.gz` du contenu de `.output/`, avec un fichier `RELEASE` (`app`, `sha`, date) et sa
  somme SHA-256 (`release.sh package`). L'outil d'archive est pris dans le commit du **workflow** (`main`), pas
  dans celui qu'on construit : une branche expérimentale ou un tag antérieurs au lot L3 n'ont pas `package` ;
- publication en *artifact* GitHub `releases-<sha>` (une archive par app + `SHA256SUMS`), **rétention 30 jours**.

Les trois apps sont construites **à chaque fois**, qu'elles aient changé ou non : l'archive d'un SHA est complète
et ne dépend pas du diff.

### 6.2 Préprod

`deploy-preprod.yml` et `deploy-preprod-experimental.yml` :

1. job `build` = appel de `build-releases.yml` avec le SHA à déployer ;
2. job `deploy` (`needs: build`) : télécharge l'artifact, le copie sur le VPS par `scp` dans
   `/home/deploy/incoming/<sha>/`, avec la clé SSH déjà utilisée, puis lance
   `deploy-wrapper.sh preprod <sha> --artifacts /home/deploy/incoming/<sha>`
   (`scripts/deploy/ssh-deploy.sh … --artifacts <dossier>`, qui transmet aussi `--experimental --branch --ttl`).
   Une copie ratée vaut `result=unreachable` : le wrapper n'a pas tourné, le job `deploy-retry` retente depuis une
   autre machine et aucune PR de revert n'est ouverte. Un build en échec ne touche pas le serveur (pas de revert).

Le VPS ne contacte jamais GitHub : **aucun jeton GitHub n'est stocké sur le serveur**.

### 6.3 Production : réutiliser le build de la préprod

`deploy-prod.yml`, après la vérification « le ref est sur main » :

1. cherche un run réussi de `Deploy preprod` sur ce SHA (`gh run list --workflow deploy-preprod.yml --commit <sha>
   --status success`) et télécharge son artifact `releases-<sha>` (`actions/download-artifact` avec `run-id`) ;
2. **à défaut** (artifact expiré, SHA jamais passé par la préprod, commit de bump ignoré par `paths-ignore`),
   appelle `build-releases.yml`. Le journal du run indique lequel des deux chemins a été pris ;
3. copie et lance le wrapper comme en préprod (`production … --artifacts …`).

### 6.4 Côté VPS

- `deploy-wrapper.sh` accepte `--artifacts <dossier>`, et seulement `/home/deploy/incoming/<sha>`. Avant le
  `git reset`, il lit `scripts/deploy/release.sh` dans le SHA cible (`git show`) et lance `release.sh verify` :
  `SHA256SUMS` juste, les trois archives présentes, et le `RELEASE` de chacune porte **la même app et le même SHA**
  que ceux demandés. Toute anomalie arrête le déploiement avant la moindre modification, avec un message explicite.
- Un SHA dont `release.sh` ne sait pas installer (antérieur au lot L3, par exemple un retour à un vieux tag) ignore
  les archives, avec un avertissement, et construit sur le VPS.
- Avec `--artifacts`, l'étape « builds » appelle `release.sh install <app> <archive> <sha>` pour chacune des apps à
  mettre à jour : extraction dans `.releases/.build-<id>/`, `installed_at` ajouté au `RELEASE`, `ASSETS` écrit,
  puis renommage en `.releases/<id>/`. Sans `--artifacts` (cron `--check-expiry`, appel manuel), elle appelle
  `release.sh build` (L1).
- La sélection des apps reste celle du diff actuel. Une app inchangée n'est ni installée ni basculée.
- Le mode expérimental dépose `experimental-flag.json` dans la version **après installation et avant bascule**.
- `/home/deploy/incoming/<sha>/` est supprimé en fin de déploiement, qu'il réussisse ou non.

### 6.5 Effets sur la CI

Le job `build-nuxt` de `ci.yml` (sur les PR) est inchangé : il continue de valider chaque PR. `build-releases.yml`
ne tourne que dans les workflows de déploiement.

## 7. Critères d'acceptation

### Lot L1

- **DPL-01** — Pendant un déploiement préprod qui reconstruit app2, app4 et api2, la sonde (§ 4.8) relève
  **0 s** en échec (ni 2xx ni 3xx) sur `/admin2/`, `https://app.<domaine>/`, `/api2/doc` et une page legacy (`/admin/`).
- **DPL-02** — Pendant le même déploiement, `https://www.<domaine>/` ne cumule pas plus de **5 s** en échec.
- **DPL-03** — Pendant un déploiement qui ne change que du PHP legacy, aucun conteneur n'est redémarré
  (`docker ps` : `Up` inchangé pour tous les conteneurs), et le changement est visible dans les 5 s.
- **DPL-04** — `release.sh activate` sur un `.output` dossier réel le range dans `.releases/initial-*` et crée le
  lien. Relancée, la commande ne change rien (test automatisé sur dossier temporaire).
- **DPL-05** — Pendant la bascule, une boucle de lecture de `.output/public/index.html` ne rencontre jamais
  d'erreur (test automatisé).
- **DPL-06** — Après une bascule, un fichier `/_nuxt/v<ancien>/…js` de la version précédente répond toujours 200.
- **DPL-07** — `release.sh prune` laisse exactement la version active et les 2 précédentes.
- **DPL-08** — Un déploiement qui change un Dockerfile n'arrête aucun conteneur pendant la phase de build
  (`docker compose ps` montre l'ancienne pile `Up` tant que `build` tourne).
- **DPL-09** — Un smoke test KO provoque un rollback qui rétablit les versions actives d'avant en moins de 10 s
  (hors rebuild d'images), vérifié en préprod avec une URL de smoke volontairement fausse.
- **DPL-10** — Un échec du build d'app3 fait échouer le déploiement et déclenche le rollback.
- **DPL-11** — Le processus app3 démarré sur une version continue de la servir après une bascule, jusqu'à son
  redémarrage. Ses fichiers sont lus par le chemin réel, pas par `.output`.

**Bilans du lot L1** (sonde § 4.8, une mesure par seconde ; détail dans la checklist close) :

| URL | Référence (avant L1) | Préprod (L1.3, rebuild complet) | Prod (v3.0.6) |
|---|---|---|---|
| `/admin2/` | 3 min 54 s | 0 s | 0 s |
| `app.<domaine>/` | 3 min 55 s | 0 s | 0 s |
| `/api2/doc` | 4 min 31 s | 0 s | 34 s (1) |
| `/admin/` (legacy) | ≈ 4 min 30 s | 0 s | 0 s |
| `/healthz` (app3) | 4 min 55 s | 2 s | 11 s (1) |
| Durée du déploiement | 7 à 10 min | ≈ 3 min (rebuild complet), 31 s (#517) | 36 s (#517) |

DPL-01 et DPL-02 tenus en préprod ; DPL-09 vérifié (URL de smoke fausse → rollback, run rouge attendu).
(1) Premier déploiement prod : `db`, `dbwp` et `api2` recréés sur des images reconstruites par le rebuild complet
de la préprod (cache Docker partagé). Le healthcheck d'api2 au démarrage (#517, `start_interval: 1s`, comme app3
avec #513) ramène une telle recréation à quelques secondes ; une recréation de la base reste une coupure courte
d'api2 (500 pendant le redémarrage de MariaDB).

### Lot L2

- **RTC-01** — Avec un `runtime-config.json` valide, l'app utilise ses valeurs (URL d'api2 visible dans les
  requêtes réseau) et non celles du build (test unitaire sur `utils/runtimeConfig.ts` + vérification en préprod).
- **RTC-02** — Une clé hors liste blanche, ou une valeur non textuelle, est ignorée (test unitaire).
- **RTC-03** — Fichier absent (404) → valeurs du build ; erreur réseau → dernière config de `localStorage`,
  sinon valeurs du build (tests unitaires, un par cas).
- **RTC-04** — Matomo et le rafraîchissement du jeton (app4) lisent la config chargée : aucune requête vers l'URL
  du build quand la config d'exécution diffère (test du plugin d'ordre).
- **RTC-05** — Le `sw.js` généré ne contient ni `runtime-config.json` ni de domaine d'API (contrôle ajouté à
  `check-sw-prompt.mjs` ou script frère, rejoué en CI).
- **RTC-06** — `make runtime_config_write` refuse une URL invalide, un site Matomo non numérique ou un `KPI_ENV`
  inconnu, et conserve alors le fichier existant (tests sur `write-runtime-config.sh`, ajoutés à `tests-ci-scripts`).
- **RTC-07** — `GET /runtime-config.json` (app2) et `GET /admin2/runtime-config.json` répondent 200,
  `application/json`, `Cache-Control: no-store` (test de config nginx ajouté à `nginx-static.test.mjs`).
- **RTC-08** — Le **même** build d'app2 et d'app4 (mêmes octets) fonctionne en préprod et en prod, chacun avec son
  propre `runtime-config.json` (vérifié à la première promotion L3).

### Lot L3

- **ART-01** — Pour un SHA donné, `build-releases.yml` publie trois archives et un `SHA256SUMS`, chaque archive
  contenant un `RELEASE` au bon SHA (format testé par `release.test.mjs`, `package` ; artifact vérifié au premier
  déploiement préprod).
- **ART-02** — Un déploiement préprod avec `--artifacts` ne lance **aucun** `npm` ni `nuxt` sur le VPS
  (`ps -u deploy` pendant le déploiement, journal du wrapper).
- **ART-03** — Un `SHA256SUMS` faux, ou une archive dont le `RELEASE` porte un autre SHA, arrête le déploiement
  avant toute modification (code, versions actives et conteneurs inchangés). Tests `release.test.mjs` (`verify`,
  `install`) ; wrapper rejoué en préprod avec un `SHA256SUMS` faux.
- **ART-04** — Un déploiement prod d'un SHA déjà déployé en préprod réutilise son artifact (le journal du run
  l'indique, aucun job de build). Sans artifact disponible, le build est relancé et le journal l'indique.
- **ART-05** — Durée totale d'un déploiement préprod qui touche app2, app4 et app3 : **< 2 min** côté VPS
  (étape SSH du workflow).
- **ART-06** — Sans `--artifacts` (cron `--check-expiry`), le déploiement aboutit avec un build sur le VPS, et
  DPL-01/02 restent vrais.
- **ART-07** — Aucun secret ni jeton GitHub n'est ajouté sur le VPS.

## 8. Tests

- `scripts/deploy/*.sh` : tests `node --test` dans `scripts/deploy/*.test.mjs` (dossiers temporaires, sans
  Docker), ajoutés au job `tests-ci-scripts`.
- `utils/runtimeConfig.ts` (app2, app4) : Vitest, avec le cliquet de couverture habituel.
- Workflows : un premier passage en préprod de chaque lot, sonde lancée, avant toute prod.

## 9. Déploiement (ordre et étapes humaines)

Checklist détaillée (commande, lieu, résultat attendu, ☐) du lot L1, close :
[DEPLOYMENT_ZERO_DOWNTIME_ROLLOUT_CHECKLIST.md](../developer/archive/infrastructure/DEPLOYMENT_ZERO_DOWNTIME_ROLLOUT_CHECKLIST.md).
Celle des lots L2 et L3 sera écrite dans `DOC/developer/in-progress/` au début de leur implémentation. Grandes étapes :

1. **Mesure de référence** : sonde pendant un déploiement préprod actuel.
2. **L1** : PR KPI (scripts, Makefile, compose) + PR vps-manager (wrapper) ; ajout de `www` aux `SMOKE_URLS_*`
   du VPS ; déploiement préprod avec sonde ; puis prod.
3. **L2** : recopie des valeurs `.env.production|.env.preprod` des apps dans `docker/.env` de chaque VPS ;
   PR KPI ; préprod puis prod ; vérification de Matomo (visites reçues dans les bons sites).
4. **L3** : PR KPI (workflows) + PR vps-manager (`--artifacts`) ; préprod ; première prod en promotion (RTC-08,
   ART-04).
5. Clôture : suppression des `.env.production|.env.preprod` d'app2/app4 sur les serveurs, mise à jour du
   runbook, de `TARGET_ARCHITECTURE.md`, de `PWA_AUTO_UPDATE.md` § 6 et de `CLAUDE.md`.

## 10. Risques et parades

| Risque | Parade |
|---|---|
| Un lien symbolique mal suivi par un montage Docker | Montages sur le dossier de l'app, jamais sur `.output` (§ 4.2). nginx suit les liens dans la zone montée (réglage par défaut `disable_symlinks off`). DPL-01 le vérifie. |
| Disque : versions accumulées | `release_prune` (3 versions par app, ~quelques dizaines de Mo chacune). |
| Config d'exécution absente en prod | Smoke test sur les deux `runtime-config.json` (§ 4.6) → rollback ; repli `localStorage` côté navigateur. |
| Un module lit la config avant le plugin | Audit (§ 5.2) + RTC-04. |
| Artifact expiré au moment de la prod | Rebuild automatique du même SHA (§ 6.3). Le build étant indépendant de l'environnement, seul l'horodatage `buildId` diffère. |
| Composer réinstalle `vendor/` pendant que le site tourne | Inchangé par rapport à aujourd'hui (fenêtre courte). Traité par la piste 3, hors périmètre. |
