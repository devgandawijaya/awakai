# AwakAi API Documentation (`API_DOCUMENTATION.md`)

AwakAi exposes a versioned REST API under `/api/v1` and dynamically serves an OpenAPI 3.0.3 specification and Swagger UI.

## Interactive OpenAPI / Swagger
- **OpenAPI JSON Spec**: `GET /api/v1/openapi.json`
- **Swagger UI**: `GET /docs`

## Authentication & Tenant Context Headers
All authenticated tenant endpoints require:
- `Authorization: Bearer <sanctum_token>`
- `X-Company-ID: <company_uuid>`

Standard JSON envelope:
```json
{
  "success": true,
  "message": "Operation completed successfully",
  "data": {},
  "meta": {}
}
```

## Endpoint Groups
- **Auth & Sessions (`/api/v1/auth/*`)**: `POST /register`, `POST /login`, `POST /forgot-password`, `POST /reset-password`, `GET /me`, `PUT /profile`, `POST /switch-workspace`, `GET /sessions`, `DELETE /sessions/{id}`, `GET /login-history`.
- **Company & Team (`/api/v1/company/*`, `/api/v1/team/*`)**: Profile, audit logs, legacy AI settings, members, invite, role updates.
- **AI Providers & Agents (`/api/v1/ai/*`)**:
  - `GET/POST /ai/providers`, `PUT/DELETE /ai/providers/{id}`, `POST /ai/providers/{id}/test`, `POST /ai/providers/{id}/set-default`
  - `GET/POST /ai/agents`, `GET/PUT/DELETE /ai/agents/{id}`, `POST /ai/agents/{id}/execute`
  - `GET /ai/usage-logs`, `GET /ai/models`, `GET /ai/credits`
  - `POST /ai/generate/{caption|hashtags|ideas|script|repurpose|rewrite|image-prompt|image|from-url|from-video}`
  - `GET /ai/video-jobs/{jobId}` (polling status analisis video asinkron)
- **Social Integrations (`/api/v1/social/*`)**: `GET /platforms` (with `capabilities`), `GET /oauth-credentials`, `PUT/DELETE /oauth-credentials/{platform}` (per-company OAuth App config), `GET /oauth/{platform}/redirect`, `GET /oauth/{platform}/callback`, `GET /accounts`, `POST /accounts/telegram`, `GET /accounts/{id}/boards` (Pinterest boards), `POST /accounts/{id}/health-check`, `DELETE /accounts/{id}`, `GET /guides` (covers Instagram, Facebook, YouTube, TikTok, LinkedIn, Telegram, X, Pinterest).
- **Content, Versioning & Approvals (`/api/v1/content/*`, `/api/v1/calendar/*`, `/api/v1/approvals/*`)**:
  - `GET/POST /content/posts`, `GET/PUT/DELETE /content/posts/{id}`
  - `GET /content/posts/{id}/versions`, `POST /content/posts/{id}/versions/{versionId}/restore`
  - `GET/POST /content/categories`, `GET/POST /content/tags`, `GET/POST/DELETE /content/templates`
  - Approval submit/review/timeline/comments & calendar reschedule.
- **Video Clipper (`/api/v1/video-clipper/*`)**: `GET/POST /jobs`, `GET /jobs/{id}`, `PUT /clips/{clipId}`, `POST /clips/{clipId}/save-to-library`.
- **Autonomous Automation (`/api/v1/automations/*`)**: `GET/POST /`, `PUT /{id}`, `POST /{id}/{pause|resume|stop|trigger}`, `POST /emergency-stop`, `GET /executions`.
- **Analytics & Strategy (`/api/v1/analytics/*`, `/api/v1/strategy/*`)**: `GET /analytics/{overview|platforms|time-series|top-posts|accounts|reports}`, `POST /analytics/{reports/generate|export/pdf|export/excel|sync-now|insights}`, `GET /strategy`, `POST /strategy/generate`, `POST /strategy/items/{itemId}/promote`.
- **Billing, Support & Super Admin**: `/api/v1/billing/*`, `/api/v1/tickets/*`, `/api/v1/knowledge/*`, `/api/v1/admin/*` (`kpis`, `companies`, `system/health`, `oauth-credentials`, `ai-providers`, `feature-flags`, `tickets`, `cms/sections`, `audit-logs`, `queue-jobs`, `POST /queue-jobs/{id}/retry`, `GET/PUT /system-settings`).
