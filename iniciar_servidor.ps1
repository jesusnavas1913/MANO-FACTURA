<#
.SYNOPSIS
    Inicia Apache y MariaDB de XAMPP para usar MANO-FACTURA localmente (100% offline y gratis).
#>
param(
    [string]$XamppDir = "C:\xampp",
    [switch]$Silent
)

$myIni = Join-Path $XamppDir "mysql\bin\my.ini"
$mysqldExe = Join-Path $XamppDir "mysql\bin\mysqld.exe"
$httpdExe = Join-Path $XamppDir "apache\bin\httpd.exe"

$dbPort = 3306
if (Test-Path $myIni) {
    $line = Get-Content $myIni | Where-Object { $_ -match '^\s*port\s*=\s*(\d+)' } | Select-Object -First 1
    if ($line -match '(\d+)') { $dbPort = [int]$Matches[1] }
}

function Test-TcpPort([int]$Port) {
    try {
        $c = New-Object System.Net.Sockets.TcpClient
        $ar = $c.BeginConnect("127.0.0.1", $Port, $null, $null)
        $ok = $ar.AsyncWaitHandle.WaitOne(700, $false)
        if ($ok) { $c.EndConnect($ar) }
        $c.Close()
        return $ok
    } catch { return $false }
}

if (-not (Test-TcpPort $dbPort)) {
    if (-not $Silent) { Write-Host "Iniciando MariaDB (puerto $dbPort)..." -ForegroundColor Cyan }
    Start-Process -FilePath $mysqldExe -ArgumentList "--defaults-file=`"$myIni`" --standalone" -WorkingDirectory $XamppDir -WindowStyle Hidden
    Start-Sleep -Seconds 2
} else {
    if (-not $Silent) { Write-Host "MariaDB ya está corriendo en el puerto $dbPort." -ForegroundColor Green }
}

if (-not (Test-TcpPort 80)) {
    if (-not $Silent) { Write-Host "Iniciando Apache (puerto 80)..." -ForegroundColor Cyan }
    Start-Process -FilePath $httpdExe -WorkingDirectory $XamppDir -WindowStyle Hidden
    Start-Sleep -Seconds 2
} else {
    if (-not $Silent) { Write-Host "Apache ya está corriendo en el puerto 80." -ForegroundColor Green }
}

if (-not $Silent) {
    $lanIp = $null
    try {
        $lanIp = (Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
            Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.PrefixOrigin -ne 'WellKnown' } |
            Select-Object -First 1 -ExpandProperty IPAddress)
    } catch {}

    Write-Host ""
    Write-Host "Servicios activos (100% local, sin internet):" -ForegroundColor Green
    Write-Host "  - Caja (TPV):      http://localhost/dolibarr/htdocs/takepos/index.php"
    Write-Host "  - Panel Admin ERP: http://localhost/dolibarr/htdocs/custom/maxpos/index.php"
    if ($lanIp) {
        Write-Host ""
        Write-Host "Acceso desde otros PCs / celulares en el mismo Wi-Fi:" -ForegroundColor Yellow
        Write-Host "  - Caja (Red):      http://$lanIp/dolibarr/htdocs/takepos/index.php"
        Write-Host "  - Admin (Red):     http://$lanIp/dolibarr/htdocs/custom/maxpos/index.php"
    }
}
