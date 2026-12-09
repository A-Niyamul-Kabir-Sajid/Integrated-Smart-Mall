@echo off
setlocal
title Map Service
cd /d "%~dp0map-service" || exit /b 1
echo Map Service - http://127.0.0.1:8100/
call php artisan serve --host=127.0.0.1 --port=8100 --tries=1
if not errorlevel 1 exit /b 0
echo Server startup failed. See the message above.
pause
exit /b 1
