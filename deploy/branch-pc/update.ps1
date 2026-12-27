# শাখার কম্পিউটারে নতুন ভার্সন বসানো (মূল সাইট আপডেটের পর - দুটোর ভার্সন মিলতে হবে, নইলে সিংক থামে)
#   powershell -ExecutionPolicy Bypass -File update.ps1 -Zip D:\downloads\shop-YYYYMMDD.zip
# আগে সব পাঠানো (sync:run), ব্যাকআপ, তারপর নতুন কোড (.env/storage রেখে), মাইগ্রেশন।
param(
    [Parameter(Mandatory = $true)][string]$Zip,
    [string]$AppDir = '',
    [string]$Php = 'C:\xampp\php\php.exe',
    [string]$TaskPrefix = 'ShopBranch'
)
$ErrorActionPreference = 'Stop'
# param()-এর ভেতরে PowerShell 5.1-এ $PSScriptRoot খালি থাকে, তাই এখানে; backend = deploy\branch-pc-এর দুই ধাপ উপরে
if (-not $AppDir) { $AppDir = Join-Path (Split-Path -Parent (Split-Path -Parent $PSScriptRoot)) 'backend' }
Push-Location $AppDir
Write-Host '1/5 Sending pending changes...'; & $Php artisan sync:run
Write-Host '2/5 Backup...'; & $Php artisan sync:backup
if ($LASTEXITCODE -ne 0) { throw 'backup failed' }
Write-Host '3/5 Stopping tasks...'
foreach ($t in 'Scheduler', 'Server') { Disable-ScheduledTask -TaskName "$TaskPrefix-$t" | Out-Null; Stop-ScheduledTask -TaskName "$TaskPrefix-$t" }
# টাস্ক থামালে শুধু wscript যায়; পুরনো cmd আর php আলাদা করে বন্ধ করতে হয়
& (Join-Path $PSScriptRoot 'stop-server.ps1') -AppDir $AppDir
Pop-Location
$tmp = Join-Path $env:TEMP ('shop-update-' + (Get-Date -Format 'yyyyMMddHHmm'))
New-Item -ItemType Directory -Force $tmp | Out-Null
& "$env:SystemRoot\System32\tar.exe" -x -f $Zip -C $tmp
if ($LASTEXITCODE -ne 0) { throw 'unzip failed' }
Write-Host '4/5 Copying new code (keeps .env and storage)...'
robocopy (Join-Path $tmp 'backend') $AppDir /E /NFL /NDL /NJH /NJS /NP /XD storage /XF .env | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# এই ফোল্ডারের স্ক্রিপ্টগুলোও নতুন হয় (সার্ভার এখন বন্ধ, তাই start-server.bat বদলানো নিরাপদ)
$new = Join-Path $tmp 'deploy\branch-pc'
if (Test-Path $new) { Copy-Item (Join-Path $new '*') $PSScriptRoot -Force }
Remove-Item -Recurse -Force $tmp
Push-Location $AppDir
Write-Host '5/5 Migrating...'
& $Php artisan migrate --force
if ($LASTEXITCODE -ne 0) { throw 'migrate failed - restore the backup from storage\app\private\local-backups' }
& $Php artisan optimize:clear | Out-Null; & $Php artisan optimize | Out-Null; & $Php artisan filament:optimize | Out-Null
foreach ($t in 'Server', 'Scheduler') { Enable-ScheduledTask -TaskName "$TaskPrefix-$t" | Out-Null; Start-ScheduledTask -TaskName "$TaskPrefix-$t" }
& $Php artisan sync:run
Pop-Location
Write-Host 'Updated.' -ForegroundColor Green
