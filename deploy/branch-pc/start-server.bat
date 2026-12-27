@echo off
rem শাখার কম্পিউটারে দোকানের সার্ভার (install.ps1 থেকে Task Scheduler চালায়)। বন্ধ হয়ে গেলে ৫ সেকেন্ডে আবার চালু।
rem ব্যবহার: start-server.bat "C:\xampp\php\php.exe" "D:\shop\backend" 8080
set PHP=%~1
set APP=%~2
set PORT=%~3
if "%PORT%"=="" set PORT=8080
rem আগের কোনো সার্ভার রয়ে গেলে আগে সেটা বন্ধ (একই পোর্টে দুটো চলে না)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0stop-server.ps1" -AppDir "%APP%" -Port %PORT%
cd /d "%APP%\public"
:loop
"%PHP%" -d variables_order=EGPCS -S 0.0.0.0:%PORT% ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
timeout /t 5 /nobreak >nul
goto loop
