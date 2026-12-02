# AwakAi System Architecture

## 1. Architectural Style
AwakAi uses a **Modular Monolith** backend in Laravel (`backend/app/Modules/*`) paired with a **React + TypeScript SPA** (`frontend/src/modules/*`) served behind Nginx (`infrastructure/nginx/default.conf`).

### Layered Request Flow
```text
HTTP Request
  -> SecurityHeadersMiddleware
  -> auth:sanctum (Bearer Token)
  -> EnsureValidCompanyContext (verifies X-Company-ID + company_users membership + active status)
  -> RoleOrPermissionMiddleware / CheckTenantQuota / Throttle
  -> FormRequest (validation)
  -> Controller (thin HTTP boundary)
  -> Service / Domain Action (transactions, business rules)
  -> Adapter / Queue Job (external APIs, FFmpeg, Horizon workers)
  -> ApiResponse ({ success, message, data, meta })
```

## 2. Backend Modules (`backend/app/Modules/`)
| Module | Responsibility |
|---|---|
| `Auth` | Registration, login, Sanctum tokens, workspace switching, sessions, login history |
| `Company` & `RBAC` | Company profile, usage quotas, audit logs, roles, permissions, team invitations |
| `Brand` & `Media` | Brand guidelines/voice, S3/MinIO uploads, SHA-256 deduplication, FFmpeg `ProcessMediaJob` |
| `AI` | `OpenAIAdapter`, `GeminiAIAdapter`, `AnthropicClaudeAdapter`, `AIRouterService`, `CompanyAiProvider` BYOK, `AiAgent` |
| `Social` & `Publishing` | 8 social adapters (`SocialPublisherFactory`), OAuth flows, Horizon per-platform queues, idempotency locks |
| `Content` & `Approval` & `Calendar` | Posts, variants, categories, tags, templates, `ContentPostVersion` history, approval threads |
| `VideoClipper` | `VideoClipJob`, `VideoClip`, `FFmpegVideoProcessor`, async `ProcessVideoClipJob` (`media-clipping` queue) |
| `Automation` | `Automation`, `AutomationExecution`, `RunAutomationPipelineJob` (`ai-automation` queue), `automations:dispatch` |
| `Analytics` & `Strategy` | Honest `MetricsSyncService`, `AnalyticsQueryService`, `ReportExportService`, `ContentStrategy` & `StrategyItem` |
| `Billing` & `Notification` & `Support` & `CMS` & `Admin` | Plans, subscriptions, payment webhooks, notifications, tickets, KB, CMS, Super Admin control plane |

## 3. Multi-Tenancy & Background Job Context
- Every tenant-owned Eloquent model applies `BelongsToCompany` and `CompanyScope`, automatically scoping queries by `app('current_company_id')`.
- Queued jobs (`ProcessMediaJob`, `ProcessVideoClipJob`, `RunAutomationPipelineJob`, `PublishToSocialPlatformJob`) explicitly serialize `companyId` and re-bind `App::instance('current_company_id', $companyId)` inside `handle()`.

## 4. Infrastructure Topology
- `frontend`: React + Vite (`:3000`)
- `backend`: PHP 8.3 FPM + FFmpeg (`:9000`)
- `nginx`: Reverse proxy (`:80`, `:443`)
- `postgres`: PostgreSQL 16 (`:5432`)
- `redis`: Redis 7 (`:6379`)
- `horizon`: `php artisan horizon` async queue supervisor
- `scheduler`: `php artisan schedule:work` cron runner
- `minio` / `minio-init`: S3-compatible object storage (`:9002`, `:9003`)
