# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 📚 Documentation

**Complete documentation** is organized in the [`DOC/`](DOC/) directory:

### User Documentation
- **[DOC/user/](DOC/user/)** - User guides and functionality descriptions
  - [Event Cache Manager](DOC/user/EVENT_CACHE_MANAGER.md) - Background worker for video overlays
  - [Image Upload Management](DOC/user/IMAGE_UPLOAD_MANAGEMENT.md) - Logo and photo management
  - [Team Composition Copy](DOC/user/TEAM_COMPOSITION_COPY.md) - Copy player lists between teams
  - [Match Day Bulk Operations](DOC/user/MATCH_DAY_BULK_OPERATIONS.md) - Bulk actions on matches
  - [Match Consistency Stats](DOC/user/MATCH_CONSISTENCY_STATS.md) - Match scheduling consistency
  - [Multi-Competition Type](DOC/user/MULTI_COMPETITION_TYPE.md) - Multi-competition aggregation
  - [Consolidation Phases](DOC/user/CONSOLIDATION_PHASES_CLASSEMENT.md) - Lock ranking phases
  - [Match Medals](DOC/user/MATCH_MEDALS.md) - Medals and timeline statistics derived from the score sheets

### Developer Documentation
- **[DOC/developer/](DOC/developer/)** - Technical documentation for developers, classified by the *state* of the subject
  - **[reference/](DOC/developer/reference/)** - What exists today: architecture, API2 endpoints, app4 structure, roles, business rules (`features/` for a single feature)
  - **[guides/](DOC/developer/guides/)** - How to work: dev environment, git workflow, QA checklist, best practices
  - **[infrastructure/](DOC/developer/infrastructure/)** - How it runs: deployment runbook, media storage, Nginx, CORS, cron
  - **[in-progress/](DOC/developer/in-progress/)** - Unfinished plans, migrations and fixes
  - **[archive/](DOC/developer/archive/)** - Finished subjects, by theme (php8, pdf-exports, legacy-frontend, ci-cd, infrastructure, features, audits)
- **[DOC/specs/](DOC/specs/)** - One spec per app4 admin page; [DOC/specs/public/](DOC/specs/public/README.md) for the public website (app3)

When a subject in `in-progress/` is finished, `git mv` it to `archive/<theme>/` and update every
reference (`grep -rn FILE_NAME` across the repo: code comments, workflows, Makefile) and
[DOC/developer/archive/README.md](DOC/developer/archive/README.md). Keep `DOC/user/` and
`DOC/developer/` as top-level folders: `sources/admin/DocViewer.php` only reads those two.

**Key documents:**
- **[Target Architecture](DOC/developer/in-progress/TARGET_ARCHITECTURE.md)** - ⭐ **Target of all ongoing projects** (app2, app3, app4, scoring, overlays, PDF, auth, infra): architecture and functional diagrams, legacy greyed out
- **Living views (claude.ai, owner-only)** - derived from the repo, never a source of their own:
  - [Architecture cible KPI](https://claude.ai/artifact/WMmVktC2SY3YKHEwYtW3gf) (artifact): **republish it whenever
    `TARGET_ARCHITECTURE.md` changes** (same URL, `url` parameter of the Artifact tool).
  - [KPI — Suivi des chantiers](https://claude.ai/artifact/1f7pfsvSq8Zr49ArVgkjja) (Claude Docs): state of every ongoing
    project and the owner's actions to tick. Update it when a PR merges, a deployment runs, a rollout checklist
    step completes or a branch is created/deleted (user phrase: « mets à jour le suivi des chantiers »).
  - Server hosting (Traefik, security, backups) is documented in the private `vps-manager` repo, `docs/SERVER.md`.
- **[FrankenPHP Migration Analysis](DOC/developer/reference/FRANKENPHP_MIGRATION_ANALYSIS.md)** - ⭐ **Current web architecture**: `/api2` runs on FrankenPHP (worker + Mercure hub), Apache serves the legacy and WordPress
- **[Deployment Runbook](DOC/developer/infrastructure/DEPLOYMENT_RUNBOOK.md)** - ⭐ How to deploy (preprod auto / prod manual / experimental feature branch), diagnose a failure, and roll back code or database
- **[Dev environment](DOC/developer/guides/ENVIRONNEMENT_DEV.md)** - `make dev` starts everything; where to read each service's logs
- **[Makefile Multi-Environment Support](DOC/developer/guides/MAKEFILE_MULTI_ENVIRONMENT.md)** - Running multiple instances (dev, preprod, prod) on the same server
- **[PHP 8.4 Migration Complete](DOC/developer/archive/php8/PHP8_MIGRATION_COMPLETE.md)** - ✅ Final migration report

See [DOC/README.md](DOC/README.md) for the complete index.

## Owner decisions

- **Ask for confirmation before applying a decision that raises a doubt or contradicts an earlier one**: when an
  answer or a decision of the owner conflicts with what a validated spec, the charter, an ADR or earlier work already
  settled (or when it is unclear which one wins), say which earlier decision it contradicts and ask which to keep,
  instead of silently applying either (requested by the owner on 2026-12-16).

## Git conventions

- **Branch names are explicit**: name every new branch after its subject (`claude/test-coverage-baseline`,
  `fix/mercure-publish-403`), never an auto-generated or random name (`claude/intelligent-shannon-0z5cxe`). Rename
  with `git branch -m` before the first push if the harness hands out a random one. **This rule wins over a branch
  name assigned by the session**: rename at the start of the work, before the first commit or push, without waiting
  to be asked (already requested twice by the owner).

## Engineering principles (apply to every change)

- **Spec first**: every page or feature gets a spec with testable acceptance criteria before any code
  (public website specs: [DOC/specs/public/](DOC/specs/public/README.md)).
- **TDD**: write the failing test from the acceptance criteria, then the code, then refactor.
- **Clean code**: DRY, KISS, SOLID, YAGNI, explicit naming, small functions, no magic values, no dead code.
- **Access rights (app4)**: every new feature, and every change of a right, goes through the single table
  `sources/app4/utils/permissions.ts` (`authStore.can('<page>.<action>')`, `<RightsBadge>` on the element, labels
  `rights.perm.*` FR/EN, expected list of `tests/unit/permissions.spec.ts`), **and is checked against the api2 guard of
  the same action** ([FEATURE_ACCESS_RIGHTS_DISPLAY.md](DOC/specs/FEATURE_ACCESS_RIGHTS_DISPLAY.md)). Never compare
  the profile level in a page or a component.
- **Schema changes = Doctrine migration** in `sources/api2/migrations/` (`Version<YYYYMMDDHHMMSS>.php`, idempotent
  `IF NOT EXISTS` SQL), played automatically at every deployment and by CI / `make api2_test_fixtures`. `SQL/migrations/*.sql`
  is frozen history (see its README): never add a file there.
  **Every time you create a migration, tell the owner the command to run it locally** so they can test the feature in
  dev (`make api2_migrations_migrate`, plus `make api2_restart` if api2 code changed), in your final message.
- **Every time you add or bump a dependency, tell the owner the command to install it locally** (final message), so
  they can test in dev: app2 `make app2_npm_install`; app3 / app4 / kpi-layer `make app3_bash` / `make app4_bash`
  then `npm install` (or `docker exec -it ${APPLICATION_NAME}_node_app4 npm install`); api2 `make api2_composer_install`
  then `make api2_restart`; legacy PHP `make backend_composer_install`. Add `make app4_dev_restart` (or app3) if the
  dev server stays in error.
- **Definition of Done** and per-brick rules (Nuxt, api2, legacy): [DOC/developer/guides/CLEAN_CODE.md](DOC/developer/guides/CLEAN_CODE.md).

## Project Overview

KPI is a sports management system with multiple Vue.js/Nuxt applications, PHP backend, and Docker infrastructure. The project manages competitions, teams, matches, and player statistics.

## Development Commands

Use `make help` to see all available commands.

### Quick Start
- `make init` - Complete project initialization (creates .env files and Docker networks)
- `make docker_dev_up` - Start development environment
- `make backend_composer_install` - Install PHP/Composer dependencies (mPDF, etc.)
- `make app2_npm_install` - Install NPM dependencies for app2
- `make app2_dev` - Run Nuxt development server for app2 (port 3002)

### Initialization
- `make init` - Complete initialization (env files + networks)
- `make init_env` - Initialize docker/.env from docker/.env.dist
- `make init_env_app2` - Initialize .env.development and .env.production for app2
- `make init_env_api2` - Initialize .env for API2 from .env.dist
- `make init_networks` - Create required Docker networks

### Docker - Development
- `make docker_dev_up` - Start development containers
- `make docker_dev_down` - Stop development containers
- `make docker_dev_restart` - Restart development containers
- `make docker_dev_rebuild` - Rebuild images and restart containers (after Dockerfile changes)
- `make docker_dev_logs` - Show development logs (follow mode)
- `make docker_dev_status` - Show development containers status

### Docker - Pre-production
- `make docker_preprod_up` - Start pre-production containers
- `make docker_preprod_down` - Stop pre-production containers
- `make docker_preprod_restart` - Restart pre-production containers
- `make docker_preprod_rebuild` - Build images while the stack runs, then `up -d` recreates only the changed
  containers (no `down`); `docker_preprod_rebuild_full` = old down + `--no-cache` + up (manual, minutes of downtime)
- `make docker_preprod_logs` - Show pre-production logs
- **Preprod sends no real mail**: everything is captured by Mailpit (`https://<domain>/mailpit/`,
  `MAILPIT_UI_AUTH` in `docker/.env`); `make compose_mail_test` checks it
  ([PREPROD_MAIL_CAPTURE.md](DOC/specs/PREPROD_MAIL_CAPTURE.md))
- `make docker_preprod_status` - Show pre-production status

### Docker - Production
- `make docker_prod_up` - Start production containers
- `make docker_prod_down` - Stop production containers
- `make docker_prod_restart` - Restart production containers
- `make docker_prod_rebuild` - Same as preprod (no `down`); `docker_prod_rebuild_full` for a manual full rebuild

**Deployments without downtime** ([DEPLOYMENT_ZERO_DOWNTIME.md](DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md), lot L1):
in preprod/prod each Nuxt build (app2, app3, app4) lands in `sources/<app>/.releases/<id>/` and `sources/<app>/.output`
is a symlink switched atomically (`scripts/deploy/release.sh`). `make app{2,3,4}_generate_<env>` build next to the
served version then switch; `make release_list app=…` / `release_activate app=… id=…` roll back instantly;
`make downtime_probe` measures the outage. The deploy wrapper no longer restarts the whole stack. In dev, `.output`
stays a plain directory.
**Runtime config of app2/app4** (lot L2): in preprod/prod they read `<baseURL>runtime-config.json` at startup
(`plugins/00.runtime-config.client.ts`, whitelist in `utils/runtimeConfig.ts`), written from `docker/.env`
(`KPI_ENV`, `APP2_*`, `APP4_*`, `MATOMO_URL`) by `make runtime_config_write` at every deployment. Change a URL or a
Matomo site: edit `docker/.env`, run the target, no rebuild. In dev the file is absent (404) → `.env.development`.
- `make docker_prod_logs` - Show production logs
- `make docker_prod_status` - Show production status

### App2 - Nuxt (public results/charts)
- `make app2_dev` - Run Nuxt development server (port 3002)
- `make app2_dev_restart` / `app3_dev_restart` / `app4_dev_restart` - Restart a Nuxt dev server (e.g. stuck in 500 after many hot reloads); `app3_restart` is the preprod/prod SSR server
- `make app2_build` - Build Nuxt for production
- `make app2_generate_dev` - Generate static Nuxt site for development (uses .env.development, requires Node container)
- `make app2_generate_preprod` - Generate static Nuxt site for pre-production (uses .env.preprod, temporary container)
- `make app2_generate_production` - Generate static Nuxt site for production (uses .env.production, temporary container)
- `make app2_generate_prod` - Alias for app2_generate_production
- `make app2_lint` - Run ESLint on app2

**Note**: `app2_generate_preprod` and `app2_generate_production` use a temporary Node.js container, so they work even without a permanent Node container (ideal for preprod/production servers).

### App2 - NPM
- `make app2_npm_install` - Install all npm dependencies
- `make app2_npm_clean` - Remove node_modules and package-lock.json
- `make app2_npm_update` - Update all npm dependencies
- `make app2_npm_add package=<name>` - Add npm package
- `make app2_npm_add_dev package=<name>` - Add npm dev package
- `make app2_npm_ls` - List installed npm modules

### Backend - NPM (JavaScript Libraries)
Manage JavaScript libraries (Flatpickr, Day.js, etc.) in the PHP backend via temporary Node.js container:
- `make backend_npm_init` - Initialize package.json in sources/ (if absent)
- `make backend_npm_add package=<name>` - Add a JavaScript package (e.g., `make backend_npm_add package=flatpickr`)
- `make backend_npm_install` - Install all backend dependencies from sources/package.json
- `make backend_npm_update` - Update all backend JavaScript dependencies
- `make backend_npm_ls` - List installed backend packages
- `make backend_npm_clean` - Remove sources/node_modules (WARNING: removes all JS libraries)

**Example usage**:
```bash
# Install Flatpickr for datepicker migration
make backend_npm_add package=flatpickr

# Files will be in sources/node_modules/flatpickr/
# Copy to sources/lib/ or reference directly in templates
```

**Note**: These commands use a temporary Node.js container (`node:20-alpine`), so no permanent Node.js installation is needed on the host.

### Backend - Composer (PHP)
- `make backend_composer_install` - Install Composer dependencies (sources/vendor/)
- `make backend_composer_update` - Update Composer dependencies
- `make backend_composer_require package=<vendor/package>` - Add Composer package
- `make backend_composer_require_dev package=<vendor/package>` - Add Composer dev package
- `make backend_composer_dump` - Regenerate Composer autoloader

### API2 - Symfony (Symfony 7.4 LTS + API Platform 4.4, FrankenPHP)
- `make api2_composer_install` - Install Composer dependencies for API2
- `make api2_composer_update` - Update Composer dependencies for API2
- `make api2_composer_require package=<vendor/package>` - Add package to API2
- `make api2_cache_clear` - Clear Symfony cache for API2
- `make api2_cache_warmup` - Warmup Symfony cache for API2
- `make api2_migrations_diff` - Generate Doctrine migration (detect changes)
- `make api2_migrations_migrate` - Execute Doctrine migrations
- `make api2_assets_install` - Install API2 public assets
- `make api2_jwt_generate_keys` - Generate the Lexik JWT key pair
- `make api2_restart` - **Restart the FrankenPHP container** (required in prod after deploying code)
- `make api2_logs` / `make api2_logs_errors` - **API2 logs** (accept `lines=200`)
- `make api2_phpstan` - **PHPStan** static analysis of API2, same as the CI job `phpstan-api2`
- `make mercure_generate_secret` - Print a fresh `MERCURE_JWT_SECRET` line (does not write `.env`)
- `make pdf_tokens_sync` - Copy the app4/app3 charter (colour tokens, fonts, logos) used by the PDFs into `sources/api2/assets/pdf/`, then commit
- `make gotenberg_logs` - Logs of the Gotenberg (PDF rendering) container
- `make api2_coverage` / `make app3_coverage` / `make app4_coverage` - Tests + rapport de couverture (mesure seule, sans seuil ;
  [TEST_COVERAGE_STRATEGY.md](DOC/developer/in-progress/TEST_COVERAGE_STRATEGY.md)) ; `make ci_scripts_test` teste `scripts/ci/`
- `make api2_match_medals_compute season=AAAA` - Compute the match medals of ONE season with the current thresholds
  (`sources/api2/config/packages/match_medals.yaml`); `make api2_match_medals_sync` is what the cron runs every 10 min.
  Spec: [FEATURE_MATCH_MEDALS.md](DOC/specs/public/FEATURE_MATCH_MEDALS.md)

**PDF documents** ([PDF_GOTENBERG.md](DOC/specs/PDF_GOTENBERG.md)): rendered by api2 with Gotenberg (`/api2/pdf/*` public,
`/api2/admin/pdf/*` profile + mandate). The legacy `admin/Feuille*.php` PDFs only answer to a legacy session or to a
signed link issued by api2. `GOTENBERG_PASSWORD` and `PDF_LINK_SECRET` are **required** in `docker/.env`.

**Location**: `sources/api2/` - Modern REST API with Symfony 7.4 LTS and API Platform 4.4
**Server**: FrankenPHP (Caddy) worker mode, container `${APPLICATION_NAME}_api2` - **not Apache**
**Documentation**: See [sources/api2/README.md](sources/api2/README.md)
**Base URL**: `https://kpi.localhost/api2/`
**API Documentation**: `https://kpi.localhost/api2/doc` (API Platform interface)
**Mercure hub**: `https://kpi.localhost/api2/.well-known/mercure` (SSE)

> **Logs**: `docker/apachelogs_8/` contains **nothing** about api2 - it's the Apache/legacy log.
> Use `make api2_logs`. See the API2 architecture section below.

### Shell Access
- `make backend_bash` - Open bash in PHP 8.4 container
- `make app2_bash` - Open shell in Node container (app2)
- `make app4_bash` - Open shell in Node container (app4)
- `make db_bash` - Open shell in MySQL container

### Docker Networks
- `make docker_networks_create` - Create required Docker networks (network_${APPLICATION_NAME}, pma_network, traefiknetwork)
- `make docker_networks_list` - List project Docker networks
- `make docker_networks_clean` - Remove project Docker networks (if not in use)

**Important**: Network names depend on `APPLICATION_NAME` in `docker/.env`:
- KPI network: `network_${APPLICATION_NAME}` (e.g., `network_kpi`, `network_kpi_preprod`)
- phpMyAdmin network: `pma_network` (shared)
- Traefik network: `traefiknetwork` (shared)

For multiple environments on the same server, use different `APPLICATION_NAME` values in each `.env` file.

### WordPress
- `make wordpress_backup` - Create WordPress backup (stored in docker/)
- WordPress content is stored in `docker/wordpress/` (excluded from Git)
- WordPress path is configured via `HOST_WORDPRESS_PATH` in docker/.env

### Media (uploaded images) - NOT in Git
- Uploaded images (`sources/img/{logo,KIP,Nations,presentations,schemas,referees}/`) live **outside the repo**
  in `HOST_MEDIA_PATH` (docker/.env) and are **bind-mounted back** at their historical paths in `kpi`, `api2`
  and `event-cache-worker` (URLs `/img/...` unchanged). These dirs are git-ignored; do not commit images there.
- api2 must reach the legacy tree through the `legacy_document_root` parameter (`/var/www/html`), never via
  `$_SERVER['DOCUMENT_ROOT']` (= `/app/public` under FrankenPHP) or `__DIR__`.
- `make media_init` / `media_status` / `media_backup` / `media_backup_list` / `media_restore snapshot=… [path=…]`
- Full procedure (server migration order, restic backups, cron): [MEDIA_STORAGE.md](DOC/developer/infrastructure/MEDIA_STORAGE.md)

### Environment Files
- `docker/.env` - Main Docker environment configuration (not versioned, use docker/.env.dist as template)
  - **Important**: `APPLICATION_NAME` determines container names (e.g., `kpi`, `kpi_preprod`, `kpi_prod`)
  - Makefile automatically detects container names from this variable
  - Supports multiple instances on the same server (see [MAKEFILE_MULTI_ENVIRONMENT.md](DOC/developer/guides/MAKEFILE_MULTI_ENVIRONMENT.md))
- `sources/app2/.env.development` - Nuxt dev environment (API_BASE_URL, BACKEND_BASE_URL)
- `sources/app2/.env.production` - Nuxt production environment
- `sources/api2/.env` - Symfony/API Platform configuration (not versioned, use sources/api2/.env.dist as template)

### Database
- Access via phpMyAdmin at configured domain
- Two databases: main KPI database and WordPress database

## Architecture

### Core Structure
- `sources/` - Main application code
  - `app2/` - Nuxt 4 application (public results/charts PWA, no authentication)
  - `app3/` - Public website (Nuxt 4 SSR, beta) - see [DOC/specs/public/](DOC/specs/public/README.md)
  - `kpi-layer/` - Shared Nuxt layer (charter, fonts, api2 client), used by app3
  - `app_dev/`, `app_live_dev/`, `app_wsm_dev/` - Legacy Vue CLI sources, **removed on 2026-11-28** (kept at git tag
    `archive/vue-cli-sources`); their builds `app/`, `app_live/`, `app_wsm/` (git-ignored) stay on the servers
  - `commun/` - Shared PHP utilities and database classes
  - `api/` - Legacy PHP REST API endpoints
  - `api2/` - Modern REST API (Symfony 7.4 LTS + API Platform 4.4, served by FrankenPHP)
  - `wordpress/` - WordPress integration
- `docker/` - Docker configuration and compose files
- `SQL/` - Database scripts

### App2 (Nuxt Application - public results/charts)
- **Framework**: Nuxt 4 with Vue 3, TypeScript, Tailwind CSS
- **Modules**: Pinia for state management, i18n for internationalization, Nuxt UI components
- **Domain**:
  - Dev: `kpi_node.localhost` (Node dev server via Traefik)
  - Dev static: `app.kpi.localhost` (Nginx serving .output/public/)
  - Prod: `app.kayak-polo.info` (Nginx serving .output/public/)
- **Development**: Runs on port 3000 inside container, accessible via port 3002 on host
- **API Integration**: Configured via .env.development (dev: `https://kpi.localhost/api`) and .env.production (prod: `https://kayak-polo.info/api`)
- **Deployment**:
  - Generated files (`.output/public/`) are NOT committed to Git
  - Dev: `make app2_generate_dev` (requires Node container)
  - Preprod: `make app2_generate_preprod` (uses temporary Docker container)
  - Prod: `make app2_generate_production` (uses temporary Docker container, works without permanent Node.js setup)
  - After build: `make docker_dev_restart`, `make docker_preprod_restart`, or `make docker_prod_restart` to restart Nginx

### App3 (public website) + kpi-layer
- **What**: Nuxt 4 **SSR** public website replacing WordPress and the `kp*.php` pages, built phase by phase
  ([PUBLIC_SITE_REDESIGN_STRATEGY.md](DOC/developer/in-progress/PUBLIC_SITE_REDESIGN_STRATEGY.md)).
  **Spec first**: [DOC/specs/public/](DOC/specs/public/README.md). App README: [sources/app3/README.md](sources/app3/README.md).
- **Served on `www` from the switch-over (phase 5, Monday 2026-12-07)**: prod `www.kayak-polo.info`, preprod
  `preprod.kayak-polo.info`, dev `kpi.localhost` (same routing as preprod: legacy admin on `/admin/`;
  `beta.kpi.localhost` redirects). Apache only receives an **explicit list of paths**
  (PDF, `frame_*.php`, `/img`, `/api`, legacy admin); WordPress is retired (lot W2 of
  [WORDPRESS_RETIREMENT.md](DOC/specs/public/WORDPRESS_RETIREMENT.md)): its old paths reach app3, which redirects its
  files to the media library or answers 410; old `kp*.php` URLs are 301-redirected
  by app3's `server/middleware/legacy-paths.ts`, legacy tools answer 410, `beta.*` is gone. Routing table and
  rollback: [SITE_REDIRECTS.md](DOC/specs/public/SITE_REDIRECTS.md) § 3. Menu entries fall back to the legacy
  pages until their app3 page is delivered (`ready` flag in `app/utils/navigation.ts`).
- **kpi-layer** (`sources/kpi-layer/`): shared Nuxt layer (FFCK charter tokens, fonts, `useApi2`). Consumed by
  app3 only until phase 6 — do not wire app2/app4 to it before then.
- **Commands**: `make app3_logs`, `make app3_test`, `make app3_lint`, `make app3_generate_preprod|production`
  (SSR build in a temporary container + restart of `${APPLICATION_NAME}_app3`), `make app3_restart`.
- **Tests**: Vitest projects `unit`, `nuxt`, `e2e` (`npm test` in `sources/app3`), named after the spec criteria.
- **Status**: phases 1–4 delivered in production on `beta.*` (results, calendar/ICS, history, teams, clubs, search,
  news, editorial pages and menu, home blocks, registration forms). Content is edited in app4 **Admin › Éditorial**
  (api2 `src/Cms/`, `src/Forms/`; user guide [PUBLIC_SITE_EDITORIAL.md](DOC/user/PUBLIC_SITE_EDITORIAL.md)). Phase 5
  (switch `www` to app3) is coded; it goes live with the prod release of Monday 2026-12-07. Rollout checklist: [PUBLIC_SITE_ROLLOUT_CHECKLIST.md](DOC/developer/in-progress/PUBLIC_SITE_ROLLOUT_CHECKLIST.md).
- The former `app3` match-sheet prototype was removed; its code is kept at git tag **`archive/app3-matchsheet`**.

### API2 (Modern REST API - Symfony 7.4 LTS + API Platform 4.4)
- **Framework**: Symfony 7.4 LTS with API Platform 4.4
- **Server**: **FrankenPHP (Caddy) in worker mode** - dedicated `${APPLICATION_NAME}_api2` container, **not Apache**
- **Purpose**: Modern REST API replacing legacy PHP API with same functionality
- **Location**: `sources/api2/`
- **Base URL**: `https://kpi.localhost/api2/`
- **API Documentation**: `https://kpi.localhost/api2/doc` (OpenAPI/Swagger UI)
- **Features**:
  - REST API with automatic OpenAPI documentation
  - Doctrine ORM for database abstraction
  - CORS via **NelmioCorsBundle** (not the legacy PHP auto-prepend - see below)
  - Built-in **Mercure hub** for SSE (no separate `dunglas/mercure` container)
  - Same database as legacy API (MariaDB 11.5)
  - All endpoints from legacy API (`/api/`) replicated
- **Endpoints**:
  - Public: events, games, charts, team stats, ratings
  - Scrutineering (`/staff/{eventId}/...`, JWT, profiles 1–2 and 10): equipment control used by app4
  - Report: game details with events and players
  - WSM: live score management, game events, timer, statistics
- **Documentation**: See [sources/api2/README.md](sources/api2/README.md)
- **Status**: ✅ Implemented - FrankenPHP validated in dev, preprod and production (marked resolved on 2026-11-04, v2.10.0)

**⚠️ Symfony version is pinned to 7.4 (LTS). Symfony 8 is not wanted.** The `composer.lock` had
silently drifted to 8.x while `composer.json` declared `7.4.*`; this was corrected. Preprod and prod
need a `composer install` to pick up the corrected lock. Never `composer update` api2 in a way that
pulls Symfony 8.

#### API2 runs on FrankenPHP, the rest runs on Apache

This is the single most important thing to know about the current architecture:

| | Server | Worker mode |
|---|---|---|
| `sources/api2/` (`/api2/*`) | **FrankenPHP / Caddy** (`kpi_api2`) | ✅ Yes - kernel stays in memory |
| Legacy PHP, `sources/api/`, WordPress | **Apache + mod_php** (`kpi_php`) | ❌ No (and must never be) |

Traefik routes `PathPrefix('/api2')` to the FrankenPHP container with **higher priority** than the
legacy router, and **strips the `/api2` prefix** before forwarding. Consequences that bite:

- **`.htaccess` does not apply to api2.** Caddy does not read it. It still governs the legacy tree.
- **`auto_prepend_file` does not apply to api2** - CORS there is NelmioCorsBundle's job.
- **`DEFAULT_URI` must include `/api2`** (because of the stripprefix), or API Platform generates
  IRIs pointing at the wrong path.
- **api2 logs are not in `docker/apachelogs_8/`.** Use `make api2_logs` / `make api2_logs_errors`.
  That directory is Apache/legacy only.
- **In prod, code changes need `make api2_restart`** - the worker holds the kernel in memory.

Full rationale, pitfalls and validation plan:
[DOC/developer/reference/FRANKENPHP_MIGRATION_ANALYSIS.md](DOC/developer/reference/FRANKENPHP_MIGRATION_ANALYSIS.md)

#### Mercure (SSE)

FrankenPHP embeds the Mercure hub, exposed at **`https://kpi.localhost/api2/.well-known/mercure`**.
`symfony/mercure-bundle` is installed, so api2 can publish via `HubInterface`.

- `MERCURE_URL` - internal publish URL (`http://localhost/...`), bypasses Traefik
- `MERCURE_PUBLIC_URL` - browser subscribe URL, includes the `/api2` prefix
- `MERCURE_JWT_SECRET` - **must match** `MERCURE_JWT_SECRET` in `docker/.env`, or publishes 403

A profile-1-only test bench lives in app4 under **Operations → Mercure**.

**⚠️ Do not re-run the `symfony/mercure-bundle` Flex recipe**: it adds a standalone `dunglas/mercure`
service to `sources/api2/compose.yaml` (unused by this project), which is exactly what the built-in
hub replaces. Those recipe edits were reverted deliberately.

### PHP Backend
- **PHP Version**: PHP 8.4 in all environments (dev, preprod, prod)
- **Migration Status**: ✅ PHP 8 migration completed - PHP 7.4 fully deprecated
- Legacy PHP codebase with custom database abstraction layer
- Database classes in `commun/MyBdd.php` and `commun/Bdd_PDO.php`
- Configuration through `commun/MyConfig.php` and `commun/MyParams.php`
- API endpoints for JSON data exchange
- Modern libraries: mPDF v8.2+, OpenSpout v4.32.0, Smarty v4

### Database
- MySQL database with custom schema for sports management
- Automated cron jobs for license updates and presence sheet locking
- Multi-database setup (main + WordPress)

## Docker Configuration

The project uses Docker Compose with multiple environments:
- **Development**: `docker/compose.dev.yaml` - includes hot reload and development tools
- **Pre-production**: `docker/compose.preprod.yaml` - staging environment for testing
- **Production**: `docker/compose.prod.yaml` - optimized for production deployment

Main services (dev):

| Service | Container | Role |
|---|---|---|
| `kpi` | `${APPLICATION_NAME}_php` | **Apache + PHP 8.4** - legacy PHP, `sources/api/`, WordPress |
| `api2` | `${APPLICATION_NAME}_api2` | **FrankenPHP (Caddy) worker + Mercure hub** - Symfony 7.4 / API Platform 4.4 |
| `event-cache-worker` | `${APPLICATION_NAME}_event_cache_worker` | CLI daemon regenerating live cache JSON |
| `gotenberg` | `${APPLICATION_NAME}_gotenberg` | HTML → PDF rendering for api2 (Chromium, no network), internal only - see [PDF_GOTENBERG.md](DOC/specs/PDF_GOTENBERG.md) |
| `db` / `dbwp` | | MariaDB 11.5 (main + WordPress) |
| `node_app2` … `node_app4` | | Nuxt dev servers (`node_app3` = public website, default router of `kpi.localhost`) |
| `app3` (preprod/prod) | `${APPLICATION_NAME}_app3` | Node SSR server of the public website, `www.${KPI_DOMAIN_NAME}` since phase 5 (preprod: `${KPI_DOMAIN_NAME}`) |
| `nginx_static` | `${APPLICATION_NAME}_nginx_static` | Static serving of the generated Nuxt output of app2 (`app.*`) and app4 (`/admin2`), no restart needed after a build |

**Two web servers coexist**: Apache serves everything legacy, FrankenPHP serves `/api2` only.
Traefik terminates TLS and routes between them. See the API2 section above for what that implies.

> **`event-cache-worker` and the FrankenPHP worker are unrelated** despite the shared name: the
> former is a CLI daemon (`bin/console app:event-cache-worker`) that never handles HTTP; the latter
> is an HTTP serving mode. They share only the database and `sources/live/cache/`.
>
> That shared cache is why the api2 container mounts **`../sources:/var/www/html`** in addition to
> `../sources/api2:/app`: `live_document_root` points there, and `AdminTvController` /
> `AdminGamesController` read and write it. Removing that mount breaks them.

## Important Notes

- **PHP 8.4**: All environments now run PHP 8.4 - migration from PHP 7.4 is complete
- **Libraries Modernization**: Successfully migrated to modern PHP 8+ compatible libraries (mPDF, OpenSpout, Smarty v4)
- **JavaScript Migration**: jQuery elimination and library modernization is ongoing (Flatpickr, Axios→fetch, etc.)
- **API2**: Modern REST API built with Symfony **7.4 LTS** + API Platform **4.4** in `sources/api2/`
  - Runs on **FrankenPHP (worker mode)**, in its own container - **not Apache**
  - Symfony pinned to **7.4 LTS**; Symfony 8 is not wanted
  - Embeds the **Mercure hub** (`/api2/.well-known/mercure`)
  - Replicates all functionalities from legacy API (`sources/api/`)
  - Logs via `make api2_logs`, **not** `docker/apachelogs_8/`
  - See [sources/api2/README.md](sources/api2/README.md) for details
- App2 is the public results/charts PWA; it has **no authentication** (login and scrutineering moved to app4,
  see [PAGE_SCRUTINEERING.md](DOC/specs/PAGE_SCRUTINEERING.md))
- **Profile 10 "Contrôle équipement"** is a specialised profile outside the linear hierarchy (`ROLE_SCRUTINEER`):
  scrutineering + team presence sheets of every team, nothing else; assigned by profiles 1–2 only
- App3 is the public website, default router of the main host in every environment (spec-first, TDD)
- **Live scoring refactoring** (in progress): canonical match state in `scoring_live_*` + outbox →
  Mercure, a single app4 Scoring console replacing FeuilleMarque V2/V3, and one parameterized
  overlay page replacing the ~20 legacy ones.
  Plan and situation report: [DOC/developer/in-progress/LIVE_MATCH_SCORING_REFACTORING_PROPOSALS.md](DOC/developer/in-progress/LIVE_MATCH_SCORING_REFACTORING_PROPOSALS.md) (§0).
  Specs: [DOC/specs/PAGE_SCORING.md](DOC/specs/PAGE_SCORING.md), [DOC/specs/PAGE_INCRUSTATION.md](DOC/specs/PAGE_INCRUSTATION.md).
  Rollout checklist (catch-up in dev → validation gate → preprod → prod pilot):
  [DOC/developer/in-progress/SCORING_ROLLOUT_CHECKLIST.md](DOC/developer/in-progress/SCORING_ROLLOUT_CHECKLIST.md).
  ⚠️ Lots 1–3 were tried in dev (Aug/Oct 2026) but never validated end to end; lot 4 never ran in OBS.
  **Reloading the dev database from a prod dump drops the `scoring_live_*` tables** — re-run the 4
  historic scoring scripts then `make api2_migrations_migrate` (checklist R0.2) or the console answers 500. Do not open a new lot before R1/R2.
- Legacy Vue CLI sources (`app_dev/`, `app_live_dev/`, `app_wsm_dev/`) were removed on 2026-11-28 (git tag
  `archive/vue-cli-sources`), and `connector/` and `live/` are closed over HTTP: see
  [LEGACY_ARCHIVED_ENDPOINTS.md](DOC/developer/reference/LEGACY_ARCHIVED_ENDPOINTS.md)
- Configuration files are mounted from Docker directory to avoid committing sensitive data
- The project uses Traefik for reverse proxy in production environments
- ESLint configuration is managed by Nuxt for app2 and app4

## File Patterns

- Vue/Nuxt components use PascalCase naming
- PHP files follow legacy naming conventions
- Database configuration is environment-specific and mounted via Docker volumes
## Agent skills

### Issue tracker

Tickets en Markdown local sous `.scratch/<feature>/issues/` ; les specs restent dans `DOC/`. See `docs/agents/issue-tracker.md`.

### Triage labels

Les cinq rôles par défaut (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`), portés par la ligne `Status:`. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context : `GLOSSARY.md` à la racine, ADR dans `DOC/developer/reference/adr/`. See `docs/agents/domain.md`.
