# UX/UI Audit

Date: 2026-12-19
Scope: Existing LookForGeo / TraceGeo Laravel 12 Blade UI (no DB changes, no dependency changes, no staged-file changes)

## Baseline (before UI changes)

- Git: `main` @ `e483cde`, behind `origin/main` by 3. Existing staged files preserved: `package.json`, `package-lock.json`, `supabase/.gitignore`, `supabase/config.toml`. Existing unstaged Task 1A/1B/docs/test work preserved.
- Routes/templates inspected: `/` (`home.blade.php`), `/analysis` (`analysis.blade.php`), `/history` (`history.blade.php`), `/login` (`auth/login.blade.php`), `/register` (`auth/register.blade.php`), `/docs` (`docs.blade.php`), partial `partials/how-it-works.blade.php`. API/web routes reviewed (`routes/web.php`, `routes/api.php`).
- Frontend assets inspected: `public/css/analysis.css`, `public/js/analysis.js`, `public/js/confidence-heading.js`, `public/js/location-precision.js`, `public/js/csrf-retry.js`, `public/js/home-upload.js`, `public/js/street-view-fallback.js`.

## Current UI architecture

- No shared Blade layout/component system; each page owns full HTML head/nav/styles/scripts.
- Styling is split across inline `<style>` blocks (home/history/auth/docs) and one external stylesheet (`public/css/analysis.css`).
- JS is mostly page-inline for home/history/auth; analysis uses external JS modules plus CDN libraries (Leaflet, Three.js, Font Awesome, Google fonts).
- Design language is inconsistent: home uses amber/navy "field notebook" tokens; history/auth use purple/Space Grotesk SaaS tokens; analysis uses mixed dark teal/amber; docs is separate.

## UX problems

- Inconsistent brand/system: colors, typography, button styles, nav patterns, spacing, and icon treatment differ by page.
- Trust/copy risk: analysis UI used "CONFIRMED/Verified/100% Confidence" language in places; confidence is heuristic/model-derived and must not be presented as verified fact.
- Result state clarity: evidence score, low-confidence state, coordinate-missing state, and approximate-area state need clearer separation.
- Home page is dense and includes duplicated/legacy markup patterns; some strings show encoding/mojibake artifacts.
- History cards expose raw confidence percent without enough context (heuristic score vs certainty) and limited empty/error guidance.
- Auth pages are functional but visually disconnected from the main product.

## Responsive problems

- Home has mobile rules but also dense desktop-only composition; several sections risk crowding at 320-430px.
- Analysis stage is fixed/viewport-constrained (`overflow:hidden` on body/stage) and can be cramped on small screens.
- History grid becomes single-column but filter/action density needs touch-friendly spacing.
- Auth cards are generally responsive but need consistent focus/tap targets and small-screen spacing.
- Wide-screen behavior relies on max-widths in some pages but not consistently.

## Accessibility problems

- Focus-visible styling is inconsistent outside analysis CSS.
- Some icon-only controls need clearer accessible names/visible labels.
- Color-only confidence cues appear in places (badges/pills) without enough text context.
- Landmark/result dynamic updates need careful status semantics (`aria-live` exists for error; result updates are mostly visual).
- Contrast should be rechecked after palette harmonization, especially muted text on dark surfaces.

## Design inconsistencies

- Two primary palettes (amber/navy vs purple/indigo) and mixed font stacks.
- Different nav markup/behavior on every page.
- Buttons/cards/inputs have different radii, borders, shadows, and hover behavior.
- History uses inline CSS while analysis uses external CSS; home mixes both patterns.

## Performance issues

- Large inline CSS/JS in `home.blade.php` increases page weight and duplication risk.
- `public/js/analysis.js` is very large (89k) and handles many responsibilities in one file.
- Multiple CDN font/icon/library requests on first load.
- Images use lazy loading in history but result/upload flows can still cause layout shifts.

## Security/trust issues (frontend)

- `public/js/analysis.js` used `innerHTML` for dynamic content including model-derived text (`reasoning`, landmark/status text) and image/error rendering; this is an XSS/trust surface.
- Confidence labels previously implied confirmation/verification.
- Report/export text included "Verified Landmark" wording.

## Files requiring changes (planned/minimal)

- `public/js/confidence-heading.js` + `tests/js/confidence-heading.test.cjs` (neutral evidence labels).
- `public/js/analysis.js` (remove confirmed/verified wording; safe DOM rendering for untrusted/dynamic text).
- `resources/views/home.blade.php`, `resources/views/history.blade.php`, `resources/views/auth/login.blade.php`, `resources/views/auth/register.blade.php`, `resources/views/analysis.blade.php` (shared visual system, responsive/a11y refinements, trust copy).
- `public/css/analysis.css` (responsive/a11y/trust presentation tweaks).
- New: `public/css/app-ui.css` (shared tokens/components) if safely adoptable without breaking pages.
- Docs: `docs/UXUI_AUDIT.md`, `docs/UXUI_IMPLEMENTATION_REPORT.md`.

## Proposed implementation phases

1. Safety baseline + audit (this doc) - no behavior changes.
2. Trust/safety fixes in JS/copy (remove confirmed/verified claims, avoid misleading confidence claims, remove unsafe innerHTML for untrusted text).
3. Shared design tokens and nav/component harmonization across home/history/auth/analysis.
4. Responsive pass at 320/375/430/768/820/1024/1280/1440/1920.
5. Accessibility pass (focus-visible, labels, semantics, contrast, reduced-motion).
6. Verification (PHPUnit non-slow, JS checks, git diff check, manual viewport review; browser screenshots where tool/runtime permits) and final report.
