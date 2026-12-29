# API2 - Symfony 7.4 LTS + API Platform 4.4 (FrankenPHP)

This is a modern REST API built with Symfony 7.4 LTS and API Platform 4.4, providing the same functionalities as the legacy PHP API in `/sources/api`.

Since 2026-07-16 it runs on **FrankenPHP in worker mode**, in its own container (`${APPLICATION_NAME}_api2`) — **separate from the Apache container that serves the legacy code and WordPress**.

## Features

- **Symfony 7.4 LTS** - pinned; Symfony 8 is deliberately not used
- **API Platform 4.4** - REST API with OpenAPI documentation
- **FrankenPHP worker mode** - Symfony kernel stays in memory between requests (~1.8 ms vs 20–60 ms bootstrap)
- **Built-in Mercure hub** - SSE without a separate `dunglas/mercure` container
- **Doctrine ORM** - Database abstraction layer
- **CORS Support** - via NelmioCorsBundle
- **Same Database** - Uses the existing KPI database (MariaDB 11.5)

## Runtime architecture

Traefik terminates TLS and routes `PathPrefix('/api2')` here (priority over the legacy router),
**stripping the `/api2` prefix** before forwarding. Symfony therefore receives requests at the root.

What this changes compared to the old Apache setup:

| Topic | Under FrankenPHP |
|---|---|
| `.htaccess` | **Ignored** — Caddy does not read it (`public/.htaccess` is now dead weight) |
| CORS | NelmioCorsBundle only — the legacy PHP `auto_prepend_file` does **not** run here |
| `DEFAULT_URI` | **Must** include `/api2` (stripprefix), else API Platform emits wrong IRIs |
| Logs | `make api2_logs` / `make api2_logs_errors` — **nothing** lands in `docker/apachelogs_8/` |
| Code changes | Dev: hot-reloaded via Caddy's `watch`. **Prod: `make api2_restart` is required** |
| Mount | Needs `../sources:/var/www/html` too, for the shared live cache (`live_document_root`) |

Rationale, pitfalls and validation plan:
[FRANKENPHP_MIGRATION_ANALYSIS.md](../../DOC/developer/reference/FRANKENPHP_MIGRATION_ANALYSIS.md)

### Mercure

The hub is served by FrankenPHP itself at `https://kpi.localhost/api2/.well-known/mercure`.
`symfony/mercure-bundle` is installed, so publishing is done with `HubInterface`:

```php
$hub->publish(new Update('test/ping', json_encode(['message' => 'hello'])));
```

| Variable | Dev value | Purpose |
|---|---|---|
| `MERCURE_URL` | `http://localhost/.well-known/mercure` | Publish from Symfony, **inside** the container (bypasses Traefik + its self-signed cert) |
| `MERCURE_PUBLIC_URL` | `https://kpi.localhost/api2/.well-known/mercure` | Subscribe from the browser, **through** Traefik |
| `MERCURE_JWT_SECRET` | = `MERCURE_JWT_SECRET` in `docker/.env` | **Must match the hub's secret**, otherwise publishes get 403 |

A test bench (profile 1 only) is available in app4 under **Operations → Mercure**.

> ⚠️ `EventSource` cannot send an `Authorization` header. In dev, browser subscriptions rely on
> `MERCURE_EXTRA_DIRECTIVES=anonymous`. In preprod/prod (variable unset) a subscriber JWT will be needed —
> to be handled by the live scoring refactor.

> ⚠️ Do **not** re-run the `symfony/mercure-bundle` Flex recipe: it injects a standalone
> `dunglas/mercure` service into `compose.yaml`/`compose.override.yaml` (files unused by this
> project) — precisely what the built-in hub makes unnecessary. Those edits were reverted on purpose.

## Installation

### Initial Setup

1. Copy the `.env.dist` file to `.env`:
   ```bash
   cp sources/api2/.env.dist sources/api2/.env
   ```
   Or use the Makefile command:
   ```bash
   make init_env_api2
   ```

2. Install Composer dependencies:
   ```bash
   make api2_backend_composer_install
   ```

The API dependencies are managed by Composer and will be installed in the `vendor/` directory.

### Configuration

The API is configured through the `.env` file (copied from `.env.dist`):

```env
DATABASE_URL="mysql://root:root@kpi_db:3306/kayak_polo?serverVersion=11.5.2-MariaDB&charset=utf8mb4"
CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1|.*\.localhost)(:[0-9]+)?$'
```

**Note**: The `.env` file is not versioned in Git (ignored via `.gitignore`). Always use `.env.dist` as the template and create your local `.env` file from it.

## API Endpoints

### Authentication

All authenticated endpoints use the app4 **JWT** (`POST /auth/login`, header `Authorization: Bearer …`).
The former app2 token (`POST /login`, `X-Auth-Token` header, `kpi_app` cookie) was removed with the app2
scrutineering ([PAGE_SCRUTINEERING.md](../../DOC/specs/PAGE_SCRUTINEERING.md)).

### Public Endpoints (No Authentication)

#### Events
- `GET /events/{mode}` - Get events list
  - `mode`: `std`, `champ`, or `all`
- `GET /event/{id}` - Get single event

#### Games
- `GET /games/{eventId}` - Get games for an event

#### Charts & Rankings
- `GET /charts/{eventId}` - Get charts and rankings for an event

#### Team Statistics
- `GET /team-stats/{teamId}/{eventId}` - Get team statistics

#### App Ratings
- `GET /stars` - Get app ratings statistics
- `POST /rating` - Submit app rating
  ```json
  {
    "uid": "uuid-v4",
    "stars": 4
  }
  ```

### Scrutineering Endpoints (JWT, profiles 1–2 and 10)

Used by app4 (`/scrutineering`), see [PAGE_SCRUTINEERING.md](../../DOC/specs/PAGE_SCRUTINEERING.md) § 5. Scoped to the
event (`getAllowedEvents`) and to the allowed seasons and competitions; a team outside that scope answers 404.

- `GET /staff/{eventId}/teams` - Teams of the event (club, nation, competition) for the team navigation
- `GET /staff/{eventId}/team/{teamId}/players` - Team context and players with their scrutineering data
- `PUT /staff/{eventId}/team/{teamId}/player/{playerId}/{parameter}/{value}` - Equipment status
  - `parameter`: `kayak_status`, `vest_status`, `helmet_status` (0–4), `paddle_count` (0–6)
- `PUT /staff/{eventId}/team/{teamId}/player/{playerId}/comment` - Comment (`{"comment": "…"}`, 255 characters max)
- `DELETE /staff/{eventId}/team/{teamId}/reset` - Reset every check of the team
- `GET /staff/{eventId}/overview` - Status (complete / partial / none) of every team, by club and category

### WSM (Web Score Management) Endpoints

- `PUT /api/wsm/eventNetwork/{eventId}` - Update event network data
- `PUT /api/wsm/gameParam/{matchId}` - Update game parameters
  ```json
  {
    "param": "Statut|Periode|ScoreA|ScoreB|ScoreDetailA|ScoreDetailB|Heure_fin",
    "value": "..."
  }
  ```
- `PUT /api/wsm/gameEvent/{matchId}` - Add/remove game events
  ```json
  {
    "params": {
      "action": "add|remove",
      "uid": "event-id",
      "period": 1,
      "tpsJeu": "10:00",
      "code": "B|V|J|R|D",
      "player": "123456",
      "number": 5,
      "team": "A|B",
      "reason": "..."
    }
  }
  ```
- `PUT /api/wsm/playerStatus/{matchId}` - Update player status
  ```json
  {
    "params": {
      "team": "A|B",
      "player": "123456",
      "status": "C|E|..."
    }
  }
  ```
- `PUT /api/wsm/gameTimer/{matchId}` - Control game timer
  ```json
  {
    "params": {
      "action": "run|stop|RAZ",
      "startTime": 0,
      "runTime": 600,
      "maxTime": 1200
    }
  }
  ```
- `PUT /api/wsm/stats` - Add game statistics
  ```json
  {
    "user": "user-id",
    "game": 123,
    "team": "A|B",
    "player": "123456",
    "action": "pass|possession|kickoff|shot-in|shot-out|shot-stop",
    "period": 1,
    "timer": "10:00"
  }
  ```

### Admin Endpoints (JWT Protected, app4)

All admin endpoints are documented in detail in **[API2_ENDPOINTS.md](../../DOC/developer/reference/API2_ENDPOINTS.md)**.

**Controllers:**
- `AdminAuthController` - JWT login, me, refresh, reset password
- `AdminAuthMandateController` - Multi-mandate support (list mandates, switch)
- `AdminEventController` - Events CRUD
- `AdminCompetitionsController` - Competitions CRUD, status, lock, publish
- `AdminCompetitionCopyController` - Competition schema copy
- `AdminGamedaysController` - Gamedays CRUD, bulk ops, officials, events
- `AdminGamesController` - Games CRUD, bulk ops (26 routes), referee autocomplete
- `AdminTeamsController` - Competition teams, pool/draw, colors, logos
- `AdminGroupsController` - Groups CRUD, reorder
- `AdminRankingsController` - Rankings compute, publish, transfer, initial
- `AdminRcController` - Competition officials (RC)
- `AdminPresenceController` - Team & match player compositions
- `AdminStatsController` - Statistics data, filters, PDF/XLSX exports
- `AdminAthletesController` - Athlete search, profile, participations
- `AdminClubsController` - Clubs search, map, detail, teams, departmental committees
- `AdminUsersController` - Users CRUD, mandates, password reset
- `AdminTvController` - TV control (channels, presentations, scenarios, labels)
- `AdminSchemaController` - Competition schema visualization
- `AdminJournalController` - Action log consultation
- `AdminOperationsController` - System operations (seasons, images, merges, imports)
- `AdminFiltersController` - Shared filter data (seasons, competitions, events)

### Match medals (FEATURE_MATCH_MEDALS.md)

Medals, labels and timeline statistics derived from the validated score sheets (`src/MatchMedals/`): one rule per
element (`Rule/`, tag `app.match_medal_rule`), one class per statistic (`Stats/`, tag `app.match_medal_stat`),
thresholds in `config/packages/match_medals.yaml` (frozen per season in `kp_medal_season`).

- Public: `GET /medals/catalog?surface=public|app2|app3&season=`, `GET /team/{number}/medals?season=`,
  `GET /competition/{season}/{code}/labels`, `medals` and `context` (season, group, published events) in `GET /game-sheet/{id}`, timeline kinds in
  `GET /competition/{season}/{code}/stats?surface=` (default `app3`); for app2's team page, the medals of a team and of
  its players over a perimeter: `GET /event/{eventId}/team/{teamId}/medals`,
  `GET /group/{season}/{groupCode}/team/{teamId}/medals`, `GET /competition/{season}/{code}/team/{teamId}/medals`.
- Admin (ROLE_ADMIN, profiles 1–2): `/admin/medals/catalog`, `/admin/medals/seasons`, `/admin/medals/stats/{kind}`,
  `/admin/medals/games/{id}`. Profile 1 only (ROLE_SUPER_ADMIN): `PUT|DELETE /admin/medals/thresholds` (thresholds stored in
  `kp_medal_setting`, over the values of `match_medals.yaml`), `POST /admin/medals/seasons/{season}/compute` (202, runs `app:match-medals:compute` in a background process; state in `job` of `/seasons`),
  `DELETE /admin/medals/seasons/{season}`.
- Commands: `app:match-medals:compute --season=AAAA` (full season), `app:match-medals:sync` (cron, every 10 min).
- Pictograms: `public/medals/icons/*.svg`, generated by `DOC/specs/public/maquettes/src/build.py`.

### Card accumulations and suspensions (FEATURE_CARD_SUSPENSIONS.md)

Art. 50 thresholds in a season-versioned catalogue (`src/Discipline/SuspensionCatalog.php`), pure detector
(`SuspensionDetector`), suspensions stored in `kp_card_suspension` and notified once to the CNA bureau and the
competition's RCs (Designations); a black card also opens an appeal jury report draft.

- Admin (ROLE_ADMIN, profiles 1–2): `GET /admin/card-suspensions?season=` (catalogue + suspensions).
- Command: `app:card-suspensions:sync [--season=AAAA] [--silent]` (cron, every 10 min, active season).

## Database Tables Used

- `kp_evenement` - Events
- `kp_journee` - Competition days
- `kp_match` - Matches/Games
- `kp_match_detail` - Match events (goals, cards, etc.)
- `kp_match_joueur` - Match players
- `kp_competition` - Competitions
- `kp_competition_equipe` - Teams
- `kp_competition_equipe_joueur` - Team players
- `kp_competition_equipe_journee` - Team standings per day
- `kp_licence` - Player licenses
- `kp_arbitre` - Referees
- `kp_app_rating` - App ratings
- `kp_scrutineering` - Equipment scrutineering data
- `kp_chrono` - Game timer data
- `kp_stats` - Game statistics
- `kp_utilisateur` - Users
- `kp_mandat` - User mandates
- `kp_club` - Clubs
- `kp_journal` - Action log
- `kp_groupe` - Competition groups
- `kp_schema` - Competition schemas
- `kp_tv_channel` - TV channels
- `kp_tv_scenario` - TV scenarios

## Development

### Running the API

The API is served through Apache in the Docker container. The document root is `/sources/api2/public/`.

### Accessing the API

- Development: `https://kpi.localhost/api2/`
- API Platform UI: `https://kpi.localhost/api2/doc` (API Platform interface)
- **Swagger UI**: `https://kpi.localhost/api2/doc` (Complete OpenAPI documentation - requires NelmioApiDocBundle)

**Note**: For complete Swagger/OpenAPI documentation with all endpoints, see [SWAGGER_SETUP.md](SWAGGER_SETUP.md) for installation instructions.

### Cache Management

```bash
# Clear cache
php bin/console cache:clear

# Warmup cache
php bin/console cache:warmup
```

### Tests (PHPUnit)

Two suites, deliberately separated by their infrastructure needs
(see [`phpunit.dist.xml`](phpunit.dist.xml)):

| Suite | What it covers | Needs a database? |
|---|---|---|
| `unit` | Pure logic — date validation, competition/season locking rules | **No** (no kernel either) |
| `integration` | Kernel boot + real HTTP requests on the public endpoints | **Yes** — fixtures from `SQL/fixtures/` |

There is no PHP binary on the host: run everything through the container.

```bash
# Unit suite — fast, no infrastructure, always runnable
docker exec kpi_api2 sh -lc 'cd /app && composer test-unit'

# Both suites; without a test DB the integration one SKIPS with an explicit message
docker exec kpi_api2 sh -lc 'cd /app && composer test'
```

To actually run the integration suite locally, create the fixture database and
set `API2_TEST_DB=1` — the full recipe (including the `_test` suffix pitfall) is
in **[`SQL/fixtures/README.md`](../../SQL/fixtures/README.md)**.

> ⚠️ **The `_test` suffix is a safety feature.** In `APP_ENV=test`, Doctrine
> appends `_test` to the database name (`dbname_suffix` in
> `config/packages/doctrine.yaml`). A `DATABASE_URL` pointing at `kpi` therefore
> hits `kpi_test`, which makes it *impossible* to run the test suite against the
> dev/preprod/prod database by mistyping a variable. Name the fixture database
> `<name>_test` and cite `<name>` in the URL.

In CI, the `tests-api2` job runs both suites (Phase 4 of the CI/CD plan): the
`unit` suite bare, then `integration` against a throwaway MariaDB service loaded
with `SQL/fixtures/`.

#### Adding a test

- **Pure logic** → `tests/Unit/`, extend `PHPUnit\Framework\TestCase`. No kernel,
  no database; mock the DBAL `Connection` if the code under test takes one (see
  `tests/Unit/Trait/CompetitionLockTraitTest.php` for the pattern used on traits
  whose methods are `private` — do **not** widen visibility in production code
  just to test it).
- **Endpoint behaviour** → `tests/Integration/`, extend `ApiTestCase` (which
  handles the skip-without-DB logic and gives you `getJson()`). Add the rows your
  test needs to `SQL/fixtures/data.sql`, **with a comment** naming the case.
- Integration tests currently only `SELECT`. If one ever needs to write, wrap it
  in a rolled-back transaction — never leave persistent mutations, or tests
  become order-dependent.

> **Migrating the standalone scoring runner.** The scoring work
> (`claude/scoring-refactoring-strategy-*`) predates this test pack, so it ships
> `tests/Scoring/scoring_rules_test.php`: a zero-dependency runner
> (`php …/scoring_rules_test.php`, exit 0 = green) written that way precisely
> because api2 had no test framework. Its own header says « Migrate to PHPUnit
> as-is when a test pack lands » — this is that pack. When the scoring branch
> merges, move those 62 assertions to `tests/Unit/Scoring/ScoringRulesTest.php`:
> `ScoringRules` is pure static logic, so each `check($label, $expected,
> $actual)` becomes one `self::assertSame($expected, $actual, $label)`, grouped
> per rule family (periods, cards, penalties, shotclock). The `require` of the
> source file goes away (autoloading covers `App\Scoring\`), and the runner file
> is deleted so the rules have exactly one test home.

## Complete API Documentation

For complete endpoint reference with examples and migration guide, see:
- **[API2_ENDPOINTS.md](../../DOC/developer/reference/API2_ENDPOINTS.md)** - Complete endpoint reference with examples

## Migration from Legacy API

This API provides the same endpoints and functionality as `/sources/api/` but with:

- **Better structure** - Controllers organized by domain
- **Type safety** - PHP 8 type hints throughout
- **Modern practices** - Dependency injection, service container
- **Auto-documentation** - OpenAPI/Swagger via API Platform
- **Extensibility** - Easy to add new endpoints and features
- **Security** - Built-in CSRF protection, input validation
- **RESTful URLs** - Staff routes follow RESTful patterns (`/staff/{eventId}/team/{teamId}/...`)
- **No-cache headers** - Staff endpoints return fresh data for real-time scrutineering

## TODO

- [x] ✅ Add `/login` endpoint for authentication
- [x] ✅ Add authentication documentation
- [x] ✅ Implement token validation service for staff and report endpoints
- [x] ✅ Update Staff/Report endpoints to use `X-Auth-Token` header (compatible with app2)
- [x] ✅ JWT authentication for admin endpoints
- [x] ✅ Admin CRUD for all management pages (events, competitions, gamedays, games, teams, users, clubs, etc.)
- [x] ✅ Multi-mandate authentication system
- [x] ✅ Match player composition management (team mode + match mode)
- [x] ✅ TV control endpoints
- [x] ✅ Competition schema endpoint
- [x] ✅ Journal/action log endpoint
- [x] ✅ Logging for user actions (AdminLoggableTrait)
- [ ] Add cache layer (similar to json_cache_read/write in legacy API)
- [ ] Implement cache creation for WSM endpoints (CacheMatch equivalent)
- [ ] Add rate limiting
- [ ] Add unit and functional tests
- [ ] Optimize database queries with Doctrine Query Builder
- [ ] Add API versioning support

## Architecture Notes

### Why Direct SQL Queries?

The API currently uses direct SQL queries (via Doctrine DBAL) instead of Doctrine ORM entities for several reasons:

1. **Complex queries** - The legacy API uses complex JOINs and aggregations that are easier to write in SQL
2. **Performance** - Direct SQL is faster for read-heavy operations
3. **Backward compatibility** - Ensures exact same results as legacy API
4. **Database schema** - The existing database wasn't designed with ORM in mind

### Future Improvements

For future versions, consider:

1. Creating proper Doctrine entities for write operations
2. Using Query Builder for simpler queries
3. Implementing a repository pattern
4. Adding DTOs (Data Transfer Objects) for API responses
5. Implementing CQRS pattern (Command Query Responsibility Segregation)

## Support

For questions or issues, refer to the main KPI documentation in `/WORKFLOW_AI/` or contact the development team.
