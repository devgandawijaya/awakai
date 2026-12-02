# Changelog

All notable architectural and feature updates to **AwakAi** are documented here.

## [2.0.0] - 2026-12-01
### Added
- **PHP 8.3 Runtime**: Upgraded `infrastructure/docker/backend/Dockerfile` (`php:8.3-fpm-alpine`) and `backend/composer.json` (`^8.3`).
- **Green & White Enterprise UI**: Re-themed Tailwind CSS and layouts (`DashboardLayout`, `PublicLayout`, views) to Primary Green (`#16A34A`) & White, plus accessible UI primitives (`Button`, `Badge`, `Modal`, `ConfirmDialog`, `ToastViewport`, `EmptyState`) in `frontend/src/components/ui/`.
- **OpenAPI / Swagger**: Added dynamic OpenAPI 3.0.3 spec (`GET /api/v1/openapi.json`) and Swagger UI (`GET /docs`).
- **Frontend Test Suite**: Configured Vitest + React Testing Library (`frontend/vitest.config.ts`).
- **Multi-Provider AI & AI Agents**: Added `AnthropicClaudeAdapter`, `company_ai_providers` BYOK table with connection testing & explicit-only fallback (`AIRouterService`), `ai_agents` CRUD & execution (`AIAgentService`), USD cost estimation, and `AIProvidersAndAgentsView`.
- **Extended Social & Content Versioning**: Added `XAdapter` and `PinterestAdapter` + OAuth flows, platform `capabilities` matrix, `content_post_versions` with restore, `content_categories`/`content_tags` APIs, content fingerprinting, and AI provenance metadata.
- **Asynchronous AI Video Clipper**: Added `VideoClipper` module (`video_clip_jobs`, `video_clips`, `FFmpegVideoProcessor`, `ProcessVideoClipJob`) with upload/Media Library/authorized URL import, audio extraction, scene detection, 9:16 reframing, SRT subtitle burn-in, and `VideoClipperView`.
- **Autonomous AI Automation Engine**: Added `Automation` module (`automations`, `automation_executions`, `RunAutomationPipelineJob`, `DispatchAutomationsCommand`) supporting Manual Approval vs Fully Autonomous 12-step pipelines, duplicate detection, daily/budget guardrails, Emergency Stop All, and `AutomationView`.
- **Honest Analytics & AI Content Strategy**: Removed fabricated reach/impressions estimation from `MetricsSyncService`, added `metric_availability` tracking (`available`/`unavailable`/`permission_error`), `saves_count`/`clicks_count`/`watch_time_seconds`, account comparison, AI insights, and full `Strategy` module (`content_strategies`, `strategy_items`, `ContentStrategyView`).
- **Super Admin Completeness & Documentation**: Added global audit log and queue job endpoints (`AdminController`) and synchronized all 10 required root documentation files.

## [1.0.0] - 2026-11-20
- Initial AwakAi modular monolith implementation across Auth, RBAC, Brand, Media, Content, Social (6 platforms), Publishing, AI Studio, Approval, Analytics, Billing, Support, CMS, and Super Admin.
