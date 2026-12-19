@echo off
title Max Ahorro Mayorista - Bot WhatsApp IA
cd /d "C:\xampp\htdocs\dolibarr\maxpos_bot"
set "NODE_EXE=C:\Users\User\.tools\node-v22.23.4-win-x64\node.exe"
if not exist "%NODE_EXE%" set "NODE_EXE=node"
echo Iniciando motor del Bot WhatsApp IA en http://127.0.0.1:3850 ...
echo Abre el panel MaxPOS -> Bot WhatsApp IA para ver el codigo QR y encenderlo.
echo (Deja esta ventana abierta o minimizada mientras uses el bot)
echo.
"%NODE_EXE%" server.js
pause
