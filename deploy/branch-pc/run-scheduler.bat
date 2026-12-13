@echo off
rem Every minute: sync, queue, backup. Usage: run-scheduler.bat "C:\xampp\php\php.exe" "D:\shop\backend"
cd /d "%~2"
"%~1" artisan schedule:run >nul 2>&1
