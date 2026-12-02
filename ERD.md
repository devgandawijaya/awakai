# AwakAi Entity Relationship Diagram (`ERD.md`)

The visual blueprint below reflects the full target PostgreSQL schema across multi-tenancy, BYOK AI providers/agents, social publishing, content versioning, asynchronous video clipping, autonomous automation, analytics, and AI strategy.

```mermaid
erDiagram
    COMPANIES ||--o{ COMPANY_USERS : employs
    COMPANIES ||--o{ COMPANY_AI_PROVIDERS : configures
    COMPANIES ||--o{ AI_AGENTS : owns
    COMPANIES ||--o{ BRANDS : owns
    COMPANIES ||--o{ MEDIA_ASSETS : stores
    COMPANIES ||--o{ SOCIAL_ACCOUNTS : connects
    COMPANIES ||--o{ CONTENT_POSTS : creates
    COMPANIES ||--o{ VIDEO_CLIP_JOBS : processes
    COMPANIES ||--o{ AUTOMATIONS : runs
    COMPANIES ||--o{ CONTENT_STRATEGIES : plans
    COMPANIES ||--o{ SUBSCRIPTIONS : holds

    COMPANY_AI_PROVIDERS ||--o| COMPANY_AI_PROVIDERS : explicit_fallback
    AI_AGENTS }o--o| COMPANY_AI_PROVIDERS : uses
    AI_AGENTS }o--o| BRANDS : bound_to

    CONTENT_POSTS }o--o| CONTENT_CATEGORIES : categorized_in
    CONTENT_POSTS }o--o| AI_AGENTS : authored_with
    CONTENT_POSTS ||--o{ CONTENT_POST_VERSIONS : versions
    CONTENT_POSTS ||--o{ CONTENT_VARIANTS : adapts
    CONTENT_POSTS ||--o{ CONTENT_POST_TAGS : tagged
    CONTENT_TAGS ||--o{ CONTENT_POST_TAGS : links
    CONTENT_POSTS ||--o{ PUBLISHING_JOBS : dispatches
    CONTENT_POSTS ||--o{ POST_METRICS : measures

    VIDEO_CLIP_JOBS ||--o{ VIDEO_CLIPS : generates
    VIDEO_CLIPS }o--o| MEDIA_ASSETS : saved_to

    AUTOMATIONS }o--|| BRANDS : targets
    AUTOMATIONS }o--o| AI_AGENTS : executes_with
    AUTOMATIONS ||--o{ AUTOMATION_EXECUTIONS : logs
    AUTOMATION_EXECUTIONS }o--o| CONTENT_POSTS : creates

    CONTENT_STRATEGIES ||--o{ STRATEGY_ITEMS : schedules
    STRATEGY_ITEMS }o--o| CONTENT_POSTS : promoted_to
```

For the complete domain-by-domain diagram covering all 50+ tables, see [`docs/04-ERD.md`](docs/04-ERD.md).
