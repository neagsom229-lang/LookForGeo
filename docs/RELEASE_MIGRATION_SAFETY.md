# Release Migration Safety (Phase 2.7.7)

## Scope
This runbook covers safe handling of database migrations for LookForGeo/TraceGeo, especially the inherited historical migration:

- `database/migrations/2026_08_23_132200_create_geo_analyses_table.php`

This migration contains `Schema::dropIfExists('geo_analyses')` in `up()`. It is **historical** and must not be rewritten to hide risk.

## Startup protection (implemented)
`entrypoint.sh` runs `php artisan app:migrate-preflight` before `php artisan migrate --force` when `RUN_STARTUP_MIGRATIONS` is not `false`.

The preflight command (`app/Console/Commands/MigratePreflight.php`):
- Allows startup when `geo_analyses` does **not** exist (fresh DB).
- Allows startup when `geo_analyses` exists **and** migration record `2026_08_23_132200_create_geo_analyses_table` exists in `migrations`.
- **Fails closed** (exit 1) when `geo_analyses` exists but `migrations` table is missing.
- **Fails closed** (exit 1) when `geo_analyses` exists but that migration record is missing.

This prevents startup from replaying a destructive historical migration against an existing database with missing/inconsistent migration history.

## Required checks before any real migration

### Fresh install (empty DB)
1. Confirm target DB is empty/new (no application tables/data).
2. Confirm `RUN_STARTUP_MIGRATIONS` and deploy path are intended.
3. Run migrations in the target environment.
4. Verify `migrations` table contains expected records and `geo_analyses` exists.

### Existing database upgrade
1. Take/verify backup before deploy (owner/operator responsibility; do not skip).
2. Verify migration history is present (`migrations` table exists).
3. Verify whether `2026_08_23_132200_create_geo_analyses_table` is already recorded.
4. Verify `geo_analyses` table/schema/data exists as expected.
5. Run only normal forward migrations (`php artisan migrate --force`) after preflight passes.
6. Verify application health/readiness and critical read/write paths.

## Stop conditions (do NOT run migrations)
- `geo_analyses` exists but migration history is missing/incomplete.
- Preflight command fails.
- Target DB identity is unclear (could be production/shared).
- Backup/restore path is unverified for a real upgrade.
- Any migration would be run manually outside the reviewed startup path without authorization.

## Missing migration record scenario
If preflight fails with "migration record is missing":

1. **Do not** run `migrate`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, or manual SQL to drop/recreate `geo_analyses`.
2. Inspect migration history and table state with read-only queries (authorized operator only).
3. Reconcile history only with explicit owner authorization and a reviewed, environment-specific plan.
4. After reconciliation, re-run preflight and verify it passes before normal migrations.

## Forbidden routine actions
- Never manually rerun `2026_08_23_132200_create_geo_analyses_table` on an existing DB.
- Never use `migrate:fresh`/destructive reset on shared/staging/production data.
- Never rewrite historical migrations to "fix" an environment.
- Never auto-delete or auto-recreate `geo_analyses`.

## Post-migration verification (after approved migration)
- `php artisan migrate:status` (authorized env only)
- Health/readiness endpoints
- Login/auth works
- Upload/analyze/read history/retry/delete flows
- No unexpected table drops/data loss

## Ownership/authorization
- Migration-history reconciliation requires explicit owner authorization.
- Production/staging DB access requires explicit environment confirmation and credentials handling outside this repo.
