#!/usr/bin/env bash
# ==============================================================================
# AwakAi - Docker Compose Build, Run, Status & Log Stream Script
# Usage:
#   ./runing.sh                 -> Build, start all containers, and follow logs
#   ./runing.sh backend horizon -> Build, start all, and follow logs for specific services
#   ./runing.sh --no-build      -> Start all containers without rebuilding and follow logs
#   ./runing.sh --migrate       -> Build, start, run Laravel migrate --seed, and follow logs
# ==============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "${SCRIPT_DIR}"

DO_BUILD=true
DO_MIGRATE=false
SERVICES=()

for arg in "$@"; do
  case "$arg" in
    --no-build)
      DO_BUILD=false
      ;;
    --migrate|--seed)
      DO_MIGRATE=true
      ;;
    -h|--help)
      sed -n '2,9p' "$0"
      exit 0
      ;;
    *)
      SERVICES+=("$arg")
      ;;
  esac
done

# Detect Docker Compose CLI (v2 plugin vs standalone v1)
if docker compose version >/dev/null 2>&1; then
  COMPOSE_CMD=(docker compose)
elif command -v docker-compose >/dev/null 2>&1; then
  COMPOSE_CMD=(docker-compose)
else
  echo "[ERROR] Docker Compose tidak ditemukan. Pastikan Docker Desktop / Engine terpasang."
  exit 1
fi

# Ensure Docker daemon is running
if ! docker info >/dev/null 2>&1; then
  echo "[ERROR] Docker daemon belum berjalan. Nyalakan Docker Desktop terlebih dahulu."
  exit 1
fi

# Create .env from .env.example if missing
if [ ! -f ".env" ] && [ -f ".env.example" ]; then
  echo "[INFO] .env tidak ditemukan, menyalin dari .env.example..."
  cp .env.example .env
fi

if [ "${DO_BUILD}" = true ]; then
  echo "[1/4] Menjalankan docker compose build..."
  "${COMPOSE_CMD[@]}" build ${SERVICES[@]+"${SERVICES[@]}"}
else
  echo "[1/4] Melewati build (--no-build)..."
fi

echo "[2/4] Menjalankan container (up -d)..."
"${COMPOSE_CMD[@]}" up -d --remove-orphans

if [ "${DO_MIGRATE}" = true ]; then
  echo "[INFO] Menunggu backend siap lalu menjalankan migrate --seed..."
  sleep 3
  "${COMPOSE_CMD[@]}" exec -T backend php artisan migrate --seed --force
fi

echo "[3/4] Status container saat ini:"
"${COMPOSE_CMD[@]}" ps

echo "[4/4] Menampilkan live logs (tekan Ctrl+C untuk berhenti melihat log)..."
"${COMPOSE_CMD[@]}" logs -f --tail=100 ${SERVICES[@]+"${SERVICES[@]}"}
