# AwakAi — AI Social Media Automation SaaS Platform

**AwakAi** is a multi-tenant SaaS platform for AI-powered social media management, asynchronous AI video clipping, autonomous content workflows, multi-platform publishing, and performance analytics.

## Technology Stack
- **Backend**: PHP 8.3 (`php:8.3-fpm-alpine`), Laravel Framework `^10.48`, Laravel Sanctum `^3.3`, Laravel Horizon `^5.24`, Predis `^2.2`, Guzzle `^7.8`, PHPUnit `^10.5`.
- **Frontend**: React `^18.2.0`, TypeScript `^5.2.2`, Vite `^5.1.6`, Tailwind CSS `^3.4.1`, Zustand `^4.5.2`, TanStack React Query `^5.28.0`, Axios `^1.6.8`, Vitest `^2.1.8` + React Testing Library.
- **Data & Infrastructure**: PostgreSQL 16 (`postgres:16-alpine`), Redis 7 (`redis:7-alpine`), MinIO S3-compatible object storage, Nginx reverse proxy, FFmpeg (inside backend/worker image), Docker Compose.

## Key Capabilities
- **Multi-Tenant Workspace Isolation**: Header-enforced `X-Company-ID` validation (`EnsureValidCompanyContext`), `BelongsToCompany` trait + `CompanyScope` global scope, RBAC roles/permissions, and tenant audit logs.
- **Multi-Provider AI & BYOK**: OpenAI, Google Gemini, and Anthropic Claude adapters (`AIProviderFactory` + `AIRouterService`), AES-256 encrypted tenant API keys (`company_ai_providers`), connection testing, explicit-only fallback routing, specialized **AI Agents** (`ai_agents`), and token/USD cost metering.
- **8 Social Platform Integrations**: Instagram, Facebook, YouTube, TikTok, LinkedIn, Telegram, **X (Twitter)**, and **Pinterest** with capability matrices, OAuth state encryption, and token refresh jobs.
- **Content Management & Provenance**: Categories, tags, templates, platform-specific variants, content fingerprinting, version history with restore (`content_post_versions`), and multi-level approval workflows.
- **Asynchronous AI Video Clipper**: Upload, Media Library selection, or SSRF-guarded authorized URL import processed via Horizon (`media-clipping` queue) with FFmpeg metadata/audio extraction, scene detection, 9:16 vertical reframing, and SRT subtitle burn-in.
- **Autonomous AI Automation**: Manual approval or fully autonomous 12-step pipelines with duplicate detection, daily/budget guardrails, Redis idempotency locks, pause/resume/stop, and Emergency Stop All.
- **Honest Analytics & AI Content Strategy**: Real API metric ingestion distinguishing `available` vs `unavailable` vs `permission_error` without fabricating unavailable metrics, account comparisons, AI insights, PDF/CSV exports, and weekly/monthly AI Content Strategy planning.
- **Super Admin Control Plane**: Tenant activation/suspension, quota overrides, global OAuth & AI provider settings, feature flags, helpdesk, CMS, audit logs, and queue monitoring.

## Quick Start (Docker Compose)
```bash
cp .env.example .env
docker-compose up -d --build
docker-compose exec backend php artisan migrate --seed
```
Access the app via `http://localhost` (Nginx) or `http://localhost:3000` (Vite), and OpenAPI documentation at `/docs` (`/api/v1/openapi.json`).

## Documentation Index
- [Architecture](ARCHITECTURE.md)
- [Database Design](DATABASE.md)
- [Entity Relationship Diagram](ERD.md)
- [API Documentation](API_DOCUMENTATION.md)
- [Development Guide](DEVELOPMENT_GUIDE.md)
- [Deployment Guide](DEPLOYMENT_GUIDE.md)
- [Security Architecture](SECURITY.md)
- [Integration Guide](INTEGRATION_GUIDE.md)
- [Changelog](CHANGELOG.md)
