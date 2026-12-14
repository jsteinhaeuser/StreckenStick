@echo off
rem StreckenStick - Start unter Windows. Copyright (c) 2026 Joerg Steinhaeuser - MIT-Lizenz
chcp 65001 >nul
title StreckenStick
cd /d "%~dp0"
if not exist "System\php-windows\php.exe" (
  echo.
  echo   StreckenStick: Bitte die ZIP-Datei zuerst entpacken
  echo   ^(Rechtsklick - "Alle extrahieren"^) und dann von dort starten.
  echo.
  echo   StreckenStick: Please extract the ZIP file first
  echo   ^(right-click - "Extract All"^) and start it from there.
  echo.
  pause
  exit /b 1
)
"System\php-windows\php.exe" -n "System\start.php"
pause >nul
