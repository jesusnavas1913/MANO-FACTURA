@echo off
chcp 65001 >nul
title Max Ahorro Mayorista — Enlace Web en Vivo (Cloudflare Tunnel)
echo ====================================================================
echo   MAX AHORRO MAYORISTA — ACCESO WEB EN VIVO POR INTERNET (GRATIS)
echo ====================================================================
echo.
echo   Puerto local protegido: http://127.0.0.1:8088 (phpMyAdmin bloqueado)
echo   Espera 3 segundos y copia el enlace https://...trycloudflare.com
echo   (Para cerrar el acceso por internet, solo cierra esta ventana).
echo ====================================================================
echo.
if not exist "C:\xampp\cloudflared.exe" (
    echo [ERROR] No se encontro C:\xampp\cloudflared.exe
    pause
    exit /b 1
)
"C:\xampp\cloudflared.exe" tunnel --url http://127.0.0.1:8088 --no-autoupdate
pause
