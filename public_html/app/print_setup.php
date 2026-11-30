<?php
// מתקין סוכן ההדפסה: ?f=setup מחזיר סקריפט התקנה, ?f=agent מחזיר את סקריפט הסוכן. אין בהם שום סוד (המפתח נמצא רק בקובץ ההתקנה שהמנהלת מורידה).
require __DIR__ . '/../../private/lib/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
$f = (string)($_GET['f'] ?? '');
if ($f === 'agent') { echo preg_replace('/^\xEF\xBB\xBF/', '', (string)file_get_contents(PRIV . '/lib/agent/alma-print-agent.ps1')); exit; }
if ($f !== 'setup') { http_response_code(404); exit; }
echo <<<'PS'
$ErrorActionPreference = 'Stop'
try {
  $dir = 'C:\AlmaPrint'; New-Item -ItemType Directory -Force $dir | Out-Null
  [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
  $utf = New-Object Text.UTF8Encoding($true)
  Write-Host '1/4 מעדכן את הסוכן...'
  Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Where-Object { $_.CommandLine -like '*alma-print-agent.ps1*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
  $wc = New-Object Net.WebClient; $wc.Encoding = [Text.Encoding]::UTF8
  $agentText = $wc.DownloadString($setup + '?f=agent')
  [IO.File]::WriteAllText("$dir\alma-print-agent.ps1", $agentText, $utf)
  Write-Host '2/4 מכין תוכנת הדפסה (SumatraPDF)...'
  $exe = "$dir\SumatraPDF.exe"
  if (-not (Test-Path $exe)) {
    $arch = if ($env:PROCESSOR_ARCHITECTURE -eq 'ARM64') { 'arm64' } else { '64' }
    $done = $false
    foreach ($v in '3.6.1', '3.5.2') {
      try {
        $zip = Join-Path $env:TEMP "sumatra-$v.zip"; $ex = Join-Path $env:TEMP "sumatra-$v"
        Invoke-WebRequest -UseBasicParsing -Uri "https://www.sumatrapdfreader.org/dl/rel/$v/SumatraPDF-$v-$arch.zip" -OutFile $zip
        if (Test-Path $ex) { Remove-Item -Recurse -Force $ex }
        Expand-Archive -Force $zip $ex
        $found = Get-ChildItem $ex -Filter '*.exe' -Recurse | Select-Object -First 1
        Copy-Item $found.FullName $exe -Force; $done = $true; break
      } catch { }
    }
    if (-not $done) { throw 'לא הצלחתי להוריד את SumatraPDF. הורידי את גרסת ה-64 ביט (Portable) מ-sumatrapdfreader.org ושמרי את SumatraPDF.exe בתיקייה C:\AlmaPrint, ואז הריצי את קובץ ההתקנה שוב.' }
  }
  Write-Host '3/4 שומר הגדרות...'
  $cfg = [ordered]@{ url = $base; key = $key; printer = ''; sumatra = $exe; pollSeconds = 5 }
  [IO.File]::WriteAllText("$dir\config.json", ($cfg | ConvertTo-Json), $utf)
  Write-Host '4/4 מגדיר הפעלה אוטומטית ברקע...'
  $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$dir\alma-print-agent.ps1`"" -WorkingDirectory $dir
  $trigger = @((New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME), (New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 5) -RepetitionDuration (New-TimeSpan -Days 3650)))
  $settings = New-ScheduledTaskSettingsSet -RestartCount 99 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::Zero) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew
  Register-ScheduledTask -TaskName 'Alma Print Agent' -Action $action -Trigger $trigger -Settings $settings -Description 'Alma print agent' -Force | Out-Null
  Start-ScheduledTask -TaskName 'Alma Print Agent'
  Write-Host ''
  Write-Host 'ההתקנה הסתיימה. הסוכן רץ ברקע ויעלה לבד בכל כניסה למחשב.'
  Write-Host 'עכשיו באתר: הדפסות ← מדפסת, מכסות ויומן ← בחירת המדפסת (תופיע תוך כמה שניות).'
} catch {
  Write-Host ''; Write-Host ('שגיאה: ' + $_.Exception.Message) -ForegroundColor Red
}
PS;
