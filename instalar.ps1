<#
.SYNOPSIS
    Instala o actualiza el módulo MaxPOS / Mano-Factura sobre una instalación local de Dolibarr 24.0 en XAMPP.
.EXAMPLE
    .\instalar.ps1
    .\instalar.ps1 -DolibarrPath "C:\xampp\htdocs\dolibarr"
#>
param(
    [string]$DolibarrPath = "C:\xampp\htdocs\dolibarr"
)

$ErrorActionPreference = "Stop"
$RepoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path

if (-not (Test-Path (Join-Path $DolibarrPath "htdocs\main.inc.php"))) {
    Write-Error "No se encontró Dolibarr en '$DolibarrPath'. Clona primero Dolibarr 24.0 en esa ruta o pasa -DolibarrPath."
    exit 1
}

$customDst = Join-Path $DolibarrPath "htdocs\custom\maxpos"
$takeposDst = Join-Path $DolibarrPath "htdocs\takepos"

New-Item -ItemType Directory -Force -Path $customDst | Out-Null

Write-Host "Copiando módulo personalizado custom/maxpos..." -ForegroundColor Cyan
Copy-Item -Path (Join-Path $RepoRoot "htdocs\custom\maxpos\*") -Destination $customDst -Force

Write-Host "Copiando mejoras de TakePOS (index.php, invoice.php, receipt.php)..." -ForegroundColor Cyan
Copy-Item -Path (Join-Path $RepoRoot "htdocs\takepos\*") -Destination $takeposDst -Force

Write-Host ""
Write-Host "Instalación completada correctamente." -ForegroundColor Green
Write-Host "  - TPV (Caja):       http://localhost/dolibarr/htdocs/takepos/index.php"
Write-Host "  - Panel Admin ERP:  http://localhost/dolibarr/htdocs/custom/maxpos/index.php"
Write-Host ""
Write-Host "Nota: Las tablas llx_maxpos_* se crean automáticamente al abrir el Panel Admin por primera vez"
Write-Host "      (también puedes importar sql\schema_maxpos.sql manualmente)."
