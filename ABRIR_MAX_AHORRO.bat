@echo off
title Max Ahorro Mayorista - Iniciando Caja y Servidor Local
echo ============================================================
echo   MAX AHORRO MAYORISTA - Iniciando Apache y MariaDB Local
echo ============================================================
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0iniciar_servidor.ps1"
timeout /t 2 /nobreak >nul
start "" "http://localhost/dolibarr/htdocs/takepos/index.php"
exit
