# Phase 2.3 Corrections

Date: 2026-12-19
Scope: Targeted trust/safety corrections only. No redesign, no backend/AI/auth/DB/Supabase changes.

## 1. Export report trust semantics
- File: `public/js/analysis.js` (`exportReport()`)
- Removed misleading claims: `Verified Landmark`, `EVIDENCE CHAIN` framing, `HIGH/MEDIUM/LOW` confidence tier, and missing-confidence defaulting to `0%`.
- Export now states: "AI-generated location hypothesis" / "not independently verified"; evidence score is shown as `heuristic evidence score; not calibrated identification probability`; missing/invalid score => `Unavailable`.
- Coordinates use `Unavailable` when missing/invalid; malformed values are normalized/guarded (non-object data, non-string fields, non-array tags).
- Image source no longer exports full signed URL/query params; report uses neutral source note.
- Filename sanitized (`[^a-zA-Z0-9._-]`, length-limited) and Blob URL revoked after download.
- Test: `tests/Feature/ExportReportTrustTest.php`.

## 2. Cancellation behavior (before/after)
- Before: Escape cleared frontend timers/session and showed `Analysis cancelled` (mojibake in source), implying backend cancellation.
- After: Escape only acts when actively watching (`pollTimer`/`elapsedInterval`/`currentAnalysisId`), ignores input/contenteditable targets, clears local polling/session UI only, and shows: `Stopped watching this analysis. Any server-side processing may continue.` Status dot set to neutral.
- Backend: no cancel route/controller/job-cancel mechanism found in inspected routes; no backend cancellation added (per constraint). No DB/queue architecture change.
- Test: `tests/Feature/ExportReportTrustTest.php`.

## 3. Street View privacy
- File: `public/js/analysis.js`
- Kept fixed HTTPS Google Maps endpoints; URL construction uses `URL` + `URLSearchParams`; finite/range coordinate validation added.
- Iframe: `title="Street View panorama"`, `loading="lazy"`, `referrerpolicy="strict-origin-when-cross-origin"` (preferred), `allow="fullscreen"` (minimum needed).
- External open uses `window.open(fullUrl, '_blank', 'noopener,noreferrer')`.
- API key remains client-side embed key (existing design); restriction to Maps Embed API + allowed HTTP referrers must be enforced in Google Cloud console (not verifiable here). No server-side credentials exposed.

## 4. Encoding findings
- Source file `public/js/analysis.js` contains mojibake sequences (e.g. `ΓÇö`, `ΓåÆ`, `ΓÜá∩╕Å`, `≡ƒôä`) in comments/strings - source-level encoding corruption, not only PowerShell display.
- Did not mass-replace. Fixed touched user-facing strings (export toast, cancel toast/status text, showError/retry/waiting messages, init debug/status text) to ASCII-safe text.
- `git diff --check` reports CRLF/LF warning for `public/js/analysis.js` only; no whitespace/conflict-marker errors.

## 5. Random initial map behavior
- Random `GLOBAL_WAYPOINTS` selection remains a loading-animation starting point only; no result/candidate is derived from it.
- Status text changed from `Initializing OSINT Engine...` to `Initializing map view...` to avoid implying identified location.

## 6. Exact source references
- `public/js/analysis.js`: `exportReport()` (trust-safe report), Escape handler (stop-watching semantics), Street View URL/iframe/referrer/noopener, random-map status text, mojibake UI-string fixes.
- `tests/Feature/ExportReportTrustTest.php`: static regression checks.
- `tests/Feature/ConfidenceHeadingUiTest.php`: updated to neutral labels (existing intent preserved).
- `resources/views/history.blade.php`: "Start Analysis" CTA casing preserved for existing test.
- `docs/UXUI_PHASE_2_1_QA_REPORT.md`: Phase 2.2 addendum updated by this pass.

## 7. Test outcomes
- `composer js:check` — PASS (20 passed, 0 failed).
- `vendor\bin\phpunit tests/Feature/ExportReportTrustTest.php tests/Feature/ConfidenceHeadingUiTest.php tests/Feature/ProductPolishTest.php` — PASS (11 tests, 56 assertions).
- `vendor\bin\phpunit --exclude-group=slow` — PASS (365 tests, 1650 assertions).
- `git diff --check` — CRLF/LF warning for `public/js/analysis.js` only; no whitespace/conflict errors.
- `git diff --cached --check` — clean.
- PHPStan — BLOCKED (Larastan bootstrap): `Undefined constant "Larastan\Larastan\LARAVEL_VERSION"` in `vendor/larastan/larastan/src/LarastanStubFilesExtension.php:49` before analysis.

## 8. Remaining browser/accessibility limitations
- No real browser responsive screenshots/viewport verification (no Playwright/Dusk; no safe automated browser run performed). Required 375/768/1440 screenshots not captured.
- Runtime accessibility (keyboard trap/dialog behavior, SR announcements, measured contrast) not browser-verified.
- Home Blade still has escaped-template `innerHTML` grid rendering; docs still has static `onclick` attributes.
- CSP unsafe-inline remains (pre-existing).

## 9. Git state before/after
- Before: `main` @ `e483cde5a7c12253558780f1aa66d95af7a9f9b2`, behind `origin/main` by 3; staged 4 files unchanged.
- After: same branch/HEAD/behind count; same 4 staged files unchanged. This pass modified `public/js/analysis.js`, `tests/Feature/ConfidenceHeadingUiTest.php`, `resources/views/history.blade.php`, added `tests/Feature/ExportReportTrustTest.php`, updated docs.

## 10. Confirmation
- No backend logic, AI scoring, authentication, database schema, or Supabase integration changed.
- No database modified. No secrets/credential files read. No commit/stage/push/deploy.
