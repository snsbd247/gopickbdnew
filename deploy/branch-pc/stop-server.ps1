# এই দোকানের চলতে থাকা সার্ভার বন্ধ করে (update.ps1 আর start-server.bat চালায়)।
#   powershell -ExecutionPolicy Bypass -File stop-server.ps1 -AppDir D:\shop\backend -Port 8080
# কেন: Stop-ScheduledTask শুধু wscript বন্ধ করে, তার cmd আর php চলতেই থাকে। Windows-এ একই পোর্টে অনেকগুলো php শুনতে পারে,
# তাই প্রতিটা আপডেটে একটা করে পুরনো সার্ভার জমছিল (২০২৬-১২-২৭-এ এক PC-তে ২২টা)।
# শুধু এই ফোল্ডারের start-server.bat আর তার php; অন্য কোনো php বা cmd ধরে না।
param(
    [Parameter(Mandatory = $true)][string]$AppDir,
    [int]$Port = 0,
    [switch]$List
)
$ErrorActionPreference = 'Stop'
$AppDir = $AppDir.TrimEnd('\')
$all = @(Get-CimInstance Win32_Process)
$byId = @{}; foreach ($p in $all) { $byId[[int]$p.ProcessId] = $p }

# যে start-server.bat এখন এই স্ক্রিপ্ট ডেকেছে, তাকে (আর তার উপরের গুলোকে) ছোঁয়া হয় না
$mine = @{}; $id = $PID
while ($id -and $byId.ContainsKey($id) -and -not $mine.ContainsKey($id)) { $mine[$id] = $true; $id = [int]$byId[$id].ParentProcessId }

$cmds = @($all | Where-Object {
    $_.Name -eq 'cmd.exe' -and $_.CommandLine -and -not $mine.ContainsKey([int]$_.ProcessId) -and
    $_.CommandLine.IndexOf('start-server.bat', [StringComparison]::OrdinalIgnoreCase) -ge 0 -and
    $_.CommandLine.IndexOf("`"$AppDir`"", [StringComparison]::OrdinalIgnoreCase) -ge 0
})
$cmdIds = @($cmds | ForEach-Object { [int]$_.ProcessId })
$phps = @($all | Where-Object {
    if ($_.Name -ne 'php.exe' -or -not $_.CommandLine -or $_.CommandLine -notmatch 'resources\\server\.php') { return $false }
    if ($cmdIds -contains [int]$_.ParentProcessId) { return $true }
    # অভিভাবক cmd আর নেই, কিন্তু php রয়ে গেছে
    $Port -gt 0 -and -not $byId.ContainsKey([int]$_.ParentProcessId) -and $_.CommandLine -match "-S 0\.0\.0\.0:$Port\s"
})
# আগে cmd: নইলে সে ৫ সেকেন্ড পরে php আবার চালু করত
foreach ($p in @($cmds) + @($phps)) {
    if ($List) { Write-Host "$($p.ProcessId) $($p.Name)"; continue }
    Stop-Process -Id $p.ProcessId -Force -ErrorAction SilentlyContinue
}
Write-Host "$(if ($List) { 'Found' } else { 'Stopped' }) $($cmds.Count) start-server and $($phps.Count) php."

