# শাখার কম্পিউটারে দোকানের সফটওয়্যার বসানো (অফলাইন সিংক - plan.md §১৪.ছ ধাপ ৪)
#
# যা লাগবে (আগে থেকে): XAMPP (PHP 8.2+ আর MySQL/MariaDB) - সাধারণত C:\xampp
# release zip খুলে যে ফোল্ডারে backend আছে, সেখান থেকে চালান (অ্যাডমিন PowerShell):
#   powershell -ExecutionPolicy Bypass -File install.ps1 -CloudUrl https://shop.com -PairCode ABCD-EFGH
#
# কী করে:
#   1) .env বানায় (লোকাল DB, নতুন APP_KEY) - কোনো পাসওয়ার্ড/টোকেন স্ক্রিপ্টে লেখা থাকে না
#   2) DB তৈরি + মাইগ্রেশন
#   3) মূল সাইটের সাথে জোড়া (sync:pair) - শুরুর ডেটা নামায়
#   4) Windows Task Scheduler-এ দুটো কাজ: প্রতি মিনিটে scheduler (সিংক, কিউ, ব্যাকআপ) আর সার্ভার (অ্যাডমিন ছাড়াও চলে)
#   5) ডেস্কটপে শর্টকাট: http://localhost:PORT/admin

param(
    [Parameter(Mandatory = $true)][string]$CloudUrl,
    [Parameter(Mandatory = $true)][string]$PairCode,
    [string]$AppDir = '',
    [string]$Php = 'C:\xampp\php\php.exe',
    [string]$Mysql = 'C:\xampp\mysql\bin\mysql.exe',
    [string]$DbName = 'shop_branch',
    [string]$DbUser = 'root',
    [string]$DbPass = '',
    [int]$Port = 8080,
    [string]$TaskPrefix = 'ShopBranch',
    [string]$Htdocs = '',    # Apache দিয়েও খুলতে: -Htdocs C:\xampp\htdocs -WebPath shop  =>  http://localhost/shop
    [string]$WebPath = '',
    [switch]$NoTasks   # শুধু পরীক্ষার জন্য: Task Scheduler/শর্টকাট বানায় না
)

$ErrorActionPreference = 'Stop'
# param()-এর ভেতরে PowerShell 5.1-এ $PSScriptRoot খালি থাকে, তাই এখানে; backend = deploy\branch-pc-এর দুই ধাপ উপরে
if (-not $AppDir) { $AppDir = Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) 'backend' }
function Step($m) { Write-Host "`n== $m" -ForegroundColor Cyan }

if (-not (Test-Path (Join-Path $AppDir 'artisan'))) { throw "App not found in $AppDir (artisan missing). Use -AppDir." }
if (-not (Test-Path $Php)) { throw "PHP not found: $Php (install XAMPP or pass -Php)" }
if (-not (Test-Path $Mysql)) { throw "MySQL client not found: $Mysql (pass -Mysql)" }

Step '1/6 Checking PHP'
$ver = & $Php -r 'echo PHP_VERSION;'
if ([version]($ver -replace '[^0-9.].*$', '') -lt [version]'8.2') { throw "PHP $ver is too old - need 8.2 or newer." }
$mods = & $Php -m
foreach ($m in 'pdo_mysql', 'mbstring', 'openssl', 'curl', 'fileinfo', 'intl', 'gd', 'zip') {
    if ($mods -notcontains $m) { throw "PHP extension '$m' is off - enable it in php.ini (remove ; before extension=$m)." }
}
Write-Host "PHP $ver OK"

Step '2/6 Writing .env'
$envFile = Join-Path $AppDir '.env'
if (Test-Path $envFile) {
    Copy-Item $envFile "$envFile.before-install" -Force
}
$lines = @(
    'APP_NAME="Shop branch"', 'APP_ENV=production', 'APP_KEY=', 'APP_DEBUG=false', 'APP_TIMEZONE=Asia/Dhaka',
    "APP_URL=http://localhost:$Port", 'APP_LOCALE=en', 'APP_FALLBACK_LOCALE=en',
    'LOG_CHANNEL=daily', 'LOG_LEVEL=warning',
    'DB_CONNECTION=mysql', 'DB_HOST=127.0.0.1', 'DB_PORT=3306', "DB_DATABASE=$DbName", "DB_USERNAME=$DbUser", "DB_PASSWORD=$DbPass",
    'DB_COLLATION=utf8mb4_unicode_ci',
    'SESSION_DRIVER=file', 'SESSION_LIFETIME=720', 'CACHE_STORE=file', 'QUEUE_CONNECTION=database', 'FILESYSTEM_DISK=public', 'MAIL_MAILER=log'
)
Set-Content -Path $envFile -Value $lines -Encoding ascii
Push-Location $AppDir
& $Php artisan key:generate --force
if ($LASTEXITCODE -ne 0) { throw 'key:generate failed' }

Step '3/6 Database'
$pw = @(); if ($DbPass -ne '') { $pw = @("-p$DbPass") }
& $Mysql -u $DbUser @pw -e "CREATE DATABASE IF NOT EXISTS ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if ($LASTEXITCODE -ne 0) { throw 'Could not create the database (is MySQL running in XAMPP?)' }
& $Php artisan migrate --force
if ($LASTEXITCODE -ne 0) { throw 'migrate failed' }
& $Php artisan storage:link 2>$null

if ($Htdocs -ne '' -and $WebPath -ne '') {
    $link = Join-Path $Htdocs $WebPath
    if (Test-Path $link) { Write-Host "$link already exists - left as it is." }
    else { New-Item -ItemType Junction -Path $link -Target (Join-Path $AppDir 'public') | Out-Null; Write-Host "Also at http://localhost/$WebPath/admin" }
}

Step '4/6 Pairing with the main site (downloads data - a few minutes)'
& $Php artisan sync:pair $CloudUrl $PairCode --force
if ($LASTEXITCODE -ne 0) { throw 'Pairing failed - check the internet and the code (valid 30 minutes).' }
& $Php artisan optimize
& $Php artisan filament:optimize

if ($NoTasks) { Pop-Location; Write-Host "`nInstalled (no tasks)." -ForegroundColor Green; exit 0 }

Step '5/6 Scheduled tasks'
# অ্যাডমিন PowerShell: SYSTEM হিসেবে (লগইন ছাড়াও চলে)। সাধারণ ইউজার: ওই ইউজার লগইন করা থাকলে চলে।
$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
$hidden = Join-Path $PSScriptRoot 'run-hidden.vbs'
function New-ShopTask($Name, $Bat, $More, $Limit) {
    $arg = "`"$hidden`" `"$(Join-Path $PSScriptRoot $Bat)`" `"$Php`" `"$AppDir`" $More".Trim()
    $act = New-ScheduledTaskAction -Execute "$env:SystemRoot\System32\wscript.exe" -Argument $arg
    # প্রতি মিনিটে; আগেরটা চলতে থাকলে নতুন শুরু হয় না (সার্ভার বন্ধ হয়ে গেলে এক মিনিটে আবার চালু)
    $trg = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
    $set = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -ExecutionTimeLimit $Limit
    $p = @{ TaskName = $Name; Action = $act; Trigger = $trg; Settings = $set; Force = $true }
    if ($admin) { $p.Principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest }
    Register-ScheduledTask @p | Out-Null
    Start-ScheduledTask -TaskName $Name
}
New-ShopTask "$TaskPrefix-Server" 'start-server.bat' "$Port" ([TimeSpan]::Zero)
New-ShopTask "$TaskPrefix-Scheduler" 'run-scheduler.bat' '' (New-TimeSpan -Minutes 30)
Write-Host "Tasks created ($(if ($admin) { 'run always' } else { 'run while this user is logged in' }))."

Step '6/6 Desktop shortcut'
$desk = [Environment]::GetFolderPath($(if ($admin) { 'CommonDesktopDirectory' } else { 'Desktop' }))
Set-Content -Path (Join-Path $desk 'Shop (branch).url') -Value @('[InternetShortcut]', "URL=http://localhost:$Port/admin") -Encoding ascii
Pop-Location

Write-Host "`nDone. Open http://localhost:$Port/admin (same login as the main site)." -ForegroundColor Green
Write-Host "Other computers in the shop can use http://<this-PC-IP>:$Port/admin (allow port $Port in Windows Firewall)."
