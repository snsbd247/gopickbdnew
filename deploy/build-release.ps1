# NokshiRong — cPanel-এ আপলোডের জন্য release zip বানায় (লোকাল Windows মেশিনে চালাতে হবে)
#   powershell -ExecutionPolicy Bypass -File deploy\build-release.ps1
# আউটপুট: deploy\release\nokshirong-YYYYMMDD-HHmm.zip
# zip-এ .env, node_modules, tests, লগ বা ব্যাকআপ থাকে না।

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$stage = Join-Path $env:TEMP "nokshirong-release-$stamp"
$outDir = Join-Path $PSScriptRoot 'release'
$zip = Join-Path $outDir "nokshirong-$stamp.zip"

Write-Host '1/4 Building storefront (React)...'
Push-Location (Join-Path $root 'frontend')
npm ci
if ($LASTEXITCODE -ne 0) { throw 'npm ci failed' }
npm run build
if ($LASTEXITCODE -ne 0) { throw 'npm run build failed' }
Pop-Location

Write-Host '2/4 Copying backend...'
New-Item -ItemType Directory -Force $stage | Out-Null
robocopy (Join-Path $root 'backend') (Join-Path $stage 'backend') /E /NFL /NDL /NJH /NJS /NP `
    /XD (Join-Path $root 'backend\vendor') node_modules (Join-Path $root 'backend\tests') .phpunit.cache `
        (Join-Path $root 'backend\storage\logs') `
        (Join-Path $root 'backend\storage\app\backups') `
        (Join-Path $root 'backend\storage\app\private') `
        (Join-Path $root 'backend\storage\app\public') `
        (Join-Path $root 'backend\storage\framework\cache\data') `
        (Join-Path $root 'backend\storage\framework\sessions') `
        (Join-Path $root 'backend\storage\framework\views') `
        (Join-Path $root 'backend\public\storage') `
    /XF .env .env.backup .env.production .phpunit.result.cache *.log | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# খালি ফোল্ডারগুলো Laravel-এর লাগে
foreach ($d in 'storage\logs', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\app\public') {
    New-Item -ItemType Directory -Force (Join-Path $stage "backend\$d") | Out-Null
}

# শাখার কম্পিউটারের ইনস্টলার + বাংলা গাইড (অফলাইন সিংক)
New-Item -ItemType Directory -Force (Join-Path $stage 'deploy') | Out-Null
Copy-Item -Recurse (Join-Path $PSScriptRoot 'branch-pc') (Join-Path $stage 'deploy\branch-pc')

Write-Host '3/4 Installing PHP packages (no dev)...'
Push-Location (Join-Path $stage 'backend')
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
if ($LASTEXITCODE -ne 0) { throw 'composer install failed' }
Pop-Location

Write-Host '4/4 Zipping...'
New-Item -ItemType Directory -Force $outDir | Out-Null
if (Test-Path $zip) { Remove-Item $zip }
# Windows-এর tar (bsdtar) zip বানাতে পারে এবং লম্বা পাথ/লুকানো ফাইল ঠিকমতো রাখে
& "$env:SystemRoot\System32\tar.exe" -a -c -f $zip -C $stage backend deploy
if ($LASTEXITCODE -ne 0) { throw 'zip failed' }
Remove-Item -Recurse -Force $stage

Write-Host "Done: $zip"
