# Déploiement sans coupure, lot L2 — checklist de mise en service

**Créée le** : 20 décembre 2026 — **close le 30 décembre 2026** (archivée).
**Spec** : [DEPLOYMENT_ZERO_DOWNTIME.md](../../../specs/DEPLOYMENT_ZERO_DOWNTIME.md) § 5 (critères RTC-01 à RTC-08).
**Bilan** : lot L2 en service en préprod et en prod (#526, #527, vps-manager #7 et #8 ; prod v3.0.14 le 30/12) ;
RTC-01 à RTC-07 vérifiés. RTC-08 (même build en préprod et en prod) et la clôture (suppression des `.env.*` des apps
sur les serveurs) sont repris par la checklist du lot L3 :
[DEPLOYMENT_ZERO_DOWNTIME_L3_ROLLOUT_CHECKLIST.md](../../in-progress/DEPLOYMENT_ZERO_DOWNTIME_L3_ROLLOUT_CHECKLIST.md).

> **Convention** (comme le [runbook](../../infrastructure/DEPLOYMENT_RUNBOOK.md)) : ⌨️ poste de dev ·
> 🖥 VPS (SSH, en tant que `laurent`) · 🌐 interface GitHub · 📦 autre dépôt (`vps-manager`, privé).

**Ce que change L2** : app2 et app4 lisent au démarrage `runtime-config.json`, écrit sur le serveur depuis
`docker/.env` à chaque déploiement (`make runtime_config_write`), au lieu des valeurs figées au build. Changer une
URL ou un site Matomo ne demande plus de rebuild : modifier `docker/.env` puis `make runtime_config_write`.
Pendant L2, le build sur le VPS garde ses fichiers `.env.*` comme filet (spec § 5.6).

**Retour arrière** : revert de la PR KPI et redéploiement. Les `runtime-config.json` restés sur le disque et
les nouvelles lignes de `docker/.env` sont sans effet sur un build sans le plugin.

---

## 1. ⌨️ Tester en local (dev)

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `make ci_scripts_test` | Vert ; `write-runtime-config.test.mjs` passe (RTC-06). La suite nginx (RTC-07) est sautée sans binaire `nginx` local, elle tourne en CI |☑ |
| 2 | `make app2_test` puis `make app4_test` | Verts (`runtimeConfig.spec.ts`, `runtime-config-plugin.spec.ts` : RTC-01 à RTC-04) |☑ |
| 3 | `make app2_generate_dev` puis `node scripts/ci/check-sw-prompt.mjs sources/app2/.output/public/sw.js` | `OK: … sans domaine ni runtime-config.json` (RTC-05) |☑ |
| 4 | `curl -sk -o /dev/null -w '%{http_code}\n' https://app.kpi.localhost/runtime-config.json` | `404` : en dev le fichier n'existe pas, l'app garde ses valeurs de `.env.development` |☑ |
| 5 | Navigateur sur `https://app.kpi.localhost/` et `https://kpi.localhost/admin2/` | Les apps fonctionnent comme avant (résultats, connexion). 30/12 : 404 sur les deux, car `kpi_nginx_static` était arrêté (code 127) : créé avant #527, il montait encore l'ancien fichier de conf supprimé. Remède : `docker compose --env-file docker/.env -f docker/compose.dev.yaml up -d --force-recreate --no-deps nginx_static` (ou `make docker_dev_up`) → 200 | ☑ |

## 2. 🖥 `docker/.env` des deux serveurs (avant le merge)

Les valeurs viennent des fichiers `.env` d'app2 et d'app4 présents sur le VPS (relevé du 20/12/2026), sauf
`APP2_PUBLIC_SITE_URL` : absente en préprod (le build retombait sur `https://kpi.localhost`) et restée sur
`https://beta.kayak-polo.info` en prod, elle prend l'adresse du site public (spec § 5.4). `MATOMO_URL` existe déjà.

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | `cd /data/kpi_preprod && cp docker/.env docker/.env.avant-l2 && nano docker/.env` : ajouter à la fin le bloc **Préprod** ci-dessous | — | ☑ |
| 2 | `grep -cE '^(KPI_ENV\|APP2_[A-Z0-9_]*\|APP4_[A-Z0-9_]*)=' docker/.env` et `grep '^MATOMO_URL=' docker/.env` | `10` hors lignes `APP2_DEV_MEM_LIMIT` / `APP4_DEV_MEM_LIMIT` éventuelles ; `MATOMO_URL=https://matomo.kayak-polo.info` | ☑ |
| 3 | `cd /data/kpi && cp docker/.env docker/.env.avant-l2 && nano docker/.env` : ajouter à la fin le bloc **Prod** ci-dessous | — | ☑ |
| 4 | Même contrôle qu'au n° 2 dans `/data/kpi` | Idem | ☑ |

Bloc **Préprod** (`/data/kpi_preprod/docker/.env`) :

```bash
# Config d'exécution d'app2 et app4 (DEPLOYMENT_ZERO_DOWNTIME.md § 5.4)
KPI_ENV=preprod
APP2_API_BASE_URL=https://preprod.kayak-polo.info/api2
APP2_BACKEND_BASE_URL=https://preprod.kayak-polo.info
APP2_PUBLIC_SITE_URL=https://preprod.kayak-polo.info
APP2_MATOMO_SITE_ID=3
APP4_API2_BASE_URL=https://preprod.kayak-polo.info/api2
APP4_LEGACY_BASE_URL=https://preprod.kayak-polo.info
APP4_APP2_BASE_URL=https://app.preprod.kayak-polo.info
APP4_PUBLIC_SITE_URL=https://preprod.kayak-polo.info
APP4_MATOMO_SITE_ID=3
```

Bloc **Prod** (`/data/kpi/docker/.env`) :

```bash
# Config d'exécution d'app2 et app4 (DEPLOYMENT_ZERO_DOWNTIME.md § 5.4)
KPI_ENV=production
APP2_API_BASE_URL=https://kayak-polo.info/api2
APP2_BACKEND_BASE_URL=https://kayak-polo.info
APP2_PUBLIC_SITE_URL=https://www.kayak-polo.info
APP2_MATOMO_SITE_ID=6
APP4_API2_BASE_URL=https://www.kayak-polo.info/api2
APP4_LEGACY_BASE_URL=https://www.kayak-polo.info
APP4_APP2_BASE_URL=https://app.kayak-polo.info
APP4_PUBLIC_SITE_URL=https://www.kayak-polo.info
APP4_MATOMO_SITE_ID=7
```

## 3. ⌨️ 🌐 📦 PR, CI et merge

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | 🌐 PR KPI `feat/runtime-config-l2` → `main` | CI verte (tests app2 et app4, scripts de CI dont nginx, build et contrôle du `sw.js`, cliquet de couverture) | ☑ |
| 2 | 📦 🌐 PR vps-manager `feat/runtime-config-l2` → `main`, merge (sans risque avant la PR KPI : l'étape n'agit que si le `Makefile` déployé a la cible) | — | ☑ |
| 3 | 🖥 `cd /data/vps-manager && git pull` puis `grep -n runtime_config_write deploy-wrapper.sh` | La ligne de l'étape « Config d'exécution » | ☑ |
| 4 | ⌨️ Lancer la sonde (n° 1 de § 4) **puis** 🌐 merger la PR KPI | « Deploy preprod » se lance seul, vert ; son journal montre « runtime-config.json écrits depuis docker/.env » et « conf nginx_static rechargée » | ☑ |

## 4. 🖥 Préprod

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ `make downtime_probe duration=600 urls="https://app.preprod.kayak-polo.info/ https://preprod.kayak-polo.info/admin2/ https://preprod.kayak-polo.info/"` (avant le merge, § 3 n° 4) | Aucune coupure (≈ 350 mesures par adresse, 0 échec, 20/12) | ☑ |
| 1 bis | **Correctif** : PR `fix/nginx-static-conf-dir-mount` mergée et déployée en préprod (le conteneur `nginx_static` est recréé une fois : sonde du n° 1 relancée pendant ce déploiement) | Après le déploiement de #526, nginx servait encore l'ancienne conf : `runtime-config.json` répondait la page HTML d'app2 (`text/html`). Cause : la conf était montée comme un fichier, que `git reset` remplace sans que le conteneur le voie ; le correctif monte le dossier |☑ |
| 2 | `cat /data/kpi_preprod/sources/app2/runtime-config.json /data/kpi_preprod/sources/app4/runtime-config.json` | Les valeurs du bloc Préprod, `"appEnv": "preprod"` |☑ |
| 3 | `curl -sI https://app.preprod.kayak-polo.info/runtime-config.json \| grep -iE '^(HTTP\|content-type\|cache-control)'` puis la même chose avec `https://preprod.kayak-polo.info/admin2/runtime-config.json` | `200`, `application/json`, `cache-control: no-store`, deux fois (RTC-07) |☑ |
| 4 | Navigateur, `https://app.preprod.kayak-polo.info/`, outils de développement › Réseau | `runtime-config.json` en 200 ; les appels d'API partent vers `preprod.kayak-polo.info/api2` (RTC-01) ; Application › Stockage local : clé `kpi-runtime-config` | ☑ |
| 5 | Même chose sur `https://preprod.kayak-polo.info/admin2/`, puis se connecter | `/admin2/runtime-config.json` en 200 ; connexion et pages normales ; la session tient (rafraîchissement du jeton, RTC-04) | ☑ |
| 6 | Matomo, site **3**, « Visites en temps réel » | Les pages vues d'app2 et d'admin2 de préprod arrivent (RTC-04) | ☑ |
| 7 | **Changer une valeur sans rebuild** : `cd /data/kpi_preprod && sed -i 's#^APP2_MATOMO_SITE_ID=3#APP2_MATOMO_SITE_ID=x#' docker/.env && make runtime_config_write` | Échec : `APP2_MATOMO_SITE_ID='x' refusée`, `runtime-config.json` d'app2 inchangé (RTC-06) | ☑ |
| 8 | Rétablir : `sed -i 's#^APP2_MATOMO_SITE_ID=x#APP2_MATOMO_SITE_ID=3#' docker/.env && make runtime_config_write` | Deux lignes `✅ … écrit` | ☑ |
| 9 | Smoke tests : `nano /data/vps-manager/.env`, ajouter à la fin de `SMOKE_URLS_PREPROD` (dans les guillemets) : ` https://app.preprod.kayak-polo.info/runtime-config.json https://preprod.kayak-polo.info/admin2/runtime-config.json` | Vérifiés au prochain déploiement de préprod | ☑ |

## 5. 🖥 Production

| # | Commande / action | Résultat attendu | ☑ |
|---|---|---|---|
| 1 | ⌨️ Sonde (non lancée : la prod a été déployée sans elle) : `make downtime_probe duration=900 urls="https://app.kayak-polo.info/ https://www.kayak-polo.info/admin2/ https://www.kayak-polo.info/"` | — | ☑ |
| 2 | ⌨️ `make release_tag version=X.Y.Z` puis 🌐 « Deploy production » avec ce tag, approuver (runbook § 1.2) | Workflow vert ; sonde : aucune coupure | ☑ |
| 3 | § 4 n° 2 à 5 avec `/data/kpi`, `https://app.kayak-polo.info` et `https://www.kayak-polo.info/admin2/` | Valeurs du bloc Prod, `"appEnv": "production"` ; 200, JSON, `no-store` ; API vers `kayak-polo.info/api2` (app2) et `www.kayak-polo.info/api2` (admin2) | ☑ |
| 4 | Matomo, sites **6** (app2) et **7** (admin2), « Visites en temps réel » | Les pages vues arrivent dans le bon site | ☑ |
| 5 | Smoke tests : ajouter à `SMOKE_URLS_PRODUCTION` : ` https://app.kayak-polo.info/runtime-config.json https://www.kayak-polo.info/admin2/runtime-config.json` | Vérifiés au prochain déploiement de prod | ☑ |

## 6. Suite

- ➡️ Lot L3 : builds sur GitHub, un seul build pour la préprod et la prod (RTC-08 vérifié à la première promotion).
- ➡️ Clôture (spec § 9, étape 5) : supprimer `sources/app2/.env.production|.env.preprod` et `sources/app4/.env` des
  serveurs, ainsi que les copies `docker/.env.avant-l2`.

Ces deux points sont suivis dans la checklist du lot L3.
