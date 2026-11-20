#!/usr/bin/env bash
# ==============================================================================
# AwakAi SaaS - Disaster Recovery / Database Restore Script
# ==============================================================================

set -euo pipefail

if [ -z "${1:-}" ]; then
    echo "Penggunaan: ./restore.sh <path_to_backup.sql.gz>"
    echo "Contoh: ./restore.sh /var/backups/awakai/database/awakai_db_20261120_100000.sql.gz"
    exit 1
fi

BACKUP_FILE="$1"
DB_HOST="${DB_HOST:-postgres}"
DB_PORT="${DB_PORT:-5432}"
DB_DATABASE="${DB_DATABASE:-awakai_db}"
DB_USERNAME="${DB_USERNAME:-awakai_user}"
export PGPASSWORD="${DB_PASSWORD:-awakai_secret}"

echo "=== MEMULAI PEMULIHAN DATABASE DARI: ${BACKUP_FILE} ==="

if [ ! -f "${BACKUP_FILE}" ]; then
    echo "Error: File backup tidak ditemukan: ${BACKUP_FILE}"
    exit 1
fi

# Cek checksum jika tersedia
if [ -f "${BACKUP_FILE}.sha256" ]; then
    echo "Memverifikasi integritas checksum SHA-256..."
    sha256sum -c "${BACKUP_FILE}.sha256"
fi

echo "Memulihkan database '${DB_DATABASE}' pada host '${DB_HOST}'..."
gunzip -c "${BACKUP_FILE}" | psql -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USERNAME}" -d "${DB_DATABASE}"

echo "=== PEMULIHAN DATABASE SELESAI DENGAN SUKSES ==="
