# AwakAi Development Guide (`DEVELOPMENT_GUIDE.md`)

## Prerequisites
- Docker & Docker Compose
- Node.js 20+ & pnpm (for frontend development & Vitest)
- PHP 8.3+ & Composer (inside the `backend` container or locally)

## Local Setup with Docker
```bash
cp .env.example .env
docker-compose up -d --build
docker-compose exec backend composer install
docker-compose exec backend php artisan key:generate
docker-compose exec backend php artisan migrate --seed
```

## Running Automated Tests
### Backend (PHPUnit)
```bash
docker-compose exec backend php artisan test
```
Tests run against an in-memory SQLite database configured in `backend/phpunit.xml` with `Http::fake()` and `Queue::fake()` for external API boundaries.

### Frontend (TypeScript, Vitest, Vite)
```bash
cd frontend
pnpm install
pnpm exec tsc --noEmit
pnpm test
pnpm run build
```

## Coding Conventions
- **Backend**: Never put business logic in controllers. Validate inputs in `FormRequest` classes, enforce tenant membership via `tenant.context` + `BelongsToCompany`, and use `ApiResponse` for consistent JSON envelopes.
- **Frontend**: Use reusable accessible primitives from `frontend/src/components/ui/` (`Button`, `Badge`, `Modal`, `ConfirmDialog`, `ToastViewport`, `EmptyState`). Follow the **Primary Green (`brand-600`) + Secondary White** enterprise theme.
