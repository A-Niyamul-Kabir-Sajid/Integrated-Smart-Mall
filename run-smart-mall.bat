@echo off
setlocal
title Integrated Smart Mall
cd /d "%~dp0" || exit /b 1
echo Integrated Smart Mall - http://127.0.0.1:8000/
call php artisan serve --host=127.0.0.1 --port=8000 --tries=1
if not errorlevel 1 exit /b 0
echo Server startup failed. See the message above.
pause
exit /b 1
