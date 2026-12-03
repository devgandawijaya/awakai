# Changelog

All notable architectural and feature updates to **AwakAi** are documented here.

## [2.1.0] - 2026-12-03
### Added & Improved
- **Per-Company AI Credits & OAuth Credentials**: Initial tenant AI credit balance starts at `0` (`unconnected`) until company AI provider is connected; OAuth client credentials scoped cleanly per company (`integration_credentials.company_id`).
- **Asynchronous Video-to-Content & Whisper STT**: Replaced synchronous HTTP FFmpeg execution in `POST /api/v1/ai/generate/from-video` with `AnalyzeVideoContentJob` (`202 Accepted` + `GET /api/v1/ai/video-jobs/{jobId}`), plus OpenAI Whisper (`/v1/audio/transcriptions`) support across Video Clipper & Video Studio.
- **AI Image Generation & Binary Exports**: Added `POST /api/v1/ai/generate/image` (DALL-E 3 / Gemini Imagen with optional Media Library storage), real binary PDF export (`dompdf/dompdf`), and native OOXML `.xlsx` export (`ZipArchive`).
- **Social & Policy Completeness**: Added X media upload (`upload.twitter.com`), Pinterest Boards listing (`GET /api/v1/social/accounts/{id}/boards`), real Laravel `PasswordResetMail` & `TeamInvitationMail` notifications, and full Policy authorization (`AutomationPolicy`, `SocialAccountPolicy`, `ContentStrategyPolicy`).
- **Frontend UI Completeness & Cleanup**: Wired Account Comparison, AI Insights, metric availability badges, Content Categories/Tags/Templates/Versioning/Provenance, Pinterest board selection, Super Admin Queue Retry / Audit Logs / System Settings tabs; eliminated all 26 native browser `alert`/`confirm`/`prompt` calls; removed unused dependencies (`predis/predis`, `@tanstack/react-query`, `clsx`, `tailwind-merge`) and enabled PHP OPcache + `realpath_cache`.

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
