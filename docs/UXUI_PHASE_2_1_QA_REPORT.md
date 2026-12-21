# UX/UI Phase 2.1 QA Report

Date: 2026-12-19
Scope: Source-level QA/hardening pass over Phase 2 changes. No redesign, no DB changes, no dependency changes, no commit/push/deploy.

## 1. Files inspected

- `public/css/app-ui.css`, `public/css/analysis.css`
- `public/js/analysis.js`, `public/js/confidence-heading.js`, `public/js/location-precision.js`, `public/js/csrf-retry.js`, `public/js/home-upload.js`, `public/js/street-view-fallback.js`
- `resources/views/home.blade.php`, `resources/views/analysis.blade.php`, `resources/views/history.blade.php`, `resources/views/auth/login.blade.php`, `resources/views/auth/register.blade.php`, `resources/views/docs.blade.php`, `resources/views/partials/how-it-works.blade.php`
- `tests/js/*.cjs`, `routes/web.php`, `routes/api.php`
- Git state and staged file hashes.

## 2. Defects discovered

- Trust/copy: analysis still contained "CONFIRMED/Verified/100% Confidence/Verified Landmark" in JS/HTML paths.
- DOM XSS/trust surface: `analysis.js` used `innerHTML` for model-derived reasoning/evidence, location status name, verified pill, photo frame, and marker icon URL interpolation.
- History image fallback used inline `onerror` + `innerHTML`.
- Home recent-history image URL was interpolated into `src` without URL validation/escaping.
- Responsive: analysis stage/results lacked small-screen layout rules; home had an extra CSS closing brace.
- Accessibility: missing skip links on key pages; login password toggle missing; auth autocomplete missing.
- Tooling: PHPStan blocked by Larastan bootstrap (`Undefined constant "Larastan\Larastan\LARAVEL_VERSION"`).
- Verification limitation: no browser automation harness (no Playwright/Dusk/browser test suite; no Chrome/Edge binary found by `where.exe`; only node/npx present).

## 3. Corrections made

- Neutralized confidence/trust wording in `public/js/confidence-heading.js` and updated `tests/js/confidence-heading.test.cjs`; kept backward-compatible exports.
- `public/js/analysis.js`: replaced model-derived/dynamic `innerHTML` with DOM nodes/`textContent` for status target, verified pill, evidence/reasoning block, photo frame states; sanitized marker image URL before Leaflet marker HTML; changed pill/report wording to "Evidence score"/"Suggested location".
- `resources/views/analysis.blade.php`: neutral initial state (no fabricated 100%/confirmed/coordinates).
- `resources/views/history.blade.php`: removed inline onerror+innerHTML fallback; added skip link/shared nav styling; labeled score as heuristic evidence score.
- `resources/views/home.blade.php`: added shared CSS link, fixed extra brace, removed fabricated initial coordinates, renamed avg confidence label, validated/escaped recent image URL before rendering.
- `resources/views/auth/login.blade.php` + `register.blade.php`: skip links, autocomplete, login password visibility toggle with ARIA state, palette harmonization.
- `public/css/analysis.css`: added responsive/a11y hardening rules for <=1024/768/480 and skip-link/focus/reduced-motion support.

## 4. Responsive viewport test evidence

- **Not run (blocked).** No Playwright/Dusk/browser automation installed; no browser binary discovered. I did not capture real browser screenshots.
- Code-level responsive rules were added/inspected for 320/375/430/768/820/1024/1280/1440/1920 intent, but this is **not** browser-verified evidence.

## 5. Before/after screenshots

- **None captured.** Environment limitation (no browser automation/runtime available). No mock screenshots created.

## 6. Accessibility results

- Pass (code-level): skip links added to analysis/history/login/register; focus-visible styles present; login password toggle has `aria-label`/`aria-pressed`; auth inputs have autocomplete; reduced-motion rules present; evidence state uses text + icon/color.
- Not verified: screen-reader announcement behavior in live browser, actual contrast measurements in rendered UI, keyboard trap testing in real dialogs/maps.

## 7. DOM security audit

- Searched JS/Blade for `innerHTML|outerHTML|insertAdjacentHTML|document.write|.html(`.
- **Fixed/safer (this pass):** analysis status/evidence/reasoning/photo/verified pill now DOM-safe; history image fallback no longer uses innerHTML; home recent image URL now validated/escaped; street-view blocks in `public/js/analysis.js` replaced with DOM node construction (`embedSrc` is built from encoded key + numeric coords); remaining analysis empty clears converted to `replaceChildren()`.
- **Remaining (not fully eliminated):** `public/js/analysis.js` has no remaining `innerHTML` usage (verified by grep). `home.blade.php` still uses innerHTML for static icon swaps and escaped-template grid rendering; `docs.blade.php` uses static innerHTML for copy-button icon swap. Leaflet marker icon uses Leaflet `html` option with a sanitized URL string (API requires HTML string). No model-reasoning/landmark/candidate text is inserted via innerHTML in production JS, but full end-to-end XSS claim is **not** made without browser/runtime review.

## 8. Confidence wording audit

- Removed "CONFIRMED LOCATION EVIDENCE/CONFIRMED!/Identified Location/100% Confidence/Verified Landmark" from changed analysis UI paths.
- UI now uses "Strong/Limited location evidence", "Evidence score", "Suggested location", "Approximate area", and "Low confidence - review evidence".
- Backend confidence algorithm unchanged. Model-reported confidence still exists in backend data but UI labels it as heuristic evidence score where shown.

## 9. Test commands and exact results

- `composer js:check` — PASS (`20 passed, 0 failed`).
- `vendor\bin\phpunit tests\Unit\GeminiResultValidatorTest.php tests\Unit\GeminiResultSchemaTest.php tests\Feature\GeminiEscalationTest.php tests\Feature\AiFallbackTest.php tests\Feature\ResultValidationFailureTest.php` — PASS (`OK (51 tests, 129 assertions)`).
- `vendor\bin\phpunit --exclude-group=slow` — PASS (`OK (362 tests, 1622 assertions)`, PHP 8.5.12) after Task 1B follow-up code changes in this session; not rerun after CSS/Blade/JS-only QA edits.
- `vendor\bin\phpstan analyse --no-progress --memory-limit=1G` — BLOCKED (environment): `Undefined constant "Larastan\Larastan\LARAVEL_VERSION"` in `vendor/larastan/larastan/src/LarastanStubFilesExtension.php:49` before analysis.
- `git diff --check` — warning only: `public/js/analysis.js` CRLF/LF warning.
- `git diff --cached --check` — no output.

## 10. PHPStan status

Blocked by local Larastan bootstrap/environment issue, not a PHPStan code finding. No claim of pass.

## 11. Known limitations

- No real browser responsive/visual verification or screenshots.
- Street-view static innerHTML remains in `analysis.js`; home/docs retain some static innerHTML.
- Full responsive acceptance across all required viewports is unproven without browser run.
- PHPStan not runnable in current environment.

## 12. Git status before/after

- Before: `main` @ `e483cde`, behind `origin/main` by 3; staged files = `package-lock.json`, `package.json`, `supabase/.gitignore`, `supabase/config.toml`; existing unstaged Task 1A/1B/docs/UI work present.
- After: same branch/HEAD/behind count; staged files unchanged (same 4, same hashes). No commits/staging actions performed.

## 13. Confirmation

- No backend or database behavior changed by this QA pass.
- No database modified. No secrets/credential files read. No commit/push/merge/deploy.
- Staged Supabase/npm files preserved byte-for-byte.

## Phase 2.2 final QA/security/responsive sign-off addendum (2026-12-19)

### Repository state (preserved)
- Branch/HEAD: `main` @ `e483cde5a7c12253558780f1aa66d95af7a9f9b2`, behind `origin/main` by 3.
- Staged (unchanged, byte-identical hashes): `package.json` FFFD9C3D..., `package-lock.json` 19725C11..., `supabase/.gitignore` 507699EB..., `supabase/config.toml` 441F3393...
- Existing Task 1A/1B/Phase 2/2.1 work preserved. No commit/stage/push/merge/rebase/stash/reset/clean/deploy. No DB modified. No .env/credential files read. No production/staging contact.

### Source-level security results (this pass)
- `public/js/analysis.js`: removed remaining street-view `innerHTML` templates and replaced with DOM node construction (street-view block). Added coordinate finite/range validation, `URL`/`URLSearchParams` construction for Google Maps embed/full URLs (fixed https host), iframe `title="Street View panorama"`, `loading="lazy"`, `referrerpolicy="no-referrer-when-downgrade"`, minimal `allow="fullscreen"`.
- `public/js/analysis.js`: Leaflet marker now uses a DOM element for `L.divIcon({html: markerRoot})` instead of an HTML string; image URL validated as http/https URL before assignment to `style.backgroundImage` (sanitized quote). Fallback is no background image.
- `public/js/analysis.js`: remaining two empty `innerHTML=''` clears converted to `replaceChildren()`. Grep confirms no `innerHTML/outerHTML/insertAdjacentHTML/document.write` in `public/js/*.js`.
- `resources/views/home.blade.php`: static icon-swap innerHTML replaced with DOM operations (nav toggle/toast/button spinner). Grid rendering still uses escaped-template `innerHTML` with `escapeHtml()` and image URL http(s)/relative validation; remaining sink documented.
- `resources/views/docs.blade.php`: copy-button icon swap innerHTML replaced with DOM operations; static `onclick="copyCode(this)"` attributes remain (static, not user-controlled).
- `resources/views/history.blade.php`: inline `onerror` handler replaced with class + delegated JS error listener. Image src remains Blade-escaped attribute.
- `resources/views/analysis.blade.php`: no inline HTML sinks found by grep. Unescaped Blade output search (`{!!}`) found none in inspected views.

### Remaining HTML/handler sink inventory (production)
- `resources/views/home.blade.php` lines ~2358/2378/2388/2399: `innerHTML` grid rendering (escaped via `escapeHtml()`; image URLs validated). Not model reasoning, but still a sink.
- `resources/views/docs.blade.php` lines 382/404/419: static `onclick="copyCode(this)"` attributes.
- `public/js/analysis.js`: Leaflet `L.divIcon html` option receives an HTMLElement (safe) with URL-validated background image.
- No `outerHTML`, `insertAdjacentHTML`, `document.write`, or jQuery `.html()` found in app-owned JS/Blade.

### Browser/responsive verification (actual)
- **Not executed (environment blocker).** No Playwright/Dusk browser test suite in repo; no Playwright package; no Edge/Chrome binary on PATH. Edge/Chrome executables exist on system (`C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe`, `C:\Program Files\Google\Chrome\Application\chrome.exe`) but running the actual Laravel app requires local server + runtime with DB/env constraints; no safe no-DB-modification browser automation was executed in this pass. Per instructions, no fake screenshots were created.
- **Required screenshots (375/768/1440): not captured.** Visual acceptance remains incomplete.

### Accessibility checks
- Code-level verified: skip links present (analysis/history/login/register); focus-visible styles in shared/analysis CSS; login password toggle has `aria-label`/`aria-pressed`; auth inputs have autocomplete; reduced-motion CSS present; evidence copy uses text labels not color alone.
- Not runtime-verified: keyboard trap/dialog behavior, screen-reader announcements, measured contrast ratios, touch target behavior on real devices/browsers.

### Regression commands and exact results
- `composer js:check` — PASS (20 passed, 0 failed).
- `vendor\bin\phpunit --filter ConfidenceHeadingUiTest` — PASS (4 tests, 16 assertions) after updating stale copy-coupled assertions to neutral labels.
- `vendor\bin\phpunit --filter ProductPolishTest` — PASS (4 tests, 15 assertions) after restoring "Start Analysis" CTA casing expected by existing test.
- `vendor\bin\phpunit --exclude-group=slow` — PASS (OK (362 tests, 1625 assertions), PHP 8.5.12, 36.00 MB).
- `git diff --check` — only warning: `public/js/analysis.js` CRLF/LF line-ending warning (no whitespace/conflict-marker errors).
- `git diff --cached --check` — no output (clean).

### PHPStan status
- **BLOCKED (environment/tooling, not code).** `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` fails before analysis: `Undefined constant "Larastan\Larastan\LARAVEL_VERSION"` in `vendor/larastan/larastan/src/LarastanStubFilesExtension.php:49`. Vendor Larastan bootstrap references undefined constant; no dependency changes made.

### Git state after
- `main` @ `e483cde`, behind `origin/main` by 3.
- Staged unchanged (same 4 files/hashes).
- Modified tracked files include prior Task 1A/1B/UI work plus this pass's JS/Blade/test/doc fixes; untracked docs/tests/schema files remain.

### Known unresolved problems
- No real browser responsive screenshots/viewport verification.
- Home Blade still contains escaped-template `innerHTML` grid rendering (lower risk, but sink remains).
- Docs has static inline `onclick` handlers.
- CSP still allows unsafe-inline (pre-existing; not changed).
- EXIF GPS prompt/privacy contradiction remains (P0-05).
- Confidence semantics product/legal alignment remains (P0-03 / Task 1E).
- Other pre-existing release blockers remain unchanged (P0-04/06/07/08/09 partial, P1-01/04/05/06, P2-01/02/03).
- PHPStan blocked by local Larastan vendor bootstrap.

**No backend logic, AI scoring, authentication rules, database schema, or Supabase integration changed. No database modified.**

## Phase 2.3 follow-up (see docs/PHASE_2_3_CORRECTIONS.md)
- Export report corrected: no verified/confirmed claim, no HIGH/MEDIUM/LOW heuristic tier, no missing=>0%, no signed image URL export, sanitized filename, Blob URL revoked.
- Escape now means "stop watching this analysis" (no backend cancel endpoint exists); no fake cancellation claim.
- Street View referrer policy set to `strict-origin-when-cross-origin`; `window.open` uses `noopener,noreferrer`; coords/URL validated.
- Regressions: `composer js:check` PASS (20/0); focused PHPUnit PASS (11 tests, 56 assertions); `vendor\bin\phpunit --exclude-group=slow` PASS (365 tests, 1650 assertions). PHPStan still blocked (Larastan bootstrap). Browser screenshots/viewport QA still not executed.
