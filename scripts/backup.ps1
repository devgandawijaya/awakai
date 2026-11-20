# ==============================================================================
# AwakAi SaaS - Windows PowerShell Backup Script
# ==============================================================================
param(
    [string]$BackupDir = "D:\Frontend\awakai\backups",
    [string]$DbHost = "127.0.0.1",
    [string]$DbPort = "5432",
    [string]$DbName = "awakai_db",
    [string]$DbUser = "awakai_user",
    [int]$RetentionDays = 14
)

$BackupDate = Get-Date -Format "yyyyMMdd_HHmmss"
$DbBackupFolder = Join-Path $BackupDir "database"
$StorageBackupFolder = Join-Path $BackupDir "storage"
$LogFolder = Join-Path $BackupDir "logs"

New-Item -ItemType Directory -Force -Path $DbBackupFolder | Out-Null
New-Item -ItemType Directory -Force -Path $StorageBackupFolder | Out-Null
New-Item -ItemType Directory -Force -Path $LogFolder | Out-Null

$LogFile = Join-Path $LogFolder "backup_$BackupDate.log"

function Write-Log {
    param([string]$Message)
    $Timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    $Line = "[$Timestamp] $Message"
    Write-Output $Line
    Add-Content -Path $LogFile -Value $Line
}

Write-Log "=== MEMULAI BACKUP AWAKAI SAAS [$BackupDate] ==="

# 1. Database Dump
$OutputFile = Join-Path $DbBackupFolder "awakai_db_$BackupDate.sql"
Write-Log "Memulai backup database $DbName..."

if (Get-Command pg_dump -ErrorAction SilentlyContinue) {
    & pg_dump -h $DbHost -p $DbPort -U $DbUser -d $DbName -F c -f $OutputFile
    Write-Log "Backup database selesai: $OutputFile"
} else {
    Write-Log "[CATATAN] pg_dump CLI tidak terdeteksi di PATH host. Gunakan docker exec pada production."
}

# 2. Retensi 14 hari
$CutoffDate = (Get-Date).AddDays(-$RetentionDays)
Get-ChildItem -Path $DbBackupFolder -Filter "*.sql" | Where-Object { $_.LastWriteTime -lt $CutoffDate } | Remove-Item -Force
Write-Log "Pembersihan retensi backup selesai."
Write-Log "=== BACKUP SELESAI [$BackupDate] ==="
