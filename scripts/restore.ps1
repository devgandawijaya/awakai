# ==============================================================================
# AwakAi SaaS - Windows PowerShell Disaster Recovery Restore Script
# ==============================================================================
param(
    [Parameter(Mandatory=$true)]
    [string]$BackupFile,
    [string]$DbHost = "127.0.0.1",
    [string]$DbPort = "5432",
    [string]$DbName = "awakai_db",
    [string]$DbUser = "awakai_user"
)

if (-not (Test-Path $BackupFile)) {
    Write-Error "File backup tidak ditemukan: $BackupFile"
    exit 1
}

Write-Output "=== MEMULAI RESTORE DATABASE AWAKAI ==="
Write-Output "Target: $DbName di $DbHost:$DbPort"

if (Get-Command pg_restore -ErrorAction SilentlyContinue) {
    & pg_restore -h $DbHost -p $DbPort -U $DbUser -d $DbName -c $BackupFile
    Write-Output "Restore database selesai."
} else {
    Write-Output "pg_restore CLI tidak ditemukan di PATH. Jalankan melalui Docker container Postgres."
}
