# סוכן ההדפסה של עלמא (Windows). רץ ברקע במחשב בבית הספר:
# בודק כל כמה שניות אם יש במערכת עבודות הדפסה חדשות, מושך את ה-PDF ומדפיס אותו במדפסת באמצעות SumatraPDF.
# הסוכן רק פונה אל המערכת (HTTPS יוצא). אין צורך לפתוח שום דבר ברשת בית הספר.
param([string]$Config = (Join-Path $PSScriptRoot 'config.json'))
$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

if (-not (Test-Path $Config)) { Write-Host "לא נמצא קובץ הגדרות: $Config"; exit 1 }
$cfg = Get-Content -Raw -Encoding UTF8 $Config | ConvertFrom-Json
$url = [string]$cfg.url; $key = [string]$cfg.key; $printer = [string]$cfg.printer; $sumatra = [string]$cfg.sumatra
$poll = [int]$cfg.pollSeconds; if ($poll -lt 3) { $poll = 5 }
if (-not $key -or $key -notmatch '^[0-9a-f]{20,}$') {   # אין מפתח תקין בקובץ: מבקשים אותו עכשיו ושומרים
  $key = (Read-Host 'הדביקי כאן את המפתח מהאתר (הדפסות ← מדפסת, מכסות ויומן ← יצירת מפתח חדש) ולחצי Enter').Trim()
  if ($key -notmatch '^[0-9a-f]{20,}$') { Write-Host 'המפתח לא נראה תקין. נסי שוב.'; exit 1 }
  $cfg.key = $key; ($cfg | ConvertTo-Json) | Set-Content -Encoding UTF8 $Config
}
if (-not $url) { Write-Host 'חסר url בקובץ ההגדרות.'; exit 1 }
if (-not (Test-Path $sumatra)) { Write-Host "SumatraPDF לא נמצא בנתיב: $sumatra"; exit 1 }

$tmp = Join-Path $env:TEMP 'alma-print'
New-Item -ItemType Directory -Force $tmp | Out-Null
$log = Join-Path $PSScriptRoot 'agent.log'
$headers = @{ Authorization = "Bearer $key" }

function Log([string]$m) {
  $l = '{0} {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $m
  Write-Host $l
  try {
    if ((Test-Path $log) -and ((Get-Item $log).Length -gt 1MB)) { Move-Item -Force $log "$log.old" }
    Add-Content -Path $log -Value $l -Encoding UTF8
  } catch { }
}
function Api([string]$action, $body) {
  Invoke-RestMethod -Method Post -Uri "${url}?a=$action" -Headers $headers -Body $body -TimeoutSec 60
}
function Report([int]$id, [bool]$ok, [string]$msg) {
  try { Api 'done' @{ id = $id; ok = $(if ($ok) { '1' } else { '0' }); msg = $msg } | Out-Null }
  catch { Log "שגיאה בדיווח על עבודה $id : $($_.Exception.Message)" }
}

# רשימת המדפסות המותקנות במחשב: נשלחת למערכת, והמנהלת בוחרת שם באיזו מהן להדפיס
function Get-PrinterNames { try { @(Get-CimInstance Win32_Printer | ForEach-Object { $_.Name }) } catch { @() } }
$lastPrinters = ''; $tick = 0
Log "הסוכן התחיל. מדפסת: $(if ($printer) { $printer } else { '(ברירת מחדל)' })"
while ($true) {
  $job = $null
  try {
    $body = @{}
    $tick++
    $names = Get-PrinterNames; $pj = ConvertTo-Json -Compress -InputObject @($names)
    if ($pj -ne $lastPrinters -or ($tick % 60) -eq 0) { $body.printers = $pj }
    $r = Api 'next' $body
    if ($body.ContainsKey('printers')) { $lastPrinters = $pj }
    $job = $r.job
    $serverPrinter = [string]$r.printer
  } catch {
    Log "אין חיבור למערכת: $($_.Exception.Message)"
    Start-Sleep -Seconds 30
    continue
  }
  if (-not $job) { Start-Sleep -Seconds $poll; continue }

  $id = [int]$job.id
  $path = Join-Path $tmp "job-$id.pdf"
  try {
    Log "עבודה $id : $($job.copies) עותקים, $(if ($job.duplex) { 'דו־צדדי' } else { 'חד־צדדי' }), $($job.paper)"
    Invoke-WebRequest -Method Post -Uri "${url}?a=file" -Headers $headers -Body @{ id = $id } -OutFile $path -TimeoutSec 120 | Out-Null
    if (-not (Test-Path $path) -or (Get-Item $path).Length -lt 100) { throw 'הקובץ שהתקבל ריק' }
    $settings = '{0}x,{1},paper={2}' -f [int]$job.copies, $(if ($job.duplex) { 'duplex' } else { 'simplex' }), [string]$job.paper
    $use = if ($serverPrinter) { $serverPrinter } else { $printer }
    $target = if ($use) { "-print-to `"$use`"" } else { '-print-to-default' }
    $argStr = "$target -print-settings `"$settings`" -silent `"$path`""
    $p = Start-Process -FilePath $sumatra -ArgumentList $argStr -PassThru -WindowStyle Hidden
    if (-not $p.WaitForExit(120000)) { try { $p.Kill() } catch { }; throw "SumatraPDF לא סיים תוך 2 דקות. בדקי שהמדפסת '$use' מותקנת, דולקת ומחוברת, ושהיא נבחרה נכון באתר." }
    if ($p.ExitCode -ne 0) { throw "SumatraPDF החזיר קוד $($p.ExitCode)" }
    Report $id $true ''
    Log "עבודה $id נשלחה למדפסת."
  } catch {
    Log "עבודה $id נכשלה: $($_.Exception.Message)"
    Report $id $false $_.Exception.Message
  } finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $path
  }
}
