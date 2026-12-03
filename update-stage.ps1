param(
    [Parameter(Mandatory = $true)]
    [ValidateRange(1, 99)]
    [int]$Stage
)

$ErrorActionPreference = "Stop"
$project = Split-Path -Parent $MyInvocation.MyCommand.Path

Set-Location $project

Write-Host ""
Write-Host "ACM CRM - Update Stage $Stage" -ForegroundColor Cyan
Write-Host "Project: $project"
Write-Host ""

if (-not (Test-Path ".\config\config.local.php")) {
    throw "Konfigurasi lokal tidak ditemukan. Update dibatalkan."
}

if (-not (Test-Path ".\database\schema.sql")) {
    throw "Skema database tidak ditemukan. Update dibatalkan."
}

Write-Host "Pemeriksaan dasar berhasil." -ForegroundColor Green
Write-Host "Belum ada perubahan kode yang diterapkan."
Write-Host "Tahap $Stage siap dihubungkan ke paket perubahan berikutnya."
