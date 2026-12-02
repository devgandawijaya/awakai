# AwakAi Security Architecture (`SECURITY.md`)

## 1. Multi-Tenant Isolation (Zero Cross-Tenant Leakage)
- Tenant-scoped routes require both `auth:sanctum` and `tenant.context` (`EnsureValidCompanyContext`).
- `EnsureValidCompanyContext` verifies the authenticated user holds an `active` membership in `company_users` for the requested `X-Company-ID` and that the company itself is `active`.
- All tenant-owned Eloquent models use `BelongsToCompany` + `CompanyScope` global scope.
- Background jobs explicitly receive `companyId` and restore `current_company_id` in the container.

## 2. Secrets & Credential Protection
- **AI BYOK Keys (`company_ai_providers`)**, **Social OAuth Tokens (`social_tokens`)**, and **Master OAuth Secrets (`integration_credentials`)** are encrypted at rest with `AES-256-CBC` (`Crypt::encryptString`).
- Secret columns are listed in Eloquent `$hidden` arrays; API responses only return masked previews (e.g., `sk-ant...9999`).
- Never commit `.env` or production keys to Git.

## 3. Input, Upload & Network Protections
- **SSRF Protection**: `AIGenerationService::generateFromUrl`, `VideoClipperService::validateAuthorizedUrl`, and `StrategyService::fetchPermittedPublicSignals` reject localhost, loopback (`127.0.0.1`, `::1`), and RFC1918 private ranges (`10.*`, `192.168.*`, `172.16-31.*`).
- **DRM & Access Control Compliance**: Video imports accept direct authorized URLs only and never bypass paywalls, logins, or DRM.
- **File Uploads**: Validated by MIME type, extension, size limits, and deduplicated by SHA-256 hash.
- **Rate Limiting & Headers**: Throttling on login, webhooks, and AI generation endpoints (`api.php`), plus `SecurityHeadersMiddleware` and webhook cryptographic signature validation (`PaymentWebhookController`).
- **Audit Logging**: Critical actions (BYOK updates, AI agent edits, publishing, automation emergency stop, Super Admin changes) are recorded in `audit_logs`.
