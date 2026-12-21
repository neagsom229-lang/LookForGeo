# Supabase / PostgreSQL Database Audit

**Date:** 2026-12-19  
**Repository:** `D:\Project\from Github\Trace_Geo\LookForGeo`  
**Scope:** Read-only assessment of the existing Laravel database architecture and its compatibility with a possible Supabase PostgreSQL target. No database was modified, migrated, seeded, reset, or contacted in production/staging.

## 1. Method and safety boundaries

- Inspected migration, model, seeder, factory, command, controller, service, configuration, CI, Docker, and Render files from the working tree.
- Ran read-only SQLite metadata queries (`sqlite_master`, `PRAGMA table_info/foreign_key_list/index_list`, row counts) against the local `database/database.sqlite`.
- Did **not** open `.env` or `.env.prod.bak`, did not print connection strings/credentials, did not open `supabase/.temp/*` project metadata, and did not run `migrate`, `migrate:fresh`, `db:seed`, `supabase start`, `supabase db push`, or any write query.
- Did not run the CI PostgreSQL jobs locally; PostgreSQL conclusions below are based on repository code, Laravel 12 behavior, and the existing CI definitions in `.github/workflows/tests.yml`.

## 2. Current database baseline

| Area | Finding | Evidence |
|---|---|---|
| Local runtime engine | **SQLite** | Prior safe runtime inspection resolved the active connection to `sqlite` and `database/database.sqlite`; the file exists locally and all 13 migrations are recorded as run in batch 1. `.env.example` sets `DB_CONNECTION=sqlite`. |
| Local database file | Untracked / ignored | `database/.gitignore` contains `*.sqlite*`; `git ls-files database` does not list `database.sqlite`. Local dev data is not part of the repository. |
| Config fallback | `config/database.php` defaults to `pgsql` when `DB_CONNECTION` is absent | `'default' => env('DB_CONNECTION', 'pgsql')`; `sqlite`, `mysql`, `pgsql`, and `sqlsrv` connections are defined. `App\Support\LocalDatabaseGuard` refuses local-environment boots wired to pgsql/Render hosts. |
| PostgreSQL connection config | Standard Laravel `pgsql` driver | Driver `pgsql`, URL from `DATABASE_URL`, host/port/database/user/password env names, `search_path => public`, `sslmode => prefer`. |
| Production wiring | **PostgreSQL + database-backed framework tables** | `render.yaml`: `DB_CONNECTION=pgsql`, secret `DATABASE_URL`, `CACHE_STORE=database`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=240`. `Dockerfile` installs `pdo_pgsql`. |
| Local `.env.example` wiring | SQLite, file sessions/cache, database queue | `DB_CONNECTION=sqlite`, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=database`; no `DATABASE_URL`. The `sessions` and cache tables are still created by migrations. |
| App framework | Laravel 12, PHP >= 8.2, Laravel Sanctum 4.x | `composer.json`; PHP 8.5.12 used for local verification. |
| Timezone | Application timezone `UTC` | `config/app.php`. DB session timezone must also remain UTC for `whereDate`/date-based quota checks to behave consistently. |
| CI PostgreSQL evidence | Defined, not run for this working tree | `.github/workflows/tests.yml` jobs `pgsql-upgrade` (Postgres 16: migrate `origin/main`, then migrate PR commit, run `phpunit.pgsql.xml`) and `docker` (production image health check against Postgres 16). These jobs only run after changes are committed/pushed; this working tree is uncommitted and was not committed or pushed. |

### Local SQLite snapshot (read-only, current dev file)

- SQLite version: **3.45.2**
- Tables: **10 total** — 9 application/framework tables plus Laravel's `migrations` table.
- Row counts (local dev only, no row contents inspected): `users=1`, `geo_analyses=1`, `jobs=1`, `landmarks=0`, `migrations=13`, all other tables `0`.

## 3. Schema inventory

There are **13 Laravel migrations** in `database/migrations/`, creating **9 application/framework tables** plus the `migrations` repository.

| Table | Migration(s) | Purpose | Key columns / constraints / indexes |
|---|---|---|---|
| `users` | `2026_08_21_145233_create_users_table` | Laravel web auth and Sanctum token ownership | `id` PK; `name`; `email` unique; `email_verified_at` nullable; `password`; `remember_token`; timestamps. |
| `personal_access_tokens` | `2019_12_14_000001_create_personal_access_tokens_table` | Sanctum API tokens | `id`; `tokenable_type`/`tokenable_id` morph index; `name`; `token` varchar(64) unique; `abilities` nullable; `last_used_at`; `expires_at` indexed nullable; timestamps. |
| `landmarks` | `2026_08_20_071143_create_landmarks_table` | Local landmark/gazetteer reference data used by `GeminiResultEnhancer` | `id`; `name` indexed; `city` nullable; `country` indexed; `region` nullable; `latitude`/`longitude` `decimal(10,7)` indexed; `description`/`historical_context` nullable text; `tags` JSON nullable; `type` default `landmark`; `image_url` nullable; timestamps. |
| `geo_analyses` | `2026_08_23_132200_create_geo_analyses_table`; `2026_08_29_012511_add_user_id_to_geo_analyses_pgsql`; `2026_08_29_020000_add_indexes_to_geo_analyses`; `2026_11_20_000000_add_image_hash_to_geo_analyses`; `2026_11_20_000001_add_analysis_telemetry`; `2026_11_20_000002_add_analysis_timings` | Core analysis records, repeat-upload cache data, results, errors, telemetry/timings | `id`; `user_id` nullable FK → `users.id` ON DELETE CASCADE; `status` default `processing`; `stage` default 0; `stage_label` default `Input`; `progress` default 0; `image_path`, `image_url` nullable; `image_hash` varchar(64) nullable; `result` JSON nullable; `error` text nullable; `started_at`, `finished_at` nullable; `model_used` varchar(128) nullable; `processing_ms`, `queue_ms`, `gemini_ms`, `total_ms`, `failure_category` nullable; timestamps. Indexes: `user_id`, `status`, `(user_id, status)`, `created_at`, `started_at`, `(user_id, image_hash)`. |
| `jobs` | `2026_08_23_122515_create_jobs_table` | Laravel database queue | `id` bigIncrements; `queue` indexed; `payload` longText; `attempts` unsignedTinyInteger; `reserved_at` nullable unsignedInteger; `available_at`, `created_at` unsignedInteger. |
| `failed_jobs` | `2026_09_23_130220_create_failed_jobs_table` | Laravel failed queue jobs | `id`; `uuid` unique; `connection` text; `queue` text; `payload` longText; `exception` longText; `failed_at` timestamp useCurrent. |
| `cache` | `2026_08_28_152853_create_cache_table` | Database cache store (production) | `key` primary; `value` mediumText; `expiration` bigInteger indexed. |
| `cache_locks` | `2026_08_28_152853_create_cache_table` | Database cache locks, used by upload duplicate guard and rate/circuit state | `key` primary; `owner`; `expiration` bigInteger indexed. |
| `sessions` | `2026_09_01_023656_create_sessions_table` | Database session driver (production) | `id` primary; `user_id` nullable indexed (no FK constraint); `ip_address` varchar(45) nullable; `user_agent` text nullable; `payload` longText; `last_activity` integer indexed. |
| `migrations` | Created by Laravel's migrator | Applied migration repository | `id`; `migration`; `batch`. Local snapshot: 13 rows, all batch 1. |

No database views, triggers, stored procedures, extensions, or SQL functions are created or required by the migrations.

## 4. Database-dependent application behavior

### Authentication and sessions

- Web sessions use Laravel's session guard; production uses `sessions` table. Local `.env.example` uses `file` sessions, so the `sessions` table is present but unused locally.
- Sanctum personal access tokens use `personal_access_tokens`; token-authenticated API routes exist alongside web-session (`auth.any`) routes.
- **Supabase Auth is not integrated.** `users` is an application table, not `auth.users`. Moving to Supabase Auth would be a separate identity migration, not part of a database-host migration.

### Queue, cache, rate/circuit state, and health

- Production queue uses database tables `jobs` and `failed_jobs`; `entrypoint.sh` runs `php artisan migrate --force` before starting the web process and the container runs a database queue worker.
- Cache uses database tables `cache` and `cache_locks` in production. `Cache::lock` protects duplicate uploads (`AnalysisController`, `AnalysisApiController`), and cached state backs cost-guard per-user counters and Gemini circuit-breaker state.
- `AnalysisCostGuard` uses `GeoAnalysis::whereDate('created_at', today())->count()` for the global daily limit and `Cache::increment` for the per-user counter. This is a pre-existing application atomicity issue (P1-01), not an engine compatibility problem.
- `SystemHealthService` checks `users` and `geo_analyses` (including `geo_analyses.image_hash`), plus `sessions` when database sessions are configured, plus cache tables and `jobs`/`failed_jobs` when those database drivers are configured. It also checks pending migrations and failed-job counts.
- Uploaded files are stored on the Laravel filesystem (local `public` disk/Cloudinary), **not** in the database. Supabase Storage is not required for a database-host migration.

### Queries and raw SQL

- No application `DB::transaction`, row-locking (`lockForUpdate`/`sharedLock`), stored procedures, views, or PostgreSQL/SQLite-specific application SQL were found.
- Raw SQL is limited to migration index DDL (`CREATE INDEX IF NOT EXISTS` / `DROP INDEX IF EXISTS`) in `2026_08_29_020000_add_indexes_to_geo_analyses`.
- Portable query-builder SQL includes `whereDate`, `LIKE`, `latest`, counts, min, and Eloquent CRUD.
- JSON columns (`landmarks.tags`, `geo_analyses.result`) are stored/read via Eloquent array casts; no `whereJson*`/JSON-path queries exist, so `json` is sufficient and no GIN/JSONB migration is required for current behavior.
- Landmark coordinate matching in `GeminiResultEnhancer::databaseCrossReference` uses ungrouped `LIKE`/`orWhere` and overwrites result fields, including confidence/location, from the first row. That is an existing application correctness issue (P0-06), not a provider migration blocker, but **PostgreSQL `LIKE` is case-sensitive whereas SQLite `LIKE` is case-insensitive for ASCII**, so matching behavior can change when moving to PostgreSQL. Unescaped `%`/`_` wildcards are also an existing risk. Do not treat a host migration as fixing or silently changing this area.

## 5. PostgreSQL compatibility assessment

| Area | Assessment | Notes / evidence |
|---|---|---|
| Schema DDL | **Compatible** | Standard Laravel Blueprint types (`id`, `string`, `text`, `json`, `decimal`, `timestamp`, `morphs`, `foreignId`, indexes, FK cascade). PostgreSQL ignores column-position modifiers such as `after()` and handles `longText`/`mediumText` appropriately. |
| Raw index migrations | **Compatible** | `CREATE INDEX IF NOT EXISTS` and `DROP INDEX IF EXISTS` with unqualified table names are valid PostgreSQL when `search_path` resolves the app schema. No `CONCURRENTLY` is used, so transactional migration execution is not blocked. |
| `decimal(10,7)` coordinates | **Compatible** | Latitude ±90 and longitude ±180 fit `decimal(10,7)` (up to 999.9999999). Eloquent casts `Landmark` latitude/longitude to `float`; `GeoAnalysis` coordinates are read from decoded JSON. |
| JSON casts | **Compatible** | Laravel stores JSON strings in `json` columns and casts to array on read. No JSON-path indexing/querying exists. |
| Queue/cache/session/Sanctum tables | **Compatible** | Standard Laravel schema; generated primary keys/sequences and integer/text types work on PostgreSQL. |
| Transactions / locking | **Portable** | No explicit DB transactions or row locks in application code. Database cache locks use Laravel's database lock implementation; validate under the selected connection mode. |
| `whereDate` / timezone | **Compatible with assumption** | Laravel's PostgreSQL grammar compiles date comparisons appropriately, but results depend on DB session timezone for timestamp columns. Keep app and DB timezone UTC (Supabase default) and verify quota boundary behavior in staging. |
| `LIKE` matching | **Behavioral difference** | SQLite ASCII case-insensitive vs PostgreSQL case-sensitive. Existing matching is already unsafe/ambiguous (P0-06); do not assume identical results after a provider switch. |
| Postgres version | **Needs staging verification** | Existing CI uses Postgres 16; `supabase/config.toml` sets local database `major_version = 17`. Migrations use generic SQL and should work on both, but PG 17 + Supabase specifics must be exercised in local/staging validation before cutover. |
| Migrations transactional behavior | **Generally compatible** | PostgreSQL supports transactional DDL; multi-statement migrations and raw index statements are not expected to break. Always validate from an empty schema and as an upgrade from the prior schema. |

### Migration-specific risks to carry into approval review

1. `2026_08_23_132200_create_geo_analyses_table.php` calls `Schema::dropIfExists('geo_analyses')` at the start of `up()`. It is safe on a fresh empty database but **destructive if replayed against an existing populated schema** (e.g., after manual migrations-table repair). Never run ad-hoc migration resets/replays on populated production or staging data.
2. `2026_08_29_012511_add_user_id_to_geo_analyses_pgsql.php` is named `pgsql` but is engine-agnostic and wrapped in `Schema::hasColumn` checks. If `user_id` already exists without the FK/index, the guarded block skips adding them; the later raw index migration only adds the index, not the FK. A fresh migration run is correct; upgrade verification must check actual FK/index presence on the target.
3. `2026_08_29_020000_add_indexes_to_geo_analyses.php` uses raw `CREATE INDEX IF NOT EXISTS` with names shared across schema. If using a non-`public` schema, `search_path` must resolve correctly for both migration and runtime connections.
4. `LandmarkSeeder` is **not idempotent**: it inserts every landmark via `Landmark::create` on each run. Run seed data intentionally once, or make seeding idempotent in a future approved task; do not wire automatic seeding into a cutover.
5. `app/Console/Commands/MigrateFresh.php` (`migrate:fresh-production`) is a misleading/dangerous operational footgun: it only creates a SQLite file if missing and then runs `migrate` + `LandmarkSeeder`; it is not a safe production reset tool. Do not use it for PostgreSQL/Supabase cutover.
6. No DB `CHECK` constraints enforce status/coordinate/confidence invariants; those remain application-level concerns.

## 6. Supabase-specific findings

### Existing staged scaffold (do not treat as adopted schema management)

- Staged files: `package.json`, `package-lock.json`, `supabase/.gitignore`, `supabase/config.toml`.
- `package.json` only declares `supabase` CLI `^3.3.0` as a dev dependency; Laravel does not use Node/npm at runtime.
- `supabase/config.toml` is a local Supabase CLI config:
  - API enabled on port `54321`, exposed schemas `public` + `graphql_public`, `extra_search_path` includes `extensions`, `max_rows = 1000`, API TLS disabled for local use.
  - Database port `54322`, major version `17`, pooler disabled by default (port `54329`, `transaction` mode if enabled), migrations enabled, seed enabled with `sql_paths = ["./seed.sql"]`.
  - Auth, storage, realtime, studio, analytics, and edge runtime enabled for local CLI use; `site_url = http://127.0.0.1:3000` is the Supabase default and is not wired to this Laravel app.
- There is **no** `supabase/migrations/`, `supabase/seed.sql`, `supabase/functions/`, or Supabase-aware Laravel config/binding. `supabase/.temp/*` exists locally but is ignored by `supabase/.gitignore`; never commit it or inspect/commit linked-project metadata.
- `LandmarkSeeder` is not mirrored to `supabase/seed.sql`; `supabase db reset` seed wiring is incomplete. Do not create `supabase/seed.sql` or copy Laravel migrations into `supabase/migrations/` without an explicit ownership decision.
- **Do not create a second schema source of truth.** Laravel `database/migrations` + `php artisan migrate` currently own schema creation in `entrypoint.sh`, CI, and local setup.

### Security: PostgREST exposure and RLS

- The staged `supabase/config.toml` exposes the `public` schema through Supabase's API (PostgREST). If a Supabase project uses the same `public` schema for Laravel tables and default Supabase grants/RLS are not locked down, `users` (including password hashes/remember tokens), `sessions`, `personal_access_tokens`, `jobs`/`failed_jobs` payloads, `cache`, and `geo_analyses` results/errors could be reachable to `anon`/`authenticated` API roles.
- Any approved Supabase deployment must do **one** of the following and verify it:
  1. Use a dedicated application schema (for example a non-exposed private schema) with `search_path` set accordingly and route migrations/runtime there; or
  2. Keep the `public` schema API exposure disabled/restricted for this project and revoke privileges from `anon`/`authenticated`; or
  3. If API access is intentionally needed later, enable and force appropriate RLS policies plus least-privilege grants.
- Laravel should connect with a dedicated database role over TLS, not with anon/authenticated roles and never with a `service_role` key embedded in browser code. Supabase project API keys are not needed for Laravel's PDO connection.

### Connection, TLS, and pooling

- `config/database.php` sets PostgreSQL `sslmode => 'prefer'`, while Supabase requires encrypted connections. Laravel's URL configuration parser merges query-string options from `DATABASE_URL` over base config, so a Supabase URL should carry `sslmode=require` (or a stricter verified mode) in `DATABASE_URL`. Verify in staging before relying on it; no URL/credential values belong in git or docs.
- Long-running web/queue processes and `php artisan migrate --force` are better served by a direct/session-capable PostgreSQL connection. Supabase's transaction pooler (port `6543` in hosted projects; local scaffold has pooler disabled) can break session-state assumptions (including `search_path`/session settings/prepared statements depending on driver configuration). Do not switch to transaction pooling without an explicit compatibility test of Laravel PDO + migrations + queue worker.
- Supabase migrations need DDL/sequence ownership privileges; the runtime role should be limited to required DML while a migration role (or same owner only if accepted) performs `migrate --force`. Plan role/privilege design before cutover.
- No Supabase extensions are required by current schema/code (no UUID, PostGIS, pgcrypto, or `auth.*` dependencies).

## 7. Read-only audit conclusion

- The existing Laravel schema and query surface are **structurally portable to PostgreSQL**; there is no SQLite-only application SQL or Supabase-incompatible feature blocking a PostgreSQL target.
- Local runtime remains SQLite; production wiring is PostgreSQL (`pgsql` + `DATABASE_URL`), and existing CI defines Postgres 16 migration/full-suite/health validation, but those jobs were not run against this uncommitted working tree.
- Supabase adoption is **not authorized, not configured, and not migrated**. The staged Supabase scaffold is a CLI scaffold only and currently has no ownership of schema/seed data.
- Before any Supabase cutover, resolve schema exposure/RLS, TLS, pooling/connection mode, PG 17 compatibility, backup/rollback ownership, and pre-existing application DB risks (P0-06 matching/overwrite, P1-01 cost-guard atomicity, seeder idempotence).

See `docs/SUPABASE_MIGRATION_PLAN.md` for the gated migration/rollback plan and `supabase/README.md` for folder ownership rules.
