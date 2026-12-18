@echo off
title Max Ahorro Mayorista - Activar Arranque Automático con Windows
echo ====================================================================
echo   MAX AHORRO MAYORISTA - Configurando Servidor Local Automático
echo ====================================================================
echo.
echo Esto hará que Apache y MariaDB arranquen solos al prender el PC
echo (100%% local, gratis y sin necesidad de internet) y creará un acceso
echo directo en el Escritorio para abrir la Caja con 1 doble clic.
echo.

powershell.exe -NoProfile -ExecutionPolicy Bypass -Command ^
  "$ws = New-Object -ComObject WScript.Shell; " ^
  "$startup = [Environment]::GetFolderPath('Startup'); " ^
  "$desktop = [Environment]::GetFolderPath('Desktop'); " ^
  "$dir = '%~dp0'.TrimEnd('\'); " ^
  "$s1 = $ws.CreateShortcut((Join-Path $startup 'MaxAhorro_ServidorLocal.lnk')); " ^
  "$s1.TargetPath = 'powershell.exe'; " ^
  "$s1.Arguments = '-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File \"' + (Join-Path $dir 'iniciar_servidor.ps1') + '\" -Silent'; " ^
  "$s1.WorkingDirectory = $dir; " ^
  "$s1.WindowStyle = 7; " ^
  "$s1.Save(); " ^
  "$s2 = $ws.CreateShortcut((Join-Path $desktop 'Max Ahorro - Abrir Caja.lnk')); " ^
  "$s2.TargetPath = (Join-Path $dir 'ABRIR_MAX_AHORRO.bat'); " ^
  "$s2.WorkingDirectory = $dir; " ^
  "$s2.IconLocation = 'shell32.dll,21'; " ^
  "$s2.Save(); " ^
  "Write-Host 'OK: Arranque automático creado en Inicio de Windows.' -ForegroundColor Green; " ^
  "Write-Host 'OK: Acceso directo creado en el Escritorio (Max Ahorro - Abrir Caja).' -ForegroundColor Green"

echo.
echo Iniciando servicios ahora mismo...
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0iniciar_servidor.ps1"
echo.
pause
