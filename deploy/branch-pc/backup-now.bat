@echo off
rem লোকাল DB-র ব্যাকআপ এখনই (প্রতিদিন দুপুরে নিজে থেকেও হয়)। ফাইল: backend\storage\app\private\local-backups
cd /d "%~2"
"%~1" artisan sync:backup
pause
