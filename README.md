<div align="center">

<img src="docs/assets/banner.svg" alt="TraceGeo banner" width="100%">

<br>

<img src="https://img.shields.io/badge/Laravel%2012-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12">
<img src="https://img.shields.io/badge/PHP%208.2+-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2+">
<img src="https://img.shields.io/badge/Google%20Gemini-8E75B2?style=for-the-badge&logo=googlegemini&logoColor=white" alt="Google Gemini">
<img src="https://img.shields.io/badge/Supabase-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white" alt="Supabase">
<img src="https://img.shields.io/badge/PostgreSQL-4169E1?style=for-the-badge&logo=postgresql&logoColor=white" alt="PostgreSQL">
<img src="https://img.shields.io/badge/SQLite-003B57?style=for-the-badge&logo=sqlite&logoColor=white" alt="SQLite">
<img src="https://img.shields.io/badge/Leaflet-199900?style=for-the-badge&logo=leaflet&logoColor=white" alt="Leaflet">
<img src="https://img.shields.io/badge/OpenStreetMap-7EBC6F?style=for-the-badge&logo=openstreetmap&logoColor=white" alt="OpenStreetMap">
<img src="https://img.shields.io/badge/Cloudinary-3448C5?style=for-the-badge&logo=cloudinary&logoColor=white" alt="Cloudinary">
<img src="https://img.shields.io/badge/JavaScript-B59F00?style=for-the-badge&logo=javascript&logoColor=white" alt="JavaScript">

<br><br>

<a href="https://lookforgeo.onrender.com"><img src="https://img.shields.io/badge/Live%20Demo-Open%20TraceGeo-0b1020?style=for-the-badge&logo=render&logoColor=white" alt="Live demo"></a>
<a href="https://github.com/neagsom229-lang/LookForGeo/issues"><img src="https://img.shields.io/badge/Report%20an%20Issue-d73a4a?style=for-the-badge&logo=github&logoColor=white" alt="Report an Issue"></a>
<a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-green?style=for-the-badge" alt="MIT License"></a>

<br><br>

<a href="#overview"><b>Overview</b></a> &nbsp;•&nbsp; <a href="#features"><b>Features</b></a> &nbsp;•&nbsp; <a href="#architecture"><b>Architecture</b></a> &nbsp;•&nbsp; <a href="#analysis-workflow"><b>Workflow</b></a> &nbsp;•&nbsp; <a href="#getting-started"><b>Get Started</b></a> &nbsp;•&nbsp; <a href="#api-reference"><b>API</b></a> &nbsp;•&nbsp; <a href="#security"><b>Security</b></a> &nbsp;•&nbsp; <a href="#deployment"><b>Deploy</b></a>

</div>

---

<details>
<summary><b>Full table of contents</b></summary>

- [Overview](#overview)
- [Features](#features)
- [Architecture](#architecture)
- [Analysis Workflow](#analysis-workflow)
- [Authentication](#authentication)
- [Technology Stack](#technology-stack)
- [Getting Started](#getting-started)
- [Configuration](#configuration)
- [API Reference](#api-reference)
- [Security](#security)
- [Project Structure](#project-structure)
- [Testing](#testing)
- [Deployment](#deployment)
- [Troubleshooting](#troubleshooting)
- [Limitations and Responsible Use](#limitations-and-responsible-use)
- [Contributing](#contributing)
- [License](#license)

</details>

---

## Overview

**TraceGeo** is built with Laravel and Google Gemini. It analyzes visual clues such as architecture, landscapes, road markings, signs and landmarks to suggest where an image may have been taken.

Results are presented with confidence indicators and supporting observations, so users can review and verify them.

> [!IMPORTANT]
> Geolocation results are estimates, not proof of an image's origin. Verify coordinates independently before relying on them.

**Typical uses:** OSINT research, landmark investigation, travel research, education, and architectural or environmental observation.

## Features

<table>
<tr>
<td width="33%" align="center" valign="top">
<h3>🧠<br>AI Geolocation</h3>
<p>Gemini suggests landmarks, cities, countries and coordinates.</p>
</td>
<td width="33%" align="center" valign="top">
<h3>🖼️<br>Flexible Input</h3>
<p>Upload a file or paste an image URL, fetched with SSRF protection.</p>
</td>
<td width="33%" align="center" valign="top">
<h3>🗺️<br>Interactive Maps</h3>
<p>Leaflet with OpenStreetMap and Esri imagery.</p>
</td>
</tr>
<tr>
<td width="33%" align="center" valign="top">
<h3>📊<br>Evidence Reports</h3>
<p>Observations, confidence indicators and shareable dossiers.</p>
</td>
<td width="33%" align="center" valign="top">
<h3>🔐<br>Secure Sign-In</h3>
<p>Email and password, or Google through Supabase.</p>
</td>
<td width="33%" align="center" valign="top">
<h3>⚡<br>Background Processing</h3>
<p>Queued analysis with a fallback model and a PWA front end.</p>
</td>
</tr>
</table>

<details>
<summary><b>All features in detail</b></summary>

| Feature | Description |
|---|---|
| **AI geolocation** | Gemini generates candidate landmarks, cities, countries and coordinates. |
| **Model fallback** | Configurable primary and fallback models for upstream failures. |
| **Flexible input** | Local uploads or remote image URLs, fetched through SSRF-safe transport. |
| **Progress tracking** | Visual pipeline: Features → Reasoning → Locate. |
| **Interactive maps** | Leaflet with OpenStreetMap and Esri World Imagery layers. |
| **Evidence reporting** | Observations, contextual indicators and confidence information. |
| **Investigation reports** | Sanitized, shareable OSINT dossier reports. |
| **Authentication** | Email and password, or Google sign-in through Supabase. |
| **Progressive Web App** | Custom service worker with versioned caching. |
| **Media hosting** | Optional Cloudinary integration with local storage fallback. |

</details>

## Architecture

TraceGeo uses a layered Laravel architecture that separates presentation, HTTP handling, background processing, AI services and persistence.

```mermaid
flowchart TB
    USER["User"] --> WEB["Web Browser"]

    subgraph PRESENTATION["Presentation Layer"]
        UI["Blade + JavaScript"]
        MAP["Leaflet Map"]
    end

    subgraph APPLICATION["Application Layer"]
        ROUTES["Web / API Routes"]
        AUTH["Auth Middleware"]
        CTRL["Controllers + Validation"]
        JOB["AnalyzeImageJob"]
    end

    subgraph SERVICES["Service Layer"]
        FETCH["SafeRemoteImageFetcher"]
        GEMINI["GeminiService"]
        CLIENT["GeminiClient"]
        CHECK["Validator + Enhancer"]
        GEO["OpenStreetMap / Geocoding"]
    end

    subgraph DATA["Infrastructure Layer"]
        QUEUE[("Database Queue")]
        DB[("PostgreSQL / SQLite")]
        CLOUD["Cloudinary (optional)"]
    end

    WEB --> UI --> MAP
    WEB --> ROUTES --> AUTH --> CTRL
    CTRL --> FETCH
    CTRL --> GEO
    CTRL --> DB
    CTRL --> JOB --> QUEUE --> GEMINI
    GEMINI --> CLIENT --> API["Google Gemini API"]
    GEMINI --> CHECK --> DB
    FETCH --> CLOUD
    WEB <--> SUPABASE["Supabase Auth"]
    MAP --> TILES["OSM / Esri Tiles"]
```

*Logical view. Optional integrations depend on configuration.*

### Core Components

| Component | Responsibility |
|---|---|
| `AnalysisController` | Image submission, remote fetching and analysis interactions. |
| `Api/AnalysisApiController` | Stateless API operations. |
| `AnalyzeImageJob` | Asynchronous image analysis. |
| `GeminiService` | Coordinates the AI analysis. |
| `GeminiClient` | HTTP communication, retries and model fallback. |
| `GeminiPrompt` | Builds model prompts. |
| `GeminiResultValidator` | Validates the response structure. |
| `GeminiResultEnhancer` | Processes and enriches validated results. |
| `GeminiCircuitBreaker` | Protects against repeated upstream failures. |
| `GeminiFailureClassifier` | Classifies AI service failures. |
| `SecretSanitizer` | Redacts sensitive values from output. |

## Analysis Workflow

Analysis runs in the background, so the browser does not wait for model inference.

![Animated TraceGeo analysis pipeline](docs/assets/workflow.svg)

### Step by Step

| # | Node | What happens | If it fails |
|---|---|---|---|
| 1 | **Image Input** | The user uploads a file or submits an image URL. | The input is rejected by validation. |
| 2 | **Security Gate** | Laravel checks authentication, the request and rate limits. | The request is refused. |
| 3 | **Safe Fetch** | For URLs, `SafeRemoteImageFetcher` checks the destination and every redirect. | Unsafe destinations are blocked. |
| 4 | **Job Queue** | `AnalyzeImageJob` is stored in the database queue. | Check the database connection. |
| 5 | **Queue Worker** | A separate process picks up the job. | The analysis stays pending until a worker runs. |
| 6 | **Gemini Analysis** | `GeminiPrompt` builds the request and `GeminiClient` sends it. | Retries or the fallback model are used for supported failures. |
| 7 | **Validate Result** | The response structure is checked, processed and saved. | Invalid output is not treated as trustworthy. |
| 8 | **Results** | The browser polls the status, then shows the map and report options. | Check the queue worker and logs. |

<details>
<summary><b>View the decision flow</b></summary>

```mermaid
flowchart TD
    START(["User submits an image"]) --> AUTH{"Authenticated?"}
    AUTH -- No --> LOGIN["Sign in or register"] --> AUTH
    AUTH -- Yes --> VALIDATE["Validate input"]
    VALIDATE --> SOURCE{"Image source"}
    SOURCE -- Upload --> DISPATCH["Dispatch AnalyzeImageJob"]
    SOURCE -- URL --> FETCH["SSRF-safe fetch"] --> DISPATCH
    DISPATCH --> QUEUE[("Database Queue")] --> WORKER["Queue Worker"]
    WORKER --> PRIMARY{"Primary model succeeds?"}
    PRIMARY -- Yes --> CHECK["Validate and process result"]
    PRIMARY -- No --> FALLBACK["Fallback model"] --> CHECK
    CHECK --> SAVE[("Save result")]
    SAVE --> DISPLAY["Browser polls status and shows results"]
    DISPLAY --> OUTPUT(["Explore map or generate report"])
```

</details>

> [!NOTE]
> A running queue worker is required. Without one, analyses stay pending.

## Authentication

| Method | Technology | Used for |
|---|---|---|
| Email and password | Laravel Authentication | Registration and login |
| Google sign-in | Supabase Auth + Google OAuth | External identity |
| Browser sessions | Laravel Session | Web authentication |
| API tokens | Laravel Sanctum | Stateless API clients |

### Google OAuth Flow

![Animated Google sign-in flow](docs/assets/auth.svg)

<details>
<summary><b>View the sequence diagram</b></summary>

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Browser
    participant Laravel
    participant Supabase
    participant Google

    User->>Browser: Continue with Google
    Browser->>Laravel: GET /auth/google/redirect
    Laravel->>Laravel: Generate state and PKCE verifier
    Laravel-->>Browser: Redirect to Supabase
    Browser->>Supabase: Authorization request
    Supabase->>Google: Start OAuth
    Google-->>Supabase: Authorize identity
    Supabase-->>Browser: Authorization code
    Browser->>Laravel: GET /auth/callback
    Laravel->>Laravel: Validate state
    Laravel->>Supabase: Exchange code and verify identity
    Supabase-->>Laravel: Verified user
    Laravel->>Laravel: Map local user and regenerate session
    Laravel-->>Browser: Redirect to application
```

</details>

The flow requires a verified email and handles duplicate identity or email conflicts. Google sign-in creates a web session only; it does not issue a Sanctum API token.

## Technology Stack

| Layer | Technologies |
|---|---|
| **Backend** | PHP 8.2+, Laravel 12, Sanctum, Eloquent, Queues, HTTP Client |
| **Frontend** | Blade, HTML5, CSS3, JavaScript, Leaflet, Font Awesome 6, Service Worker |
| **Database** | PostgreSQL (production), SQLite (local) |
| **External services** | Google Gemini, Supabase Auth, OpenStreetMap, Esri World Imagery, Cloudinary (optional) |
| **Tooling** | Composer, Node.js, Laravel Pint, PHPStan, Gitleaks |

## Getting Started

### Prerequisites

- PHP 8.2 or later
- Composer 2.x
- SQLite or PostgreSQL
- Node.js (for JavaScript checks)
- Git
- PHP extensions: `curl`, `mbstring`, `openssl`, `gd`, `exif`, and `pdo_sqlite` or `pdo_pgsql`
- A [Google AI Studio](https://aistudio.google.com/) API key

### Quick Setup

```bash
git clone https://github.com/neagsom229-lang/LookForGeo.git
cd LookForGeo
composer install
composer setup-local
```

`setup-local` prepares `.env`, the application key, the SQLite database, the storage link, migrations and a demo user.

| Demo email | Demo password |
|---|---|
| `demo@example.com` | `password` |

> [!WARNING]
> Demo credentials are for local development only. Never use them on a public deployment.

Then add your `GEMINI_API_KEY` to `.env`.

### Manual Setup

Use this instead of `composer setup-local`:

```bash
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan storage:link

# Optional: seed baseline landmarks
php artisan db:seed --class=LandmarkSeeder
```

### Run the Application

```bash
# Terminal 1: web server
php artisan serve

# Terminal 2: queue worker
php artisan queue:work --tries=1 --timeout=180
```

Open <http://127.0.0.1:8000>. The project also provides `composer dev` as a development helper.

## Configuration

```env
APP_NAME=TraceGeo
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=sqlite
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database

GEMINI_API_KEY=your_gemini_api_key
GEMINI_MODEL=gemini-3.5-flash-lite
GEMINI_FALLBACK_MODEL=gemini-3.1-flash-lite
GEMINI_TIMEOUT=50
GEMINI_TOTAL_BUDGET=110

# Optional
CLOUDINARY_CLOUD_NAME=
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=
```

### PostgreSQL

```env
DB_CONNECTION=pgsql
DATABASE_URL=postgresql://user:password@host:5432/tracegeo
```

### Supabase Google Authentication

1. Set the Supabase URL and publishable key using the variable names referenced in `config/services.php`.
2. Enable the Google provider in Supabase Authentication.
3. Add your redirect URL (`APP_URL` + `/auth/callback`) to the allowed list.

Never commit real credentials to Git.

## API Reference

Session routes are registered in `routes/web.php`; token-authenticated routes are in `routes/api.php`.

| Method | Endpoint | Authentication | Purpose |
|---|---|---|---|
| `GET` | `/api/health` | Public | Health check |
| `POST` | `/api/register` | Public | Register an account |
| `POST` | `/api/login` | Public | Issue a Sanctum token |
| `GET` | `/api/verify/{token}` | Public | Verify email |
| `POST` | `/api/logout` | Sanctum | Revoke current token |
| `GET` | `/api/history` | Sanctum | List completed analyses |
| `POST` | `/api/analyze` | Sanctum | Submit an image (60 requests/min) |
| `GET` | `/api/analyze/{id}/status` | Web session | Check analysis status |
| `GET` | `/api/results/{id}` | Web session | Retrieve a result |
| `POST` | `/api/gemini-chat` | Sanctum | Gemini chat (10 requests/min) |

**Retired:** `/api/identify` returns `410 Gone`; use `/api/analyze`. The legacy `/api/identify-gps`, `/api/extract-exif` and `/api/nearby` paths return `404`.

## Security

| Area | Control |
|---|---|
| Authentication | Laravel auth, Supabase Google OAuth, Sanctum |
| OAuth | State validation and PKCE |
| Access control | Ownership scoping for reading, polling, deleting and retrying analyses |
| SSRF protection | Blocks private and localhost destinations, re-checked after redirects |
| Input and output | Request validation and structured AI result validation |
| Headers | Content Security Policy through `ForceCsp` |
| Abuse prevention | Rate limiting on sensitive endpoints |
| Secrets | `SecretSanitizer`, plus Gitleaks in Git hooks and CI |
| Sessions | Persistent storage and session regeneration |

> [!CAUTION]
> Do not use the `array` session driver in production. Use `database` or `file`.

## Project Structure

```text
LookForGeo/
├── app/
│   ├── Http/            # Controllers, middleware, form requests
│   ├── Jobs/            # AnalyzeImageJob
│   ├── Models/          # User, GeoAnalysis, Landmark, Favorite
│   ├── Providers/
│   ├── Services/
│   │   ├── Auth/        # Supabase verification and identity mapping
│   │   ├── Gemini/      # AI client, prompts, validation
│   │   └── RemoteFetch/ # SSRF-safe image fetching
│   └── Support/
├── config/
├── database/            # Migrations, factories, seeders
├── docs/                # Audits, plans, implementation logs
├── public/              # CSS, JavaScript, service worker
├── resources/views/     # Blade templates
├── routes/              # web.php, api.php
├── scripts/             # Setup, development and smoke scripts
├── supabase/
└── tests/               # Feature, Unit and JavaScript tests
```

## Testing

| Command | Purpose |
|---|---|
| `composer test` | Full PHP test suite |
| `composer run quick` | Pint, PHPStan on changed files, unit tests |
| `composer run js:check` | JavaScript syntax checks and Node tests |
| `composer smoke` | End-to-end flow using a fake Gemini |
| `php artisan route:list` | Inspect registered routes |
| `git diff --check` | Catch whitespace errors before committing |

## Deployment

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com
DB_CONNECTION=pgsql
SESSION_DRIVER=database
QUEUE_CONNECTION=database
GEMINI_API_KEY=your_production_api_key
```

### Checklist

- [ ] Set environment variables and secrets
- [ ] Install dependencies from `composer.lock`
- [ ] Back up the database and review the rollback plan
- [ ] Run `php artisan app:migrate-preflight`, then migrations
- [ ] Configure HTTPS and storage permissions
- [ ] Configure Supabase OAuth redirects
- [ ] Run and supervise the queue worker
- [ ] Verify login, upload, analysis, maps and reports
- [ ] Review application logs

Startup migrations are enabled by default (`RUN_STARTUP_MIGRATIONS=true`). The entrypoint runs a preflight first and will not migrate if it fails.

## Troubleshooting

| Problem | Likely cause | Fix |
|---|---|---|
| Login expires immediately | Non-persistent session driver | Use `file` or `database` |
| Analysis stays pending | Queue worker not running | Start `php artisan queue:work` |
| Gemini request fails | Invalid key or unavailable model | Check the key and model names |
| Remote image returns 403 | Host blocks automated requests | Upload the image directly, if permitted |
| Database connection fails | Wrong configuration | Check `.env` and database availability |
| Google login fails | Provider or redirect mismatch | Check Google and Supabase settings |
| Dependency errors | `vendor` out of sync | Run `composer install` |

To clear cached configuration, run `php artisan config:clear` and `php artisan cache:clear`. Logs are in `storage/logs/`.

## Limitations and Responsible Use

- Images may not contain enough geographic information.
- Similar architecture or landscapes can cause wrong matches.
- AI-generated coordinates may be inaccurate.
- Confidence indicators are not independently verified probabilities.
- External map, geocoding and imagery providers may be unavailable.

Use TraceGeo only for lawful research, investigation and education. Analyze images you own or are authorized to investigate, respect privacy laws, and never use it to target individuals or expose private locations.

## Contributing

1. Fork the repository and create a feature branch.
2. Make your changes and add tests.
3. Run `composer run quick`, `composer run js:check` and `git diff --check`.
4. Make sure no secrets are included.
5. Open a Pull Request.

## License

Distributed under the MIT License. See [LICENSE](LICENSE).

---

<div align="center">

**TraceGeo** · AI-assisted geographic investigation through visual evidence

[Repository](https://github.com/neagsom229-lang/LookForGeo) •
[Report an Issue](https://github.com/neagsom229-lang/LookForGeo/issues) •
[Contribute](https://github.com/neagsom229-lang/LookForGeo/pulls)

</div>
