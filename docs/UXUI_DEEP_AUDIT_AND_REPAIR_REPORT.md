# TraceGeo UX/UI, Workflow, Automation & Frontend Engineering Audit and Repair Report

Date: 2026-03-17 (local workspace)
Branch: `fix/analysis-ux-csp`
Workspace: `D:\Project\from Github\Trace_Geo\LookForGeo`

## 1. Scope and constraints

This pass inspected the existing TraceGeo Laravel application and applied targeted fixes in the existing codebase. No git reset/checkout/commit/push was performed. Existing uncommitted user work was left untouched:

- `M app/Http/Controllers/SupabaseAuthController.php` (pre-existing, not modified by this pass)

The goal was to fix the real causes behind the reported CSP image blocking, misleading analysis animation/workflow, and related UX/performance issues while preserving the existing Laravel architecture, auth, routes, and data contracts.

## 2. Original problems (observed / confirmed from code)

### A. CSP blocked required images
- Browser symptom reported: `Loading the image ... violates Content Security Policy directive: img-src ...`
- Confirmed causes in code:
  - `public/js/analysis.js` loads Esri tiles from `https://server.arcgisonline.com/...` (`DARK_TILE`, `SAT_URL`) but `app/Http/Middleware/ForceCsp.php` did not allow `server.arcgisonline.com` in `img-src` or `connect-src`.
  - `public/js/analysis.js` loads Three.js planet textures from `https://cdn.jsdelivr.net/gh/mrdoob/three.js@...` but `img-src` did not allow `https://cdn.jsdelivr.net`.
  - Leaflet/other static assets can load from `unpkg.com`; `img-src` did not allow `https://unpkg.com`.

### B. Analysis workflow/animation was misleading
- Confirmed in `public/js/analysis.js`:
  - A fake "storyboard" exploration sequence randomly selected global cities (`GLOBAL_WAYPOINTS`) and animated the map/globe to them.
  - UI text claimed `SCANNING ...` / `PROBING ...` / `Target acquired` / `Location candidate` for random/non-backend locations.
  - Console logs emitted: `TraceGeo loaded: storyboard-accurate sequence active`, `Flat map / 3D globe alternation enabled`.
  - Processing started fake exploration once progress > 8, regardless of real backend location.
  - Status text and progress labels were partly hardcoded/mismatched with backend stage labels.
  - Idle init booted heavy 3D starfield/globe work even when no analysis was active.

### C. UX/performance risks
- Heavy Three.js scene initialized on idle page load.
- Garbled user-visible strings (mojibake) in toasts/errors (e.g. copied coordinates / retry / queue hint).
- Result map markers/circles could accumulate across renders.
- Starting a new analysis did not clear previous stored result payload.
- 3D globe initialization had no graceful fallback for WebGL/renderer failures.

## 3. Root-cause analysis

| Problem | Root cause | Evidence |
|---|---|---|
| Esri map/satellite tiles blocked | CSP `img-src`/`connect-src` missing `https://server.arcgisonline.com` | `ForceCsp.php` CSP lists; `analysis.js` uses `server.arcgisonline.com` for `DARK_TILE`/`SAT_URL` |
| Globe textures blocked | CSP `img-src` missing `https://cdn.jsdelivr.net` | `analysis.js` loads textures from `cdn.jsdelivr.net` via `THREE.TextureLoader` |
| Potential Leaflet asset block | CSP `img-src` missing `https://unpkg.com` | Leaflet CSS/JS from unpkg; marker assets may be requested from unpkg |
| Fake scanning locations | `runExplorationSequence()` iterated random `GLOBAL_WAYPOINTS`, called `flyEarthTo`/`addProbeMarker` and set scanning/probing labels | `analysis.js` sequence and trigger (`progress > 8 && !isExploring`) |
| Misleading progress copy | Hardcoded labels (`Bayesian evidence fusion`, `Pinpointing location`, `Engine TraceGeo AI`) and fake status strings | `updateProgressCard()`, `renderSub()`, `analysis.blade.php` |
| Stale/old state risk | `clearSession()` removed stored result but completion stored then cleared it; start did not explicitly clear previous result | `clearSession()` / `startAnalysis()` |
| Result map duplication | New marker/circle appended without removing previous non-tile layers | `renderResultMap()` |
| WebGL fragility | `buildEarthScene()`/`startResultGlobe()` had no try/catch fallback | `startResultGlobe()` |
| Idle performance cost | DOMContentLoaded idle path initialized starfield + globe mode | `DOMContentLoaded` handler |

## 4. Changes implemented

### 4.1 CSP fix (minimal, explicit)
**File:** `app/Http/Middleware/ForceCsp.php`
- Added `https://server.arcgisonline.com` to `connect-src`.
- Added `https://server.arcgisonline.com`, `https://cdn.jsdelivr.net`, and `https://unpkg.com` to `img-src`.
- Did **not** add wildcards, `https:` blanket allow, or `unsafe-eval`.
- Kept existing CSP structure and other directives intact.

Why this is safe/minimal:
- Only the specific origins required by existing map tiles, Three.js textures, and Leaflet assets were added.
- Script/style/font restrictions were not loosened.

### 4.2 Analysis workflow made truthful
**File:** `public/js/analysis.js`
- Removed fake random city scanning/probing behavior. `runExplorationSequence()` is now a no-op (kept only as harmless stub) and no random waypoint scanning is started.
- Removed random start location selection for analysis; map initializes to neutral world view (`[20,0], zoom 2`).
- Polling now updates the visible status from real backend `stage_label` and progress.
- Progress card labels now prefer backend `stage_label`; fallback labels aligned to real backend stages (`Uploaded`, `Reading uploaded image`, `Running visual analysis`, `Running confidence checks`, `Locating result`).
- Progress UI is monotonic (does not move backward visually).
- Removed misleading console messages (`storyboard-accurate sequence active`, `Flat map / 3D globe alternation enabled`).
- Replaced garbled/misleading user-visible toasts/errors with clear text.
- Completion transition now shows real completion state and reveals the real validated coordinates only when valid; missing coordinates show an explicit "coordinates unavailable/missing" message.
- Post-completion reveal guard uses completion session token/state to avoid stale timer actions.
- Start of analysis now clears previous stored result payload (`analysisResult`) to avoid stale result carry-over.
- `clearSession()` no longer deletes `analysisResult` unexpectedly during normal completion handling; start/reupload control result lifecycle explicitly.
- Idle path no longer boots the 3D starfield; it initializes a lightweight flat map with honest "Ready for image analysis" status.
- Added WebGL failure fallback for result globe (`startResultGlobe` returns safe failure and falls back to 2D map view).
- Cleared previous result map markers/circles before rendering a new result (tiles preserved).
- Kept existing polling backoff/AI-wait handling, retry flow, ESC stop-watching behavior, and session ownership guards.

### 4.3 Analysis UI copy/layout fixes
**File:** `resources/views/analysis.blade.php`
- Updated progress card to reflect real backend-driven status (`ANALYSIS STATUS`, neutral headline/subtext).
- Renamed step labels to match backend stages (`Upload`, `Read image`, `AI analysis`, `Validation`, `Result`).
- Changed initial nav/status copy from "OSINT Engine/Initializing OSINT Engine" to neutral ready/preparing states.
- Added `aria-live="polite"` to progress card and `aria-label` for stage list.

### 4.4 Small visual/performance CSS tweak
**File:** `public/css/analysis.css`
- Hid empty `.pc-scanning` placeholder.
- Improved progress headline wrapping.
- Added small-screen positioning rules for progress card/status bar.

### 4.5 Home page polish
**File:** `resources/views/home.blade.php`
- Fixed garbled HTML title to: `TraceGeo - Locate a Photo's Origin`.

## 5. Files modified

- `app/Http/Middleware/ForceCsp.php`
- `public/js/analysis.js`
- `resources/views/analysis.blade.php`
- `public/css/analysis.css`
- `resources/views/home.blade.php`
- `docs/UXUI_DEEP_AUDIT_AND_REPAIR_REPORT.md` (this report)

Pre-existing uncommitted file not touched:
- `app/Http/Controllers/SupabaseAuthController.php`

## 6. Security considerations

- CSP was tightened/extended only with explicit required origins; no wildcard `*` sources were added.
- No `unsafe-eval` was introduced.
- No secrets/credentials were hardcoded.
- Existing auth/ownership checks in controllers/routes were not removed.
- User-facing error handling remains generic where appropriate; backend sanitization paths were preserved.
- Frontend still avoids rendering untrusted HTML (text/DOM APIs used in fixed paths).

## 7. Performance considerations

- Removed idle 3D starfield initialization (reduces startup work on analysis page when no analysis is active).
- Kept existing requestAnimationFrame frame cap (~30fps) for globe animations.
- Avoided fake scanning loops/network-like animation churn.
- Kept polling backoff (`nextPollDelay`) and AI-wait slowdown behavior.
- Did not introduce new dependencies.

## 8. Automated tests / checks run

### JS syntax checks
- `node --check public/js/analysis.js` ✅
- `node --check public/js/watch-lifecycle.js` ✅
- `node --check public/js/report-sanitizer.js` ✅

### JS tests (existing)
- `node tests/js/watch-lifecycle.test.cjs` ✅ (7 passed)
- `node tests/js/report-sanitizer.test.cjs` ✅ (13 passed)
- `node tests/js/analysis-perf.test.cjs` ✅ (2 passed)
- `node tests/js/service-worker.test.cjs` ✅ (1 passed)
- `node tests/js/location-precision.test.cjs` ✅ (2 passed)
- `node tests/js/confidence-heading.test.cjs` ✅ (5 passed)
- `node tests/js/csrf-retry.test.cjs` ✅ (pass)
- `node tests/js/home-upload.test.cjs` ✅ (pass)
- `node tests/js/street-view-fallback.test.cjs` ✅ (pass)

### PHP tests (focused)
- `php artisan test --filter=CspTest` ✅ (2 passed, 5 assertions)
- `php artisan test --filter=ConfidenceHeadingUiTest` ✅ (4 passed, 16 assertions)
- `php artisan test --filter=CoordinatesMissingUiTest` ✅ (1 passed, 8 assertions)
- `php artisan test --filter=ExportReportTrustTest` ✅ (6 passed, 45 assertions)
- `php artisan test --filter=AnalysisRetryTest` ✅ (3 passed, 12 assertions)

## 9. Browser / manual QA status

- No Playwright/Cypress browser automation config was found in the repo.
- I did **not** claim a browser E2E pass because I could not execute a real browser automation suite in this environment.
- Recommended manual browser verification (still required for full acceptance):
  1. Open `/` and verify no CSP image errors in console.
  2. Upload a real image and confirm progress labels match backend status (`Uploaded` -> `Reading uploaded image` -> `Running visual analysis`/`Waiting for AI service` -> `Running confidence checks` -> `Locate`).
  3. Confirm no random city scanning/probing appears.
  4. Confirm completion reveals real coordinates/landmark only.
  5. Confirm Esri satellite/roads tiles and globe textures load (no CSP block).
  6. Confirm retry after failed job, refresh during processing, and repeated upload behavior.
  7. Confirm mobile layout (no horizontal overflow) and keyboard/focus behavior.

## 10. Remaining issues / limitations

- The repo has broad pre-existing product/UI surface area; this pass focused on the reported analysis workflow, CSP, and the most visible UX/perf defects. A full visual redesign of every page/component was not completed.
- `resources/views/home.blade.php` and auth views still contain inline styling/legacy structure; they were not fully refactored to a shared design-token system to avoid regressions.
- The analysis page still loads Leaflet/Three.js libraries on the page; this is acceptable but not fully optimized (could be code-split/lazy-loaded further).
- Some pre-existing mojibake/encoding artifacts may remain in untouched files/strings outside the touched paths.
- No live browser run was executed against a running Laravel app + queue worker in this pass; backend/queue behavior was only partially covered by focused tests.
- Existing uncommitted change in `SupabaseAuthController.php` was not reviewed/modified.

## 11. Acceptance criteria status (practical)

| Area | Status | Notes |
|---|---|---|
| Homepage | Partial | Fixed title garble; full visual redesign not completed. |
| Auth | Preserved | No auth logic/routes changed. |
| Upload | Preserved | Existing upload flow unchanged; backend contracts unchanged. |
| Analysis workflow | Improved | Real backend status/progress now drives UI; fake scanning removed. |
| Animation | Fixed | No fake random location scanning/probing. |
| CSP | Fixed (code-level) | Added required Esri/jsdelivr/unpkg image/connect sources; tests pass. |
| Map | Improved | Tile CSP fixed; result marker cleanup added. |
| Globe | Improved | CSP allows textures; WebGL fallback added. |
| Results | Preserved/clearer | Real result shown; missing coords handled honestly. |
| Reports | Preserved | Export report tests pass. |
| Performance | Improved (targeted) | Removed idle starfield boot; removed fake scan loop. |
| Responsive | Partial | Small CSS tweaks added; full device QA not run. |
| Accessibility | Partial | Small aria improvements; full audit not run. |
| Tests | Passed (targeted) | JS syntax + selected JS/PHP tests passed. |
| Security | Preserved | No CSP weakening by wildcard; no auth/secret changes. |
| Git safety | Preserved | No commits/push/reset; existing user change untouched. |
