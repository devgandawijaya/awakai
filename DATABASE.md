# AwakAi Database Design (`DATABASE.md`)

AwakAi uses **PostgreSQL 16** with UUID primary keys (`HasUuidPrimaryKey`) and strict tenant ownership (`company_id` foreign keys with `ON DELETE CASCADE` and leading composite indexes).

## Core Schema Domains
1. **Tenancy, Auth & RBAC**: `companies`, `users`, `company_users`, `roles`, `permissions`, `role_permissions`, `user_roles`, `team_invitations`, `user_sessions`, `login_histories`, `personal_access_tokens`, `audit_logs`.
2. **Billing & Quotas**: `plans`, `plan_features`, `subscriptions`, `invoices`, `payments`, `usage_quotas`, `ai_credits`.
3. **Brands & Media**: `brands`, `brand_assets`, `brand_guidelines`, `media_folders`, `media_assets`.
4. **AI Providers & Agents**:
   - `ai_providers`, `ai_models`, `ai_prompts` (platform catalog)
   - `company_ai_providers` (tenant BYOK keys encrypted with AES-256, `is_default`, `fallback_provider_id`, `connection_status`)
   - `ai_agents` (instructions, role_type, language, brand_voice, responsibilities, output_format, temperature)
   - `ai_usage_logs` (tracks `ai_agent_id`, `provider_name`, `prompt_tokens`, `completion_tokens`, `credits_deducted`, `is_byok`, `estimated_cost_usd`)
5. **Social & Publishing**: `social_platforms` (including JSONB `capabilities`), `integration_credentials`, `integration_guides`, `social_accounts`, `social_tokens`, `integration_logs`, `publishing_jobs`, `publishing_logs`, `publishing_results`.
6. **Content & Versioning**: `content_categories`, `content_tags`, `content_templates`, `content_posts` (`category_id`, `ai_agent_id`, `content_format`, `provenance_metadata`, `content_fingerprint`), `content_post_tags`, `content_variants`, `content_post_media`, `content_post_versions`.
7. **AI Video Clipper**: `video_clip_jobs` (source metadata, progress, transcript, logs), `video_clips` (start/end/duration, virality_score, subtitle_srt, file_url, saved_media_asset_id).
8. **Autonomous Automation**: `automations` (brand, agent, approval_mode, topics, target_account_ids, frequency, daily_limit, timezone, monthly_credit_budget), `automation_executions` (unique `idempotency_key`, 12-step `step_logs`, `recommendations`, `content_post_id`).
9. **Analytics & Strategy**: `post_metrics` (includes `saves_count`, `clicks_count`, `watch_time_seconds`, and JSONB `metric_availability`), `social_account_metrics`, `analytics_reports`, `content_strategies`, `strategy_items`.
10. **Support, CMS & Admin**: `support_tickets`, `support_replies`, `knowledge_articles`, `blog_posts`, `cms_sections`, `feature_flags`, `system_settings`, `notifications`, `notification_preferences`.

## Indexing & Integrity Rules
- Composite indexes lead with `company_id` (e.g. `idx_posts_co_brand_status`, `idx_posts_co_fingerprint`, `idx_clip_jobs_co_status`, `idx_automations_co_status`, `idx_strategies_co_start`).
- Uniqueness constraints enforce idempotency and prevent duplicate records (`automation_executions.idempotency_key`, `publishing_jobs.idempotency_key`, `content_post_tags(post_id, tag_id)`).
- See `backend/database/migrations/` and [`docs/05-DATABASE-SCHEMA.md`](docs/05-DATABASE-SCHEMA.md) for column-level DDL details.
