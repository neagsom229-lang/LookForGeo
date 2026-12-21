# Phase 2.5.3 Verification Report

Date: 2026-04-20
Scope: Final small correctness corrections before browser QA. No redesign, no backend/DB/schema changes, no dependency/lockfile changes, no commit/push/stage/unstage.

## 1. Repository Preservation / Hash Reconciliation

- Branch/HEAD: `main...origin/main [behind 3]`, `e483cde`.
- Staged files only: `package.json`, `package-lock.json`, `supabase/.gitignore`, `supabase/config.toml` (unchanged).
- Working-tree SHA-256 == staged-index SHA-256 for all 4 (verified via `git show :file` content hash vs working file hash):
  - `package.json` = `fffd9c3dfae002ff6a055385d99a227f61782aa9c77902e958142ba71d736b36`
  - `package-lock.json` = `19725c11fdc1cdeeb2e93bbb2705ef5ef3eb04bcd3cecb6bf7eb4ea17866e1ac`
  - `supabase/.gitignore` = `507699eb91144818edf61d3a079212cacf31d8db520eae428e3b48fcf0d6919c`
  - `supabase/config.toml` = `441f339375940f22e308a60715241c2fe1d3ca73f0c6a6f08d4180dc69ee2b0c`
- No content/hash discrepancy. Prior apparent mismatch was reporting-format only (git blob hash vs SHA-256).

## 2. (0,0) Coordinate Rule ? Corrected/Justified

**Decision (explicit, contract-based):** `(0,0)` is rejected as a **missing/placeholder sentinel** because the backend contract already defines it that way (`GeminiResultValidator` rejects `coordinates(sentinel)` when lat==0 and lng==0). This is not a generic geographic-range rejection.

**What is accepted:** real coordinates on equator/prime meridian are accepted, including `(0, x)`, `(x, 0)`, `(-0.0, x)` (numeric zero), as long as finite and within lat/lng ranges.

**What is rejected:** null/undefined/empty/boolean/non-number-non-string/NaN/Infinity/out-of-range, and the explicit `(0,0)` sentinel pair.

**Code changes:**
- `public/js/report-sanitizer.js`: added `isFiniteLatLng()` (pure geographic range + type check) and kept `isValidCoord()` as app-contract check (`isFiniteLatLng && !(0,0)`) with explicit comment.
- `public/js/analysis.js`: same explicit contract comment; added boolean/type guards to match module.

**Tests added:**
- `isFiniteLatLng(0,0)` true (geographically finite) but `isValidCoord(0,0)` false (app sentinel).
- `isValidCoord(0,2.2945)` true, `isValidCoord(48.8584,0)` true, `(-0.0,2.2945)` true.
- `(null,2)`, `('',2)`, booleans, objects/arrays, NaN, out-of-range rejected.
- `formatCoords(0,2.2945)` and `formatCoords(48.8584,0)` format correctly; `formatCoords(0,0)` => unavailable.
- Existing `buildReportText` test still confirms `(0,0)` renders as unavailable per app contract.

## 3. Home-Page Image URL Policy (tightened)

`resources/views/home.blade.php` `safeImageUrl()` now:
- rejects non-strings, empty, overlong (>2048), protocol-relative (`//`), URLs with credentials.
- parses with `new URL(raw, window.location.origin)`.
- allows same-origin URLs only when origin matches `window.location.origin` and protocol is `http:` or `https:`.
- allows external absolute URLs only when protocol is `https:` (no hardcoded host allowlist; backend may return S3/storage HTTPS URLs).
- rejects `javascript:`, `data:`, `blob:`, `file:`, and other schemes.
- image rendering uses DOM APIs + `img.referrerPolicy = 'no-referrer'`.

Residual: no host allowlist for external HTTPS images (would require confirmed storage-origin contract). This is safer than before but not a complete external-resource policy.

## 4. Sanitizer Fallback Parity

- Primary path: `exportReport()` uses `ReportSanitizer.buildReportText()` when module is loaded; analysis page loads module before analysis.js.
- Fallback remains defensive only for broken script-load order; it contains aligned critical rules (Unicode separator normalization, control-char stripping, max-length truncation, boolean/non-number confidence rejection, finite 0..100 range, fake-heading neutralization).
- Static parity markers test added in `tests/js/report-sanitizer.test.cjs` (checks fallback source still contains key guards/normalization). This is not full behavioral parity execution of fallback code; module path is the tested primary path.

## 5. Same-ID / New-Session Stale-Response Protection

- Already fixed in 2.5.2: monotonic `watchSessionId` incremented on `startAnalysis()`; poll captures requested session id; `canApplyPollResponse(state, currentAnalysisId, requestedId, currentSession, requestedSession)` requires matching session token.
- JS tests cover: stale after STOPPED/COMPLETED/FAILED/IDLE, old ID rejected, same ID but stale session token rejected, same ID+session accepted only while WATCHING.
- `pollStatus()` checks guard on entry, on success, before scheduling next poll, and on catch. Timer callback re-enters `pollStatus()` which re-checks guard.
- Still NOT a real browser/network async integration test.

## 6. JS Test Breakdown (composer js:check)

Total: **40 tests, 0 fail**.

| Test file | Tests |
|---|---:|
| `tests/js/csrf-retry.test.cjs` | 4 |
| `tests/js/home-upload.test.cjs` | 3 |
| `tests/js/confidence-heading.test.cjs` | 5 |
| `tests/js/location-precision.test.cjs` | 2 |
| `tests/js/street-view-fallback.test.cjs` | 3 |
| `tests/js/report-sanitizer.test.cjs` | 12 |
| `tests/js/watch-lifecycle.test.cjs` | 7 |
| `tests/js/service-worker.test.cjs` | 1 |
| `tests/js/analysis-perf.test.cjs` | 2 |

## 7. PHPStan Diagnosis (unchanged)

- Command: `vendor\bin\phpstan analyse --no-progress --memory-limit=1G`
- Result: **BLOCKED** before analysis.
- Error: `Undefined constant "Larastan\Larastan\LARAVEL_VERSION"` in `vendor/larastan/larastan/src/LarastanStubFilesExtension.php:49`.
- Installed: `larastan/larastan v3.15.0`, `phpstan/phpstan 2.3.7`, `laravel/framework v12.73.0`.
- Cause: Larastan bootstrap defines global `LARAVEL_VERSION` only after successful app bootstrap; extension reads it unqualified from namespace. Constant is missing => bootstrap did not complete/define it in this environment. Not caused by JS/view changes. No dependency/lockfile changes.

## 8. Full Regression Results (after final 2.5.3 changes)

1. `composer js:check` ? PASS (39 tests, 0 fail).
2. `vendor\bin\phpunit --no-coverage tests/Feature/ExportReportTrustTest.php tests/Feature/ConfidenceHeadingUiTest.php tests/Feature/ProductPolishTest.php` ? PASS (14 tests, 76 assertions) (last focused run before final JS-only coord hardening; no PHP files changed after).
3. `vendor\bin\phpunit --exclude-group=slow` ? PASS (368 tests, 1670 assertions).
4. `vendor\bin\phpstan analyse --no-progress --memory-limit=1G` ? BLOCKED (Larastan LARAVEL_VERSION bootstrap constant).
5. `git diff --check` ? PARTIAL (only warning: `public/js/analysis.js` CRLF will be replaced by LF on next Git touch).
6. `git diff --cached --check` ? PASS.

## 9. Outstanding Browser / Accessibility Limitations

- No real browser test executed. No screenshots.
- No real-network stale-response race test.
- Home grid DOM/URL policy not browser-verified.
- Accessibility/responsive behavior not runtime-verified.

## 10. Status

- Repository preservation/hash reconciliation: **PASS**.
- (0,0) sentinel rule: **PASS (explicitly justified, contract-consistent; real (0,x)/(x,0) accepted)**.
- Sanitizer runtime integration: **PASS**.
- Fallback parity: **PARTIAL** (critical guards aligned + static markers; not full behavioral dual-path execution).
- Watch lifecycle / same-ID session guard: **PASS** (code-level/unit-tested).
- Home image URL policy: **PARTIAL** (same-origin parsed + https-only external + no credentials + no-referrer; no host allowlist).
- PHPStan: **BLOCKED**.
- Full PHPUnit/js:check: **PASS**.
- Browser/accessibility QA: **NOT VERIFIED**.
- Release readiness: **NOT RELEASE-READY / NO-GO**.
