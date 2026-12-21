# Release Readiness — LookForGeo / TraceGeo

**Assessment date:** 2026-12-19  
**Assessment basis:** repository state after Task 1B strict result validation and Workstream B read-only database/Supabase assessment; no production/staging contact, no live provider calls, no real-photo evaluation run, no database modification/migration.

## 1. Verdict

**NOT RELEASE-READY.**

Task 1A-01 retired the legacy fabricated-geography endpoint, and Task 1B now enforces a canonical strict AI result contract with fail-closed primary/escalation/fallback validation and new tests. Automated PHP/JS/static checks are green. However, multiple P0 correctness, privacy, security, and evaluation blockers remain open, and the real-photo evaluation dataset is still absent. Do not make production accuracy, calibration, "confirmed/verified", or migration-readiness claims yet.

## 2. Verified build and test evidence

| Gate | Result |
|---|---|
| Focused Task 1B tests | **OK (50 tests, 124 assertions)** |
| PHPUnit (non-slow) | **OK (361 tests, 1617 assertions)**; PHP 8.5.12 |
| JavaScript syntax + Node tests | **20 passed, 0 failed** |
| PHPStan | **`[OK] No errors`**, exit 0 |
| Whitespace check | `git diff --check` and `git diff --cached --check` clean |
| Legacy simulation removal | No `LandmarkRecognitionService` / `getSimulatedResponse` / hardcoded Cambridge / `CONFIRMED TARGET!` in production code |
| Legacy endpoint contract | Auth required (`401` anonymous); authenticated callers get `410` with `success: false`, `error: endpoint_retired`; no HTTP provider call, queued job, storage write, or analysis row |
| Canonical validation | `app/Services/Gemini/GeminiResultSchema.php` shared by `GeminiClient` schema generation and `GeminiResultValidator`; strict confidence/coordinate/candidate rules; invalid primary/escalation/fallback results fail closed before enrichment/geocoding and never complete a job |
| Supabase/database assessment | Read-only audit/plan/scaffold-boundary docs added (`docs/SUPABASE_DATABASE_AUDIT.md`, `docs/SUPABASE_MIGRATION_PLAN.md`, `supabase/README.md`); **no database modified or migrated** |

A transient Windows test-filesystem error occurred once in an existing `UploadCacheTest` during an earlier full run (`Storage::fake` cleanup); it passed alone and in subsequent full runs. It is recorded in `docs/IMPLEMENTATION_LOG.md` for monitoring, not hidden.

## 3. Open P0/P1 gates

| ID | Status | Evidence / required gate |
|---|---|---|
| P0-01 | **Resolved** | Legacy `/api/identify` retired with 410; simulation service deleted; regression test `tests/Feature/LegacyIdentifyRetirementTest.php` |
| P0-02 | **Resolved in working tree** | Canonical `GeminiResultSchema` + strict `GeminiResultValidator`; paired/range/finite coordinates, `(0,0)` rejection, integer `0..100` confidence/probability, strict candidate list/object rules; primary/escalation/fallback fail-closed tests (`GeminiResultValidatorTest`, `GeminiResultSchemaTest`, `ResultValidationFailureTest`, `GeminiEscalationTest`, `AiFallbackTest`) |
| P0-03 | **Open** | Hand-weighted confidence labeled `calibrated-signals`; UI/export use `CONFIRMED LOCATION EVIDENCE`/`Verified Landmark` without calibration (`ConfidenceCalculator.php:175`; `public/js/confidence-heading.js:21-29`; `public/js/analysis.js:2049-2081`) |
| P0-04 | **Open** | Untrusted model output reaches `innerHTML` unescaped (`public/js/analysis.js:1548-1564,1122,1656`); CSP allows `script-src ... 'unsafe-inline'` (`ForceCsp.php:17-21`) |
| P0-05 | **Open** | EXIF GPS/metadata concatenated into prompt (`GeminiPrompt.php:128-150`) despite `docs/PRIVACY.md:9-13` saying GPS is not sent; add instruction-boundary/untrusted-input handling and decide/document data policy |
| P0-06 | **Open** | DB cross-reference uses ungrouped `LIKE`/`orWhere` and overwrites location from first row (`GeminiResultEnhancer.php:222-246`); coordinate averaging can self-corroborate (`:258-300`); PostgreSQL `LIKE` is case-sensitive vs SQLite (not fixed by host migration) |
| P0-07 | **Open** | No real-photo labeled dataset (`tests/eval/ground_truth_real.csv:1` header-only); mock mode feeds labels as predictions (`GeoEval.php:86-118`); no ECE/Brier/reliability/coverage metrics (`:298-312`) |
| P0-08 | **Open** | Local uploads stored on `public` disk but delete checks `public_uploads` (`AnalysisController.php:170,448-450`; `filesystems.php:17-33`); dispatch failure can orphan files (`:238-252`) |
| P0-09 | **Partially mitigated / Open** | Legacy `/api/identify` bypass removed, but retry bypass remains (`AnalysisController.php:478-533`) and guard is non-atomic/cache-backed (`AnalysisCostGuard.php:23-60`) |
| P1-01 | **Open** | Cost-guard atomicity/durability and fail-closed behavior (`AnalysisCostGuard.php:23-60`) |
| P1-02 | **Resolved by retirement** | Legacy synchronous/`set_time_limit` path removed |
| P1-03 | **Resolved by retirement** | Raw legacy exception response removed |
| P1-04 | **Partially mitigated / Open** | Strict validator now rejects malformed fallback output fail-closed before enrichment (`AiFallbackTest`); OpenAI-compatible request still lacks a Gemini-style structured response-schema contract (`GeminiClient.php` fallback section; disabled by default) |
| P1-05 | **Open** | Reaper only on status poll (`AnalysisController.php:294-308`), no scheduler wiring found (`routes/console.php`), no 90-day purge/account-erasure implementation evidence |
| P1-06 | **Open** | CSP hardening beyond P0-04 (`ForceCsp.php:15-22`) |
| P2-01 | **Open / owner decision** | Staged Supabase/npm files preserved untouched; audit/plan/README added documenting ownership boundary; no migration authorized |
| P2-02 | **Open** | Local `main` behind `origin/main` by 3 commits (`composer.lock` diff only); reconcile deliberately without losing staged/uncommitted work |
| P2-03 | **Partially addressed** | README updated for retired endpoint; remaining privacy/calibration/cost-estimate doc drift persists |

## 4. Database / Supabase assessment status

- Local runtime is SQLite (`database/database.sqlite`, 13 migrations applied, 10 tables); production `render.yaml` is wired to PostgreSQL (`DB_CONNECTION=pgsql`, secret `DATABASE_URL`) with database cache/session/queue tables. No production database was contacted or examined.
- Existing migrations/app queries are structurally portable to PostgreSQL; CI defines Postgres 16 upgrade/full-suite/health jobs, but these were not run locally and not executed for this uncommitted working tree.
- Workstream B docs: `docs/SUPABASE_DATABASE_AUDIT.md`, `docs/SUPABASE_MIGRATION_PLAN.md`, `supabase/README.md`.
- **Not approved / not started:** Supabase migration or cutover. Keep Laravel `database/migrations` as the single schema source. Before any real Supabase project is used: lock down PostgREST `public` exposure/RLS and grants, require TLS with a valid PostgreSQL SSL mode (`sslmode=require`, or stricter `verify-ca`/`verify-full`; never `require+`), choose direct/session vs validated pooler connection, validate PG 17 compatibility, confirm backup/rollback ownership, and address non-idempotent seeding + destructive `dropIfExists` risk.
- **No database was modified, migrated, seeded, reset, or dropped.**

## 5. Unverified / external blockers

- No licensed privacy-safe real-photo evaluation set exists in-repo; real-world accuracy, abstention, false-positive rate, and confidence calibration are unmeasured.
- No live Gemini/fallback/OSM/Cloudinary/Wikipedia/Wikidata/weather evaluation or cost/latency benchmark was run.
- No browser end-to-end verification, staging deployment, queue-worker/scheduler runtime check, PostgreSQL/Supabase staging validation, or production smoke test was run.
- Staged Supabase/npm scaffold ownership remains unresolved; do not silently commit/delete/adopt it.

## 6. Next required work packages

1. **Task 1B — Completed in working tree (uncommitted):** canonical validation contract, fail-closed primary/escalation/fallback behavior, regression tests. Requires owner review/commit decision.
2. **Task 1C — Geographic integrity:** remove ambiguous DB overwrites/self-corroborating coordinate averaging; handle conflicts and `LIKE` semantics deliberately.
3. **Task 1D — Security/privacy/privacy-adjacent fixes:** escape untrusted HTML sinks, harden CSP, resolve EXIF prompt/privacy contradiction, align upload storage/deletion, enforce atomic cost guard everywhere.
4. **Task 1E — Honest evidence presentation:** replace calibrated/confirmed/verified claims with accurate evidence/confidence terminology and make export reflect `low_confidence`/`coordinates_missing`.
5. **Task 1F — Integration/evaluation:** licensed real-photo evaluation set, ECE/Brier/coverage/abstention protocol, full regression/integration and browser/staging smoke verification; separately, if desired, execute approved Supabase staging validation/cutover plan.

**Release decision:** Hold. Re-run this readiness checklist after Tasks 1C-1F and real-photo evaluation evidence are complete, and after any approved database migration has passed staging validation.
