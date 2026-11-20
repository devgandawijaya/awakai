#!/usr/bin/env bash
# ==============================================================================
# AwakAi SaaS - Production Database & Storage Backup Script
# Automated Daily/Weekly Backup with Compression, Checksum & 14-Day Retention
# ==============================================================================

set -euo pipefail

# Konfigurasi Direktori & Timestamp
BACKUP_DATE=$(date +"%Y%m%d_%H%M%S")
BACKUP_DIR="${BACKUP_DIR:-/var/backups/awakai}"
STORAGE_DIR="${STORAGE_DIR:-/var/www/html/storage/app}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"

# Konfigurasi Database PostgreSQL (dari env atau default container)
DB_HOST="${DB_HOST:-postgres}"
DB_PORT="${DB_PORT:-5432}"
DB_DATABASE="${DB_DATABASE:-awakai_db}"
DB_USERNAME="${DB_USERNAME:-awakai_user}"
export PGPASSWORD="${DB_PASSWORD:-awakai_secret}"

mkdir -p "${BACKUP_DIR}/database"
mkdir -p "${BACKUP_DIR}/storage"
mkdir -p "${BACKUP_DIR}/logs"

LOG_FILE="${BACKUP_DIR}/logs/backup_${BACKUP_DATE}.log"

log() {
    echo "[$(date +'%Y-%m-%d %H:%M:%S')] $1" | tee -a "${LOG_FILE}"
}

log "=== MEMULAI PROSES BACKUP AWAKAI SAAS [${BACKUP_DATE}] ==="

# 1. Backup PostgreSQL Database dengan Gzip
DB_BACKUP_FILE="${BACKUP_DIR}/database/awakai_db_${BACKUP_DATE}.sql.gz"
log "Dumping database '${DB_DATABASE}' dari host '${DB_HOST}'..."

pg_dump -h "${DB_HOST}" -p "${DB_PORT}" -U "${DB_USERNAME}" -d "${DB_DATABASE}" \
    --no-owner --no-privileges --clean --if-exists | gzip -9 > "${DB_BACKUP_FILE}"

# Hitung SHA-256 Checksum untuk integritas
sha256sum "${DB_BACKUP_FILE}" > "${DB_BACKUP_FILE}.sha256"
log "Database dump selesai: $(du -h "${DB_BACKUP_FILE}" | cut -f1)"

# 2. Backup Berkas Media Storage
STORAGE_BACKUP_FILE="${BACKUP_DIR}/storage/awakai_storage_${BACKUP_DATE}.tar.gz"
if [ -d "${STORAGE_DIR}" ]; then
    log "Mengarsipkan media storage dari '${STORAGE_DIR}'..."
    tar -czf "${STORAGE_BACKUP_FILE}" -C "${STORAGE_DIR}" .
    sha256sum "${STORAGE_BACKUP_FILE}" > "${STORAGE_BACKUP_FILE}.sha256"
    log "Arsip storage selesai: $(du -h "${STORAGE_BACKUP_FILE}" | cut -f1)"
else
    log "Direktori storage tidak ditemukan, lewati backup storage lokal."
fi

# 3. Kebijakan Retensi Berkas Backup (Hapus backup > 14 hari)
log "Membersihkan arsip backup yang berusia lebih dari ${RETENTION_DAYS} hari..."
find "${BACKUP_DIR}/database" -type f -name "awakai_db_*.sql.gz*" -mtime "+${RETENTION_DAYS}" -delete
find "${BACKUP_DIR}/storage" -type f -name "awakai_storage_*.tar.gz*" -mtime "+${RETENTION_DAYS}" -delete
find "${BACKUP_DIR}/logs" -type f -name "backup_*.log" -mtime "+${RETENTION_DAYS}" -delete

log "=== PROSES BACKUP SELESAI DENGAN SUKSES [${BACKUP_DATE}] ==="
