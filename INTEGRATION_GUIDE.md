# AwakAi Integration Guide (`INTEGRATION_GUIDE.md`)

## 1. AI Provider Integrations (BYOK & Platform)
AwakAi implements `AIProviderInterface` (`backend/app/Modules/AI/Contracts/AIProviderInterface.php`) with explicit routing in `AIRouterService`:
- **OpenAI (`OpenAIAdapter`)**: `gpt-4o-mini`, `gpt-4o` via `https://api.openai.com/v1/chat/completions`.
- **Google Gemini (`GeminiAIAdapter`)**: `gemini-2.0-flash`, `gemini-1.5-flash`, `gemini-1.5-pro` via Generative Language API `v1beta` (supports inline audio/multimodal payloads).
- **Anthropic Claude (`AnthropicClaudeAdapter`)**: `claude-3-5-sonnet-latest`, `claude-3-5-haiku-latest` via `https://api.anthropic.com/v1/messages`.
- **Fallback Policy**: Cross-provider fallback executes **only** when `fallback_provider_id` is explicitly configured on `company_ai_providers`. Failed or unconfigured keys surface explicit errors without fabricating output.

## 2. Social Media Platform Adapters (`SocialPublisherInterface`) & In-App OAuth Configuration
Each company can configure and manage its own Social OAuth App credentials (`client_id`, `client_secret`, `app_id`, `redirect_url`, `default_scopes`, `environment`) directly inside the **Social Integration** page (`PUT /api/v1/social/oauth-credentials/{platform}`), encrypted with AES-256 (`Crypt::encryptString`). Resolution order is **Company Credential -> Optional Global Fallback -> Optional `.env` fallback**.

| Platform | Adapter | Auth Method | Supported Formats | Analytics & Notes |
|---|---|---|---|---|
| Instagram | `InstagramAdapter` | Meta OAuth 2.0 | Image, Video/Reels, Carousel | Requires IG Business linked to FB Page + `instagram_content_publish` review |
| Facebook | `FacebookAdapter` | Meta OAuth 2.0 | Text, Image, Video, Carousel | Requires `pages_manage_posts` & `pages_read_engagement` |
| YouTube | `YouTubeAdapter` | Google OAuth 2.0 | Video / Shorts | Requires `youtube.upload` & `youtube.readonly` verification |
| TikTok | `TikTokAdapter` | TikTok OAuth 2.0 | Video | Requires Content Posting API approval |
| LinkedIn | `LinkedInAdapter` | LinkedIn OAuth 2.0 | Text, Image, Article | Requires `w_organization_social` / `w_member_social` |
| Telegram | `TelegramAdapter` | Bot Token | Text, Image, Video | Bot must be channel/group admin; public views unavailable via Bot API |
| X (Twitter) | `XAdapter` | X OAuth 2.0 PKCE | Text (<=280 chars), Media | Requires X Developer Portal Basic/Pro tier for `tweet.write` |
| Pinterest | `PinterestAdapter` | Pinterest OAuth 2.0 | Image, Video Pin | Requires `pins:write`, `boards:read`, and target `board_id` |

## 3. Honest Analytics Policy
`MetricsSyncService` records `available`, `unavailable`, `permission_error`, or `api_error` per metric in `post_metrics.metric_availability`. Unavailable platform metrics are never estimated or fabricated.
