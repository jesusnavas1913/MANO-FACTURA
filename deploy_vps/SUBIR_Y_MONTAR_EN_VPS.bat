@echo off
chcp 65001 >nul
setlocal EnableDelayedExpansion
title Max Ahorro Mayorista — Subir e Instalar en VPS 24/7

echo ====================================================================
echo   MAX AHORRO MAYORISTA — MIGRADOR AUTOMATICO A SERVIDOR VPS 24/7
echo ====================================================================
echo.
echo   Este asistente va a:
echo     1. Exportar una copia fresca de TODOS tus productos, precios,
echo        facturas, cierre de caja y cuaderno contable desde tu XAMPP.
echo     2. Subirla de forma segura (SSH/SCP) a tu servidor VPS Ubuntu.
echo     3. Instalar todo automaticamente (Dolibarr + MaxPOS + Bot WhatsApp 24/7).
echo.

set /p VPS_IP="Escribe la IP publica de tu servidor VPS (ej: 147.93.xx.xx): "
if "%VPS_IP%"=="" (
    echo [ERROR] Debes escribir la IP de tu VPS.
    pause
    exit /b 1
)

set /p VPS_USER="Usuario SSH del VPS [Enter para 'root']: "
if "%VPS_USER%"=="" set VPS_USER=root

set /p VPS_DOMAIN="Dominio apuntando al VPS (opcional, ej: caja.maxahorro.com — Enter para omitir): "

set BKP_DIR=C:\xampp\htdocs\dolibarr\documents\maxpos_backups
if not exist "%BKP_DIR%" mkdir "%BKP_DIR%"
set SQL_LOCAL=%BKP_DIR%\dolibarr_maxahorro_vps.sql

echo.
echo [1/4] Exportando base de datos local completa (127.0.0.1:3307)...
if not exist "C:\xampp\mysql\bin\mysqldump.exe" (
    echo [ERROR] No se encontro C:\xampp\mysql\bin\mysqldump.exe
    pause
    exit /b 1
)
"C:\xampp\mysql\bin\mysqldump.exe" --host=127.0.0.1 --port=3307 --user=root --single-transaction --routines --triggers dolibarr --result-file="%SQL_LOCAL%"
if errorlevel 1 (
    echo [ERROR] Fallo la exportacion de la base de datos. Verifica que XAMPP MariaDB este encendido.
    pause
    exit /b 1
)
echo       Respaldo exportado en: %SQL_LOCAL%

echo.
echo [2/4] Subiendo respaldo e instalador al VPS (%VPS_USER%@%VPS_IP%)...
echo       (Te pedira la contrasena SSH de tu VPS — es normal que no se vean los caracteres al escribirla).
scp "%SQL_LOCAL%" "%~dp0instalar_vps.sh" %VPS_USER%@%VPS_IP%:/root/
if errorlevel 1 (
    echo [ERROR] No se pudo conectar por SCP al VPS. Revisa la IP, usuario y contrasena.
    pause
    exit /b 1
)

if exist "C:\xampp\htdocs\dolibarr\maxpos_bot\config.json" (
    echo.
    echo [3/4] Subiendo configuracion privada del Bot WhatsApp (clave IA Groq y textos del negocio)...
    scp "C:\xampp\htdocs\dolibarr\maxpos_bot\config.json" %VPS_USER%@%VPS_IP%:/root/bot_config.json
) else (
    echo [3/4] No se encontro config.json local del bot (puedes configurar la clave luego en el panel).
)

echo.
echo [4/4] Ejecutando instalacion automatica 24/7 en el VPS (tarda aprox. 2-3 minutos)...
set DOMAIN_ARG=
if not "%VPS_DOMAIN%"=="" set DOMAIN_ARG=--domain %VPS_DOMAIN%

ssh -t %VPS_USER%@%VPS_IP% "sed -i 's/\r$//' /root/instalar_vps.sh && sudo bash /root/instalar_vps.sh --sql /root/dolibarr_maxahorro_vps.sql %DOMAIN_ARG%"

echo.
echo ====================================================================
echo   PROCESO TERMINADO. Si todo salio OK, abre el enlace mostrado arriba!
echo ====================================================================
pause
