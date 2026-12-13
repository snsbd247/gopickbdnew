@echo off
rem এখনই সিংক (ইন্টারনেট এলে সাথে সাথে পাঠাতে চাইলে)। ব্যবহার: sync-now.bat "C:\xampp\php\php.exe" "D:\shop\backend"
cd /d "%~2"
"%~1" artisan sync:run
"%~1" artisan sync:status
pause
