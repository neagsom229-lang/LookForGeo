# Supabase folder (scaffold only)

This folder currently contains the staged Supabase CLI scaffold (`config.toml`) and a local `.gitignore` for Supabase temp files.

## Current ownership

- **Schema source of truth:** Laravel migrations in `database/migrations/` (13 migrations). `php artisan migrate --force` is the schema application path used by the app/CI/Docker flow.
- **Supabase CLI role:** Local tooling/dependency scaffold only. No Supabase project is linked by this repository, and no Supabase migration/seed/function files exist.
- **Application runtime:** Laravel + PostgreSQL-compatible DB connection (`DB_CONNECTION` / `DATABASE_URL`). The app does not use Supabase Auth, Supabase Storage, Edge Functions, or Supabase client SDKs.
- **Current evidence boundary:** local runtime evidence is SQLite (`database/database.sqlite`, read-only inspection). Production `render.yaml` wires PostgreSQL via `DB_CONNECTION=pgsql` + secret `DATABASE_URL`, but production PostgreSQL/Supabase state was not contacted or inspected.

## Boundaries

- **Laravel owns the schema.** The canonical migrations remain in `database/migrations/`. Do not copy or recreate them under `supabase/migrations/` unless the team explicitly moves ownership in a separate, approved task.
- **No duplicate seed source.** There is no `supabase/seed.sql`. `database/seeders/LandmarkSeeder.php` is non-idempotent and must not be mirrored into Supabase seed paths without an idempotent redesign.
- **No Supabase-managed runtime features.** This app uses Laravel auth/session/queue/cache. Supabase Auth, Storage, Edge Functions, Realtime, and PostgREST exposure are not required and should remain disabled/restricted unless separately approved.
- **Local scaffold only (not hosted project settings).** `supabase/config.toml` is a local Supabase CLI scaffold (local API port `54321`, local DB port `54322`, local DB major version `17`, pooler disabled, local auth/storage/studio/realtime/analytics defaults, `site_url` placeholder). It does not represent a hosted Supabase project's settings, network rules, roles, API exposure, or connection strings.
- **API exposure / privileges / RLS.** The scaffold exposes schemas `public` and `graphql_public` through the local Data API (`[api].schemas`, default `enabled=true`). `db.migrations.schema_paths` also includes `public`, and Postgres can auto-expose newly created `public` tables unless exposure is restricted. Before any real/shared project, do not expose Laravel tables (`users`, `sessions`, `personal_access_tokens`, `jobs`, `failed_jobs`, `cache`, `cache_locks`, `geo_analyses`, `landmarks`) through PostgREST: use a non-exposed private schema or disable/restrict API exposure and revoke `anon`/`authenticated` privileges. If exposure is ever required, enable/force RLS on every exposed table and add least-privilege policies; do not rely on "RLS exists somewhere" as proof of safety.
- **Connection mode.** For this Laravel app, use a direct/session-capable PostgreSQL connection for `php artisan migrate --force`, database queue workers, database cache/locks, database sessions, and normal transactional/request work. Supabase transaction pooler is not validated here and can break session-state assumptions; do not assume it supports migrations/queue/cache/session/transaction semantics without explicit staging validation.
- **TLS.** Use a valid PostgreSQL SSL mode in `DATABASE_URL`: `sslmode=require` or stricter `verify-ca`/`verify-full` (never `require+`).
- **No secrets or temp state.** Never commit Supabase access tokens, project refs, service-role keys, database passwords, `.env*`, or `supabase/.temp/`.
- **No DB operations performed by this assessment.** No local/remote Supabase project was started, linked, reset, pushed, migrated, or seeded. Evidence is local repo/SQLite inspection plus CI workflow inspection only; production PostgreSQL/Supabase state is unverified.

## Staged scaffold files

`package.json`, `package-lock.json`, `supabase/.gitignore`, and `supabase/config.toml` are pre-existing staged files in this workspace. This assessment does not change or unstage them; ownership/commit decision remains open (see `docs/RELEASE_READINESS.md` P2-01).

See `docs/SUPABASE_DATABASE_AUDIT.md` and `docs/SUPABASE_MIGRATION_PLAN.md`.
