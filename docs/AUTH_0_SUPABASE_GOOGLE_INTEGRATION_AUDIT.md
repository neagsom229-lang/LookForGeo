# AUTH-0 ? Supabase Auth + Google Integration Audit (Read-Only)

Date: 2026-04-20  
Scope: forensic audit/planning only. **No implementation, no code changes, no package install, no migration, no DB contact, no Supabase dashboard/contact, no .env/credential reads.**

## 1. Repository Preservation Evidence

- Branch: `main` (tracking `origin/main`, behind 3)
- HEAD: `e483cde5a7c12253558780f1aa66d95af7a9f9b2` (short `e483cde`)
- Working tree: dirty (pre-existing modified/untracked files from prior phases; no new changes made by this audit)
- Staged files (exactly 4): `A package-lock.json`, `A package.json`, `A supabase/.gitignore`, `A supabase/config.toml`

Staged-index vs working-tree SHA-256 (both verified):
| File | SHA-256 | index==worktree |
|---|---|---|
| `package.json` | `fffd9c3dfae002ff6a055385d99a227f61782aa9c77902e958142ba71d736b36` | true |
| `package-lock.json` | `19725c11fdc1cdeeb2e93bbb2705ef5ef3eb04bcd3cecb6bf7eb4ea17866e1ac` | true |
| `supabase/.gitignore` | `507699eb91144818edf61d3a079212cacf31d8db520eae428e3b48fcf0d6919c` | true |
| `supabase/config.toml` | `441f339375940f22e308a60715241c2fe1d3ca73f0c6a6f08d4180dc69ee2b0c` | true |

Preservation status: **PASS (reported evidence)**. No stage/unstage/commit/push/pull/merge/rebase/stash/reset/clean/deploy performed.

## 2. Existing Authentication Architecture

### Routes
- `routes/web.php` (web middleware group):
  - Public: `GET /login`, `GET /register`, `POST /login`, `POST /register`, `GET /docs`, `GET /csrf-token` (throttle 30,1), `GET /`.
  - Protected (`web` + `auth:web`): `GET /analysis`, `GET /history`, `POST /logout`, `GET /api/dashboard-data`, and session-auth `/api/analyze/store`, `/api/analyze/{id}/status`, `/api/results/{id}`, `DELETE /api/analyze/{id}`, `POST /api/analyze/{id}/retry`, `GET /api/fetch-image`.
- `routes/api.php`:
  - Public: `GET /health`, `GET /health/live`, `POST /register`, `POST /login` (stateless token flow), `GET /verify/{token}` (stub).
  - Cost-bearing (`auth.any` + `StartSession`): `POST /identify` (410 retired), `GET /search`.
  - Sanctum-protected (`auth:sanctum`): `GET /user`, `PUT /profile`, `POST /logout`, `POST /gemini-chat`, `GET /history`, `POST /analyze`.

### Controllers / auth flow
- `app/Http/Controllers/AuthController.php`:
  - Web: `showLogin/showRegister`, `webLogin` (email+password, `Auth::attempt`, remember, session regenerate, redirect `/`), `webRegister` (name/email unique/password confirmed min 6, creates user with hashed password, `Auth::login`, session regenerate), `webLogout` (Auth::logout, invalidate session, regenerate token; JSON or redirect).
  - API (stateless): `apiLogin` (manual Hash::check, revokes old tokens, creates Sanctum token), `apiRegister` (creates user + Sanctum token), `apiLogout` (deletes current access token), `user`, `updateProfile` (stub success), `verifyEmail` (stub success; no real verification).

### Middleware / guard model
- `config/auth.php`: default guard `web` (session), provider `eloquent` `AppModelsUser`; password broker configured (`password_reset_tokens`, 60 min expiry, 60s throttle) but no reset routes/controllers/views implemented.
- `app/Http/Middleware/AuthenticateAny.php`: accepts web session guard or sanctum guard; otherwise unauthenticated. Used for cost-bearing API endpoints.
- No custom `Authenticate` redirect middleware override file; Laravel default behavior applies. API unauthenticated JSON 401 handled in `bootstrap/app.php` exception render for `api/*`.
- CSRF: web routes use web middleware; `/csrf-token` endpoint exists for JS retry; `public/js/csrf-retry.js` refreshes token on 419 and retries once. `RequireSessionCookieForCsrfToken` returns 401 `NO_SESSION` for `/csrf-token` without session cookie (except testing).
- Session/cookie: `config/session.php` defaults `driver=file`, `lifetime=120`, `http_only=true`, `same_site=lax`, `secure` defaults to APP_ENV production, cookie name from APP_NAME. Sessions table migration exists.

### Roles/permissions
- No role/permission package (no Spatie/Policies/Gates beyond default). No role/admin column in users migration or User model. **No admin-privilege source to preserve except absence of roles.**

### Existing auth is in active use
- Yes. Web session auth is used for protected pages and session-auth API endpoints; Sanctum token auth is used for mobile/API endpoints. Both must remain functional.

## 3. Current Users Table and Database Design

Source: migrations/config only (no DB connection/inspection).

- `database/migrations/2026_08_21_145233_create_users_table.php`:
  - `id()` (bigint auto-increment primary key)
  - `name` string required
  - `email` string unique
  - `email_verified_at` timestamp nullable
  - `password` string required (NOT nullable)
  - `rememberToken()`
  - timestamps
- `personal_access_tokens` exists (Sanctum standard, morphs tokenable to bigint id).
- `sessions` table exists with nullable `user_id` index (not FK constrained in migration).
- `geo_analyses` has `user_id` added later (separate migration) ? confirms bigint user identity assumption.
- DB default connection is `pgsql` (config); sqlite/mysql/pgsql/sqlsrv configured.
- No UUID columns in users table. No `supabase_user_id`, `provider`, `provider_id`, `avatar`, or role columns.

### Compatibility for nullable unique `supabase_user_id`
- **Compatible in principle** with PostgreSQL and Laravel migrations: add nullable string/uuid column + unique index. PostgreSQL allows multiple NULLs in a unique column (desired: many local-only users with NULL).
- Caveat: migration must be additive and nullable; existing rows unaffected. Must not make password nullable without careful auth review (see risks).
- Existing email unique constraint is global ? safe for lookup but dangerous for automatic account linking.

## 4. Frontend Build and Dependency Findings

- `package.json`: only `devDependencies.supabase = "^3.3.0"` (Supabase CLI). **No `@supabase/supabase-js` installed.**
- `package-lock.json`: staged (Supabase CLI scaffold). Do not mutate.
- No `vite.config.js/ts/mjs`; no `resources/js` app entrypoint. Frontend is Blade + public static JS/CSS assets loaded via `asset()`.
- Existing JS is plain browser scripts in `public/js` (analysis, csrf-retry, home-upload, confidence-heading, location-precision, street-view-fallback, report-sanitizer, watch-lifecycle, service-worker). JS tests are Node `node --test tests/js/*.cjs`.
- CSRF: meta tag + hidden form `_token`; JS retry uses `/csrf-token` and `X-CSRF-TOKEN` / same-origin credentials.
- CSP (`app/Http/Middleware/ForceCsp.php`): currently allows `script-src 'self' cdnjs/unpkg/jsdelivr 'unsafe-inline'`; `connect-src 'self' {appOrigin} https://unpkg.com`; `img-src * data:`. **Supabase Auth API calls and possible JS module source would be blocked unless CSP is updated in a later implementation phase.**
- CORS (`config/cors.php`): `api/*` only, allowed origins/methods effectively empty/defaulted; not configured for browser calls to Laravel from Supabase domain (not needed for planned server-side verification flow).

## 5. Supabase Configuration Plan (Planning Only)

Known project ref (owner-provided planning input): `luqroqxbszqlhlbqdths`  
Expected project URL: `https://luqroqxbszqlhlbqdths.supabase.co`

**Environment ownership question (owner decision required):** confirm whether this project is dev/staging/production. Do not assume. Local scaffold `supabase/config.toml` has `project_id = "LookForGeo"` (local CLI project) and is unrelated to hosted ref.

### Proposed keys/config (server-side only unless explicitly publishable)
- `services.supabase.url` = `SUPABASE_URL` (e.g. https://luqroqxbszqlhlbqdths.supabase.co)
- `services.supabase.publishable_key` / anon publishable key = `SUPABASE_PUBLISHABLE_KEY` (browser-safe by design; still do not log)
- `services.supabase.auth_callback_path` / redirect allowlist entries (config, not secret)
- **Never in browser:** service_role key, DB password, JWT secret, access/refresh tokens beyond transient in-memory flow.

### OAuth / redirect plan
- Supabase Dashboard (owner action, later): enable Google provider; set Site URL and Redirect URLs.
- Google OAuth callback (to Supabase): `https://luqroqxbszqlhlbqdths.supabase.co/auth/v1/callback` (Supabase-managed provider callback).
- Laravel app callback (browser lands here after Supabase): propose `GET /auth/callback` (or `/auth/supabase/callback`) on app origin; must be allowlisted in Supabase redirect URLs.
- Local dev redirect: `http://127.0.0.1:8000/auth/callback` (and/or localhost variant matching actual dev URL) ? owner to confirm.
- Production redirect: `https://<production-app-origin>/auth/callback` ? owner to confirm exact origin.

### Browser-safe publishable key handling
- Expose only publishable key + Supabase URL to browser via Blade/meta/config endpoint or Vite-less inline config generated server-side from config (never from .env directly in JS source). Do not expose service_role.

## 6. Recommended File-Level Implementation Plan (future, not executed)

Adapt names to existing Laravel conventions:
1. **Migration (new, additive):** `database/migrations/*_add_supabase_user_id_to_users_table.php` ? add nullable unique `supabase_user_id` (string/UUID-compatible) + nullable `auth_provider` metadata only if needed; do not alter existing columns.
2. **Config:** extend `config/services.php` with `supabase` block (url, publishable_key, redirect/callback settings). No secrets committed.
3. **Service:** `app/Services/Auth/SupabaseAuthVerifier.php` ? server-side HTTP GET `{SUPABASE_URL}/auth/v1/user` with `apikey: publishable_key` and `Authorization: Bearer <access_token>`; validates response, rejects non-200/invalid payload; never trusts decoded JWT alone.
4. **Service:** `app/Services/Auth/SupabaseIdentityMapper.php` ? maps verified Supabase user (`sub/uuid`, email, email_confirmed/email_verified metadata) to local User by `supabase_user_id` first; applies explicit linking policy (see section 7); never auto-links by email alone.
5. **Controller:** `app/Http/Controllers/Auth/SupabaseAuthController.php` (or existing controller split) ? endpoints:
   - `GET /auth/redirect/google` (initiates PKCE flow via browser/Supabase JS)
   - `GET /auth/callback` (callback page/handler)
   - `POST /auth/supabase/exchange` (receives access token from browser callback context, CSRF-protected, rate-limited; verifies via SupabaseAuthVerifier; maps/creates local user; logs in via Laravel session; regenerates session)
6. **Routes:** add web routes for redirect/callback/exchange under `web` middleware + throttling; keep existing login/register/logout intact.
7. **Blade:** `resources/views/auth/callback.blade.php` (minimal page to complete PKCE/session handoff safely) and small "Continue with Google" button additions to existing login/register views.
8. **JS module:** `public/js/supabase-auth.js` (or equivalent) loaded only on auth pages; uses Supabase publishable key; performs PKCE sign-in; sends only access token to Laravel exchange endpoint over same-origin POST with CSRF; clears temporary Supabase session after Laravel session established.
9. **User model:** add `supabase_user_id` to fillable only if explicitly needed (prefer controlled assignment in mapper); do not expose tokens.
10. **Middleware/guards:** keep `auth:web` and `auth.any` authoritative. No Supabase token guard for app sessions.
11. **CSP update (implementation phase):** allow Supabase project origin in `connect-src` (and script source only if loading Supabase JS from CDN; prefer self-hosted/pinned asset).
12. **Tests:** feature tests with HTTP fakes for Supabase `/auth/v1/user`.

## 7. Account-Linking and Security Design

### Token/identity trust
- Trust boundary: Laravel backend verifies identity by calling Supabase `GET /auth/v1/user` with user access token + publishable apikey. Do not trust decoded JWT claims alone; do not trust frontend-supplied email/name without server verification.
- Reject if: missing token, Supabase non-200, token expired/invalid, project/user payload malformed, `sub` missing, email missing/unverified when policy requires, or response not from configured Supabase base URL.

### Account linking (safe)
- **Never auto-link by email match.**
- Lookup order: (1) existing user by `supabase_user_id == verified supabase sub` => login. (2) no match => create new local user OR require explicit link flow.
- For existing local email/password account collision (same email, no supabase_user_id): do **not** auto-merge. Require authenticated local user to explicitly link Google after password login, or a verified one-time linking flow with CSRF + fresh auth + email-verified Supabase identity. Owner decision needed for preferred UX.
- If local account exists with same email and is suspended/disabled (no such field exists today): deny login/link.

### Session/auth
- On successful exchange: `Auth::login($user)` / session guard login, regenerate session ID, regenerate CSRF token. Laravel session cookie remains the app session.
- Do not store Supabase access/refresh tokens in DB or long-lived server session. Clear browser Supabase session after exchange where possible.
- Logout: keep existing Laravel logout (invalidate session, regenerate token, delete Sanctum current token for API). Also clear any local Supabase browser session on logout page/JS.
- Existing Sanctum token auth for mobile/API remains unchanged.

### Security controls
- PKCE: use Supabase OAuth PKCE flow; no implicit flow.
- CSRF: exchange endpoint is POST under web middleware with CSRF token.
- Rate limiting: throttle redirect/exchange endpoints (separate limiter).
- Callback errors: handle `error`, `error_code`, `error_description` query params safely (no reflection into HTML without escaping; generic user message).
- Open redirect prevention: only allow post-login redirects to local relative paths or allowlisted app origins.
- Email verification: require Supabase identity `email_confirmed_at` / verified signal before creating/linking/login as verified; if unverified, deny and show safe message (no auto-login). Local `email_verified_at` may be set only when Supabase confirms verification.
- Suspension/roles: never grant admin/role from Google metadata/Supabase claims. No roles exist now; keep it that way.
- Logging: log user id, supabase sub (if safe), request id, outcome; never log tokens, secrets, or full OAuth payloads.
- Supabase outage: fail closed with user-friendly error; do not fallback to trusting client data.

## 8. Exact Migration Proposal (not created)

Proposed new migration only (additive):
- `add_supabase_user_id_to_users_table`
  - `$table->string('supabase_user_id', 64)->nullable()->unique()->after('id');` (UUID string-compatible)
  - optionally `$table->string('auth_provider', 32)->nullable()->after('supabase_user_id');` (only if needed; default null)
  - optionally `$table->timestamp('supabase_linked_at')->nullable();`

Do **not** in first migration:
- make `password` nullable (would break existing password login assumptions; requires separate design for OAuth-only users)
- auto-fill existing rows
- remove unique email
- change primary key type

Password-nullable decision: if Google-only users are allowed, use a random unusable hashed password or a dedicated nullable-password migration after product decision; safer first step is random unusable hash for OAuth-created users.

## 9. Dependency Impact

- Required later: `@supabase/supabase-js` (browser) ? **not installed**. Exact version to pin at implementation time after compatibility check; report only, do not install now.
- No Composer package required for basic server-side verification (Laravel HTTP client/Guzzle already present).
- Optional (not recommended now): Socialite providers not needed because Supabase handles Google OAuth.
- CSP must be updated to allow Supabase project URL in connect-src.
- No lockfile/package.json changes made.

## 10. Test Strategy (future implementation)

Use Laravel HTTP fakes and isolated test DB (RefreshDatabase/transactions per existing test setup); never call real Supabase/DB services.

Cases:
1. Successful Google callback/exchange with verified Supabase user => local session created, session regenerated.
2. New Supabase identity (no local mapping) => user created with safe defaults; no admin role; password not usable.
3. Existing supabase_user_id mapping => existing user logged in.
4. Invalid access token / Supabase 401 => rejected, no session.
5. Expired token => rejected.
6. Cross-project/malformed user payload (wrong/missing sub/email) => rejected.
7. Email collision with existing local account (no supabase_user_id) => no auto-link; safe error/link-flow required.
8. Unverified Supabase email => denied.
9. Duplicate exchange/replay => idempotent or safely rejected; no duplicate users.
10. CSRF missing/invalid on exchange POST => 419.
11. Rate limit exceeded => 429.
12. Supabase timeout/5xx/network failure => fail closed, user-safe message.
13. Logout clears Laravel session and subsequent protected request unauthorized.
14. Existing password login/register/logout still work unchanged.
15. Existing Sanctum API login/logout still work unchanged.

## 11. Outstanding Owner Decisions

- Confirm environment ownership of Supabase project `luqroqxbszqlhlbqdths` (dev/staging/prod?) and which local/prod app URLs are allowed redirect URLs.
- Decide account-linking policy for existing email/password users when Google returns same verified email.
- Decide whether OAuth-only users are allowed (affects password-nullable/random-password strategy).
- Decide whether email verification is required before local session login.
- Confirm Google OAuth consent/app configuration is managed outside this repo.
- Confirm CSP/connect-src policy for Supabase endpoint in production.
- Confirm no Supabase dashboard/config changes are made without explicit approval.

## 12. Status

| Area | Status |
|---|---|
| Repository preservation evidence | PASS |
| Existing auth architecture audit | PASS |
| Users/DB design audit (source-only) | PASS |
| Frontend/dependency audit | PASS |
| Supabase config plan | PARTIAL (planning only; dashboard/env ownership unconfirmed) |
| Laravel architecture proposal | PASS (design only) |
| Security design | PASS (design only) |
| Migration proposal | PASS (proposal only; not created/applied) |
| Test strategy | PASS (plan only) |
| Implementation/code changes | NOT STARTED (intentionally) |
| DB/Supabase dashboard/prod contact | NOT PERFORMED |

**Overall AUTH-0:** PASS as a read-only audit/planning deliverable; implementation blocked pending owner decisions and explicit implementation phase authorization.
