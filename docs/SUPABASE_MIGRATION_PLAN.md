# Supabase / PostgreSQL Migration Plan

**Date:** 2026-12-19  
**Status:** Assessment and gated plan only. **No migration, cutover, database command, or production/staging contact has been performed.**  
**Related:** `docs/SUPABASE_DATABASE_AUDIT.md`, `supabase/README.md`, `.github/workflows/tests.yml`, `render.yaml`, `entrypoint.sh`, `docs/RELEASE_READINESS.md`.

## 1. Decision summary

- Keep **Laravel `database/migrations/` as the single schema source of truth** for now. Do not copy the 13 migrations into `supabase/migrations/` or create `supabase/seed.sql` until the owner explicitly changes schema ownership.
- Treat Supabase as a **candidate managed PostgreSQL host** for the existing Laravel application, not as a replacement for Laravel auth, queue, cache, session, or migrations in this task.
- Current local runtime remains SQLite; production is wired via `DB_CONNECTION=pgsql` + `DATABASE_URL`. No production database or provider dashboard was contacted, and credentials were neither read nor printed.
- Work is gated: no cutover until staging validation, security/RLS review, backup/rollback approval, and release-readiness gates for the application are satisfied.

## 2. Target folder structure and ownership

```text
database/
  migrations/             # CANONICAL Laravel schema (13 migrations; leave unchanged)
  seeders/DatabaseSeeder.php
  seeders/LandmarkSeeder.php   # Non-idempotent; run intentionally once if needed
supabase/
  config.toml             # Existing staged local Supabase CLI scaffold
  .gitignore              # Existing staged ignore rules (includes .temp)
  README.md               # Ownership/boundary documentation (new)
```

Rules:

- **Do not create** `supabase/migrations/`, `supabase/seed.sql`, `supabase/functions/`, or duplicate seed data while Laravel remains the migration owner.
- **Never commit** `supabase/.temp/`, Supabase access tokens, database passwords, service-role keys, or `.env*` files. Do not read `.env`/`.env.prod.bak` for migration work.
- If ownership is ever moved to Supabase CLI migrations, make it a separate explicit task with a single-source cutover, rollback plan, and CI change. Running both migration systems in parallel is prohibited because it creates drift and double-apply risk.

## 3. Preconditions and approval gates

| Gate | Requirement | Evidence/owner |
|---|---|---|
| G0 — Owner authorization | Explicit approval to touch staging/Supabase project; confirmed Supabase project/plan/region and whether an existing Render Postgres holds production data to preserve. | Owner decision; currently **not approved**. |
| G1 — Schema ownership | Confirm Laravel `database/migrations` remains canonical and Supabase schema is only a deployment target. | This plan; owner confirmation. |
| G2 — Security model | Choose private schema vs API exposure lockdown; verify no `anon`/`authenticated` access to Laravel tables; dedicated DB roles; TLS `require`/stronger; no Supabase keys in browser. | Security review; see Section 4. |
| G3 — Connection mode | Decide direct/session connection vs pooler; validate Laravel PDO, `migrate --force`, queue workers, and long-running web processes. | Staging test. |
| G4 — Backup/rollback | Verified backup/snapshot of existing database (if any) and retained old connection details; agreed rollback authority and window. | Owner/DBA; not performed. |
| G5 — App blockers | Accept that host migration does not resolve open release blockers (P0-03 through P0-09, P1-01, P1-04 remainder, P1-05, P1-06, P2-02/P2-03) and real-photo evaluation absence. | `docs/RELEASE_READINESS.md`; product decision if cutover is attempted before release readiness. |

## 4. Security configuration required before any shared/Supabase deployment

1. **Do not expose Laravel tables through Supabase PostgREST by default.**
   - Either place application tables in a non-exposed private schema and set the connection `search_path` consistently for migrations and runtime, or disable/restrict PostgREST API exposure and revoke `anon`/`authenticated` privileges on all app tables.
   - If PostgREST exposure is ever required, enable RLS on every exposed table, add least-privilege policies, and test unauthenticated/authenticated access returns denied for `users`, `sessions`, `personal_access_tokens`, `jobs`, `failed_jobs`, `cache`, `cache_locks`, `geo_analyses`, and `landmarks`.
2. **Separate database roles.**
   - Migration role: DDL, schema/sequence/table creation during approved migration runs.
   - Runtime role: least-privilege DML needed by Laravel (plus migration-status introspection if health endpoint checks migrations); no superuser.
   - Never use Supabase `anon`/`authenticated` roles for the Laravel PDO connection, and never use the `service_role` key in client-side assets.
3. **TLS.**
   - Use `DATABASE_URL` containing `sslmode=require` (or stricter verified mode) rather than relying on the config default `sslmode=prefer`. Verify in staging and keep all credentials in the deployment secret store only.
4. **Supabase Auth / Storage / Realtime.**
   - Not required for this Laravel app. Do not enable Supabase Auth users or migrate Laravel `users` into `auth.users` as part of a database-host move. Uploads remain Laravel filesystem/Cloudinary; Supabase Storage is out of scope.
5. **Local scaffold hygiene.**
   - Keep `supabase/.temp/` ignored and uncommitted; do not run `supabase link`, `supabase db push`, or `supabase db reset` against any shared/production project.

## 5. Staged validation plan (no production)

### Stage A — Static/pre-flight checks

- [ ] Confirm target PostgreSQL/Supabase version (local scaffold is 17; CI uses 16) and timezone (UTC).
- [ ] Confirm `DB_CONNECTION=pgsql` + TLS-enabled `DATABASE_URL` only in staging/local secret config; never commit values.
- [ ] Review `2026_08_23_132200_create_geo_analyses_table.php` `dropIfExists` behavior; run only against a fresh disposable database.
- [ ] Review `2026_08_29_012511_add_user_id_to_geo_analyses_pgsql.php` upgrade path on a database migrated from the previous schema, including FK/index presence.
- [ ] Ensure no referenced `.env` or credential files are opened/logged during testing.

### Stage B — Fresh-schema validation (disposable local/staging database)

- [ ] Create an empty disposable PostgreSQL database (Supabase local/staging or CI Postgres).
- [ ] Run `php artisan migrate --force` from an empty schema; require exit 0 and all 13 migrations recorded.
- [ ] Verify tables, columns, FKs (`geo_analyses.user_id` → `users.id` ON DELETE CASCADE), unique indexes, and composite `(user_id, image_hash)` index match the audit inventory.
- [ ] Run `LandmarkSeeder` once on the disposable database and verify row counts (do not re-run; seeder is non-idempotent).
- [ ] Run `vendor/bin/phpunit -c phpunit.pgsql.xml` with the PostgreSQL env configured (full suite, not just SQLite) and record results.
- [ ] Exercise `/api/health` readiness and queue/cache/session database checks; verify database queue worker can process a job and `failed_jobs` behavior.
- [ ] Verify Supabase API/RLS denial tests and role privileges on the disposable project.

### Stage C — Upgrade-path validation

- [ ] On a disposable database migrated to the prior baseline schema, apply current migrations (`php artisan migrate --force`) and confirm no destructive/reset behavior.
- [ ] Compare schema to a fresh migration result (tables/indexes/FKs) and run the full PostgreSQL PHPUnit suite on the upgraded database.
- [ ] Verify PostgreSQL semantic differences with targeted manual/fixture checks: `LIKE` case sensitivity in landmark cross-reference (existing P0-06), `whereDate` daily quota boundaries in UTC, JSON array casts, decimal coordinate casts, queue timestamps.
- [ ] Confirm Supabase PG 17 behavior matches CI PG 16 results; record any differences as blockers before cutover.

### Stage D — Application smoke on staging

- [ ] Deploy the branch build to a non-production staging environment wired to the disposable/staging DB.
- [ ] Test register/login/session, Sanctum token route, upload analysis (queued job), status polling, repeat-upload cache lock, cost guard, `/api/health`, error/failed-job paths.
- [ ] Confirm no secrets or raw DB errors leak in logs/responses and that browser flows do not call Supabase APIs directly.

## 6. Production data migration and cutover plan (only after explicit approval)

1. **Freeze and announce:** stop accepting uploads/new analyses (maintenance mode or equivalent), pause queue workers, and record the cutover start time.
2. **Back up:** take and verify a restorable backup of the existing production database (if one exists) into an approved secure location. Confirm backup tooling/retention/ownership in advance; do not destroy the existing database.
3. **Provision target:** create approved Supabase project with TLS, restricted network/API exposure, dedicated roles, and required extensions (none expected today).
4. **Apply schema:** run approved migrations against the target using the migration role/direct or session-capable connection; verify migration status and schema inventory.
5. **Copy data:** if migrating existing data, use an approved logically consistent dump/restore preserving sequences, timestamps, user IDs, and foreign-key order; verify row counts/checksums for `users`, `geo_analyses`, `landmarks` (and tokens/sessions only if intentionally retained; sessions/cache/jobs may be safely discarded according to policy, but decide explicitly). Never copy `.env` or credentials.
6. **Verify before switch:** run read-only smoke checks, `/api/health`, queue connectivity, and a controlled staging analysis against the target.
7. **Switch secrets/config:** update production secret `DATABASE_URL` (and `DB_CONNECTION=pgsql` already set in `render.yaml`) in the deployment secret store/dashboard only; keep old credentials valid for rollback. Never commit production values.
8. **Restart and verify:** restart web and queue workers; run production smoke checks with approved operator supervision (not part of this assessment).
9. **Observe:** watch database connections/errors, queue backlog/failed jobs, health endpoint, latency, and cost-guard behavior during an agreed observation window.
10. **Decommission old database only later:** after a defined retention window and explicit approval, with verified backups. This plan does not authorize deletion or destructive commands.

## 7. Rollback plan

- **Before cutover:** no production impact; delete/discard disposable staging resources only after confirming they contain no needed data.
- **During cutover before writes on target:** revert `DATABASE_URL`/secret to the previous production database, restart web/queue, verify `/api/health` and smoke checks. The old database remains intact because it was only frozen, not altered/dropped.
- **After writes on target:** rollback to old DB requires a decision on reconciling data written to the new target during the window. Do not assume old DB is current; either stop writes and restore/merge from backup or roll forward with a forward fix. Restore only into a new/verified database first, never overwrite production blindly.
- **Schema rollback:** migrations in this repo have `down()` methods, but production rollback should be a deliberate migration/restore plan with backups, not ad-hoc `migrate:rollback` on populated data. Never run `migrate:fresh`, `migrate:fresh-production`, `db:wipe`, or `dropIfExists` replay against production.
- **Supabase failure/exit:** retain old Render/Postgres connection details and backups until the observation window ends; document who owns secret rotation and DNS/env rollback.

## 8. Open risks and questions before approval

1. **Staged scaffold ownership (P2-01):** `package.json`, `package-lock.json`, `supabase/.gitignore`, `supabase/config.toml` remain untouched/staged; owner must decide whether to adopt, relocate, or remove the Supabase CLI scaffold.
2. **Missing Supabase migration/seed paths:** no `supabase/migrations/` or `supabase/seed.sql`; this is intentional under Laravel ownership, but `supabase db reset`/CLI seed behavior must not be used until resolved.
3. **PostgREST exposure / RLS:** staged config exposes `public`; must lock down before linking any project with real data.
4. **Pooler vs direct connection:** transaction pooler compatibility with Laravel migrations, `search_path`, queue workers, and PDO must be tested; prefer direct/session mode if supported.
5. **TLS default:** config `sslmode=prefer` is too weak for Supabase unless `DATABASE_URL` overrides it; verify actual negotiated TLS.
6. **Postgres version drift:** CI uses Postgres 16 while Supabase local scaffold uses 17; staging validation required.
7. **Existing production database/content unknown:** no production contact was made; backup, data volume, and cutover window are unknown. Local SQLite data is dev-only and not a production dataset.
8. **Pre-existing application DB issues:** P0-06 ambiguous `LIKE`/row overwrite and coordinate averaging; P1-01 non-atomic cost guard; non-idempotent `LandmarkSeeder`; destructive `dropIfExists` in base migration; these are not fixed by a host migration and should be addressed separately.
9. **Release readiness:** the application remains **NOT RELEASE-READY** due to other open P0/P1 gates and missing real-photo evaluation; a successful database cutover would not change that verdict.
10. **Operational ownership:** Supabase plan limits/backup retention/PITR/availability, secret handling, monitoring, and cost approval must be confirmed by the owner before production use.

## 9. Explicit non-actions in this task

- No database created, modified, migrated, seeded, reset, dropped, or backed up.
- No `.env`, `.env.prod.bak`, `supabase/.temp/*`, credentials, or production secrets opened.
- No Supabase project linked, pushed, or started; no production/staging service contacted.
- No staged files changed; no commit, push, merge, rebase, deploy, or dependency update.
