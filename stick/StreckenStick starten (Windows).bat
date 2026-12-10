@echo off
rem StreckenStick - Start unter Windows. Copyright (c) 2026 Joerg Steinhaeuser - MIT-Lizenz
chcp 65001 >nul
title StreckenStick
cd /d "%~dp0"
"System\php-windows\php.exe" -n "System\start.php"
echo.
echo Dieses Fenster kann jetzt geschlossen werden.
pause >nul
