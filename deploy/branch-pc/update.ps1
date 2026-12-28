# শাখার কম্পিউটারে নতুন ভার্সন বসানো (মূল সাইট আপডেটের পর - দুটোর ভার্সন মিলতে হবে, নইলে সিংক থামে)
#   powershell -ExecutionPolicy Bypass -File update.ps1 -Zip D:\downloads\shop-YYYYMMDD.zip
# আগে জিপ যাচাই, সব পাঠানো (sync:run), ব্যাকআপ, তারপর নতুন কোড (.env/storage রেখে), মাইগ্রেশন।
param(
    [Parameter(Mandatory = $true)][string]$Zip,
    [string]$AppDir = '',
    [string]$Php = 'C:\xampp\php\php.exe',
    [string]$TaskPrefix = 'ShopBranch'
)
$ErrorActionPreference = 'Stop'
# param()-এর ভেতরে PowerShell 5.1-এ $PSScriptRoot খালি থাকে, তাই এখানে; backend = deploy\branch-pc-এর দুই ধাপ উপরে
if (-not $AppDir) { $AppDir = Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) 'backend' }
# আগে নতুন ফাইল খুলে দেখা: জিপ ভাঙা বা ভুল হলে চালু দোকানে হাতই পড়ে না
$Zip = (Resolve-Path $Zip).Path
$tmp = Join-Path $env:TEMP ('shop-update-' + (Get-Date -Format 'yyyyMMddHHmmss'))
New-Item -ItemType Directory -Force $tmp | Out-Null
Write-Host '1/5 Checking the new version...'
& "$env:SystemRoot\System32\tar.exe" -x -f $Zip -C $tmp
if ($LASTEXITCODE -ne 0) { throw 'unzip failed - nothing was changed' }
foreach ($need in 'backend\artisan', 'backend\VERSION', 'backend\vendor\autoload.php', 'backend\public\index.php') {
    if (-not (Test-Path (Join-Path $tmp $need))) { throw "this zip is not a shop release ($need is missing) - nothing was changed" }
}
Push-Location $AppDir
Write-Host '2/5 Sending pending changes, backup...'; & $Php artisan sync:run
& $Php artisan sync:backup
if ($LASTEXITCODE -ne 0) { throw 'backup failed - nothing was changed' }
Write-Host '3/5 Stopping tasks...'
try {
    foreach ($t in 'Scheduler', 'Server') { Disable-ScheduledTask -TaskName "$TaskPrefix-$t" | Out-Null; Stop-ScheduledTask -TaskName "$TaskPrefix-$t" }
    # টাস্ক থামালে শুধু wscript যায়; পুরনো cmd আর php আলাদা করে বন্ধ করতে হয়
    & (Join-Path $PSScriptRoot 'stop-server.ps1') -AppDir $AppDir
    Write-Host '4/5 Copying new code (keeps .env and storage)...'
    robocopy (Join-Path $tmp 'backend') $AppDir /E /NFL /NDL /NJH /NJS /NP /XD storage /XF .env | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
    # এই ফোল্ডারের স্ক্রিপ্টগুলোও নতুন হয় (সার্ভার এখন বন্ধ, তাই start-server.bat বদলানো নিরাপদ)
    $new = Join-Path $tmp 'deploy\branch-pc'
    if (Test-Path $new) { Copy-Item (Join-Path $new '*') $PSScriptRoot -Force }
    & $Php artisan optimize:clear | Out-Null # আগে: মাইগ্রেশন ব্যর্থ হলেও নতুন কোড পুরনো cache-এ চলে না
    Write-Host '5/5 Migrating...'
    & $Php artisan migrate --force
    if ($LASTEXITCODE -ne 0) { throw 'migrate failed - restore the backup from storage\app\private\local-backups' }
    & $Php artisan optimize | Out-Null; & $Php artisan filament:optimize | Out-Null
} finally {
    # ভুল হলেও দোকান বন্ধ পড়ে থাকে না
    foreach ($t in 'Server', 'Scheduler') { Enable-ScheduledTask -TaskName "$TaskPrefix-$t" | Out-Null; Start-ScheduledTask -TaskName "$TaskPrefix-$t" }
    Remove-Item -Recurse -Force $tmp -ErrorAction SilentlyContinue
}
& $Php artisan sync:run
Pop-Location
Write-Host 'Updated.' -ForegroundColor Green
