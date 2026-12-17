<#
.SYNOPSIS
    Configura MANO-FACTURA (Dolibarr 24.0 + TakePOS + MaxPOS ERP) automáticamente en un PC nuevo con XAMPP.
.DESCRIPTION
    1. Detecta la carpeta actual del repositorio (idealmente C:\xampp\htdocs\dolibarr) y XAMPP.
    2. Detecta el puerto de MariaDB en C:\xampp\mysql\bin\my.ini (3306 o 3307) e inicia Apache/MariaDB si no corren.
    3. Crea la base de datos 'dolibarr' e importa sql\base_inicial_colombia.sql (o un respaldo propio via -BackupSql).
    4. Genera htdocs\conf\conf.php con rutas locales exactas y una clave única aleatoria.
    5. Deja listo el TPV y el Panel Admin ERP.
.EXAMPLE
    .\configurar_en_otro_pc.ps1
    .\configurar_en_otro_pc.ps1 -BackupSql "D:\mi_usb\backup_dolibarr_20261217.sql"
#>
param(
    [string]$XamppDir = "C:\xampp",
    [string]$DbName = "dolibarr",
    [string]$DbUser = "root",
    [string]$DbPass = "",
    [int]$DbPort = 0,
    [string]$BackupSql = "",
    [switch]$ForceReimport
)

$ErrorActionPreference = "Stop"
$RepoRoot = (Resolve-Path (Split-Path -Parent $MyInvocation.MyCommand.Path)).Path
$HtdocsPath = Join-Path $RepoRoot "htdocs"
$DocsPath = Join-Path $RepoRoot "documents"

if (-not (Test-Path (Join-Path $HtdocsPath "main.inc.php"))) {
    Write-Error "No se encontró htdocs\main.inc.php en '$RepoRoot'."
    exit 1
}

$mysqlExe = Join-Path $XamppDir "mysql\bin\mysql.exe"
$mysqldExe = Join-Path $XamppDir "mysql\bin\mysqld.exe"
$myIni = Join-Path $XamppDir "mysql\bin\my.ini"
$httpdExe = Join-Path $XamppDir "apache\bin\httpd.exe"

if (-not (Test-Path $mysqlExe)) {
    Write-Error "No se encontró XAMPP en '$XamppDir'. Instala XAMPP (PHP 8.2 + MariaDB) o pasa -XamppDir."
    exit 1
}

# 1. Detectar puerto configurado en XAMPP my.ini si no se pasó -DbPort
if ($DbPort -le 0) {
    $DbPort = 3306
    if (Test-Path $myIni) {
        $portLine = Get-Content $myIni | Where-Object { $_ -match '^\s*port\s*=\s*(\d+)' } | Select-Object -First 1
        if ($portLine -match '(\d+)') {
            $DbPort = [int]$Matches[1]
        }
    }
}
Write-Host "Puerto MariaDB detectado en XAMPP: $DbPort" -ForegroundColor Cyan

# 2. Verificar si MariaDB y Apache están escuchando; iniciarlos si faltan
function Test-TcpPort([int]$Port) {
    try {
        $c = New-Object System.Net.Sockets.TcpClient
        $ar = $c.BeginConnect("127.0.0.1", $Port, $null, $null)
        $ok = $ar.AsyncWaitHandle.WaitOne(800, $false)
        if ($ok) { $c.EndConnect($ar) }
        $c.Close()
        return $ok
    } catch { return $false }
}

if (-not (Test-TcpPort $DbPort)) {
    Write-Host "Iniciando MariaDB de XAMPP en puerto $DbPort..." -ForegroundColor Yellow
    Start-Process -FilePath $mysqldExe -ArgumentList "--defaults-file=`"$myIni`" --standalone" -WorkingDirectory $XamppDir -WindowStyle Hidden
    $waited = 0
    while (-not (Test-TcpPort $DbPort) -and $waited -lt 20) {
        Start-Sleep -Seconds 1
        $waited++
    }
    if (-not (Test-TcpPort $DbPort)) {
        Write-Error "No se pudo iniciar MariaDB en el puerto $DbPort. Revisa XAMPP Control Panel."
        exit 1
    }
}

if (-not (Test-TcpPort 80)) {
    Write-Host "Iniciando Apache de XAMPP (puerto 80)..." -ForegroundColor Yellow
    Start-Process -FilePath $httpdExe -WorkingDirectory $XamppDir -WindowStyle Hidden
    Start-Sleep -Seconds 2
}

# 3. Preparar carpetas locales
New-Item -ItemType Directory -Force -Path $DocsPath | Out-Null
New-Item -ItemType Directory -Force -Path (Join-Path $DocsPath "maxpos_backups") | Out-Null

# 4. Crear base de datos e importar SQL si está vacía o se pidió -ForceReimport
$mysqlArgs = @("--host=127.0.0.1", "--port=$DbPort", "--user=$DbUser")
if ($DbPass -ne "") { $mysqlArgs += "--password=$DbPass" }

& $mysqlExe @mysqlArgs -e "CREATE DATABASE IF NOT EXISTS ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if ($LASTEXITCODE -ne 0) { Write-Error "Error creando base de datos '$DbName'."; exit 1 }

$tblCountRaw = & $mysqlExe @mysqlArgs -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DbName';"
$tblCount = [int]($tblCountRaw | Select-Object -First 1)

$sqlToImport = if ($BackupSql -ne "") { $BackupSql } else { Join-Path $RepoRoot "sql\base_inicial_colombia.sql" }

if ($tblCount -eq 0 -or $ForceReimport) {
    if (-not (Test-Path $sqlToImport)) {
        Write-Error "No se encontró el archivo SQL: $sqlToImport"
        exit 1
    }
    Write-Host "Importando base de datos desde $sqlToImport ..." -ForegroundColor Cyan
    Get-Content -Raw -Encoding UTF8 $sqlToImport | & $mysqlExe @mysqlArgs $DbName
    if ($LASTEXITCODE -ne 0) { Write-Error "Error importando SQL."; exit 1 }
    Write-Host "Base de datos importada correctamente." -ForegroundColor Green
} else {
    Write-Host "La base de datos '$DbName' ya tiene $tblCount tablas (usa -ForceReimport si deseas reemplazarla)." -ForegroundColor Yellow
}

# 5. Calcular URL relativa si el repo está dentro de C:\xampp\htdocs\...
$xamppHtdocs = (Resolve-Path (Join-Path $XamppDir "htdocs")).Path
$urlRoot = "http://localhost/dolibarr/htdocs"
if ($RepoRoot.StartsWith($xamppHtdocs, [System.StringComparison]::OrdinalIgnoreCase)) {
    $rel = $RepoRoot.Substring($xamppHtdocs.Length).Trim('\').Replace('\', '/')
    if ($rel -ne "") {
        $urlRoot = "http://localhost/$rel/htdocs"
    }
}

# 6. Generar htdocs\conf\conf.php con rutas reales y unique_id aleatorio
$confPath = Join-Path $HtdocsPath "conf\conf.php"
$bytes = New-Object byte[] 32
[System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$uniqueId = ($bytes | ForEach-Object { $_.ToString("x2") }) -join ""

$docRootFwd = $HtdocsPath.Replace('\', '/')
$customRootFwd = (Join-Path $HtdocsPath "custom").Replace('\', '/')
$dataRootFwd = $DocsPath.Replace('\', '/')

$confContent = @"
<?php
// Generado automáticamente por configurar_en_otro_pc.ps1 (MANO-FACTURA)
`$dolibarr_main_url_root='$urlRoot';
`$dolibarr_main_document_root='$docRootFwd';
`$dolibarr_main_url_root_alt='/custom';
`$dolibarr_main_document_root_alt='$customRootFwd';
`$dolibarr_main_data_root='$dataRootFwd';
`$dolibarr_main_db_host='127.0.0.1';
`$dolibarr_main_db_port='$DbPort';
`$dolibarr_main_db_name='$DbName';
`$dolibarr_main_db_prefix='llx_';
`$dolibarr_main_db_user='$DbUser';
`$dolibarr_main_db_pass='$DbPass';
`$dolibarr_main_db_type='mysqli';
`$dolibarr_main_db_character_set='utf8';
`$dolibarr_main_db_collation='utf8_unicode_ci';
`$dolibarr_main_authentication='dolibarr';
`$dolibarr_main_prod='0';
`$dolibarr_main_force_https='0';
`$dolibarr_main_restrict_os_commands='mariadb-dump, mariadb, mysqldump, mysql, pg_dump, pg_restore, clamdscan, clamdscan.exe, ls, tar, gzip, bzip2, zstd';
`$dolibarr_main_restrict_eval_methods='getDolGlobalString, getDolGlobalInt, getDolCurrency, getDolEntity, getDolDBType, fetchNoCompute, hasRight, isAdmin, isModEnabled, isStringVarMatching, dolSort, abs, min, max, round, dol_now, preg_match';
`$dolibarr_nocsrfcheck='0';
`$dolibarr_main_instance_unique_id='$uniqueId';
`$dolibarr_mailing_limit_sendbyweb='0';
`$dolibarr_mailing_limit_sendbycli='0';
`$dolibarr_main_distrib='standard';
"@

Set-Content -Path $confPath -Value $confContent -Encoding UTF8

# 7. Actualizar puerto de mysqldump en api_erp.php si este PC usa un puerto distinto de 3307
$apiErpPath = Join-Path $HtdocsPath "custom\maxpos\api_erp.php"
if ($DbPort -ne 3307 -and (Test-Path $apiErpPath)) {
    $apiSrc = Get-Content -Raw -Encoding UTF8 $apiErpPath
    $apiSrc = $apiSrc -replace '--port=\d+', "--port=$DbPort"
    Set-Content -Path $apiErpPath -Value $apiSrc -Encoding UTF8
}

Write-Host ""
Write-Host "============================================================" -ForegroundColor Green
Write-Host "  MANO-FACTURA LISTO Y CONFIGURADO EN ESTE PC" -ForegroundColor Green
Write-Host "============================================================" -ForegroundColor Green
Write-Host "  TPV (Caja):        $urlRoot/takepos/index.php"
Write-Host "  Panel Admin ERP:   $urlRoot/custom/maxpos/index.php"
Write-Host "  Dolibarr ERP:      $urlRoot/"
Write-Host ""
if ($BackupSql -eq "") {
    Write-Host "  Usuario inicial:   admin" -ForegroundColor Yellow
    Write-Host "  Clave inicial:     Admin1234!  (cámbiala al entrar)" -ForegroundColor Yellow
} else {
    Write-Host "  Se restauró tu respaldo personalizado: $BackupSql" -ForegroundColor Yellow
}
Write-Host "============================================================" -ForegroundColor Green
