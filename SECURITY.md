<div align="center">

# Security Policy

**Protecting TraceGeo users, data and infrastructure**

![Private disclosure](https://img.shields.io/badge/Disclosure-Private-d73a4a?style=for-the-badge&logo=github&logoColor=white)
![Secret scanning](https://img.shields.io/badge/Secrets-Gitleaks-3ECF8E?style=for-the-badge)

[Report](#reporting-a-vulnerability) •
[Scope](#testing-guidelines) •
[Controls](#security-controls) •
[Secrets](#secret-handling) •
[Versions](#supported-versions)

</div>

---

## Reporting a Vulnerability

> [!CAUTION]
> **Do not open a public issue, pull request or discussion for security vulnerabilities.**

Report privately through [GitHub Security Advisories](https://github.com/neagsom229-lang/LookForGeo/security/advisories/new). If that option is unavailable, contact the maintainers using the details on the [repository profile](https://github.com/neagsom229-lang/LookForGeo).

### What to Include

| Item | Details |
|---|---|
| **Description** | What the vulnerability is |
| **Impact** | What an attacker could do |
| **Affected area** | Endpoint, file or dependency |
| **Reproduction** | Steps or a minimal proof of concept |
| **Environment** | Commit hash, branch and relevant configuration |
| **Suggested fix** | Optional |

Redact all secrets and personal data from your report.

### What Happens Next

```mermaid
flowchart LR
    A["Private report"] --> B["Triage and acknowledgement"]
    B --> C["Investigation"]
    C --> D["Fix and verification"]
    D --> E["Coordinated disclosure"]
```

You will receive an acknowledgement as soon as the report is triaged. Please give us reasonable time to release a fix before disclosing it publicly.

## Testing Guidelines

When researching a vulnerability:

- Test against your own local installation where possible.
- Use only accounts and data that you own.
- Stop once you have enough evidence to demonstrate the issue.
- Do not access, change or delete other users' data.
- Do not run denial-of-service, spam or high-volume tests, especially against endpoints that call paid services.

## Security Controls

| Area | Control |
|---|---|
| **Cost-bearing endpoints** | Authenticated and rate limited, using session auth or Sanctum bearer tokens (see `routes/api.php`) |
| **Access control** | Analysis reads and writes are scoped to their owner |
| **Outbound requests** | Image fetchers validate destination hosts and block private IP ranges |
| **Secret scanning** | `gitleaks` runs on every push, and locally on staged commits |

Enable the local hook after cloning:

```bash
git config core.hooksPath .githooks
```

## Secret Handling

> [!IMPORTANT]
> Never print, log, paste or share secret values in chat, logs, pull requests or issues.

- Refer to secrets by key name, such as `GEMINI_API_KEY`.
- If a value must be referenced, show at most its first 6 characters.
- Never commit credential files or backups (`.env`, `.env.*`, `*.bak`). The `.env.example` template, containing placeholders only, is the exception.
- If a credential file or secret is exposed, **revoke and rotate it first**, then remove it from the repository and its history. Deleting the file alone is not enough.

Handling of past credential exposure is tracked in `docs/SECURITY_INCIDENT.md`.

## Supported Versions

| Version | Supported |
|---|---|
| `main` branch | ✅ |
| Other branches and older commits | ❌ |

This repository does not backport fixes.
