# מתקין את הסוכן כך שיופעל לבד בכל כניסה של המשתמש הנוכחי ל-Windows, ויופעל מחדש אם נפל.
# מריצים פעם אחת: לחיצה ימנית על הקובץ ← Run with PowerShell.
$cfgPath = Join-Path $PSScriptRoot 'config.json'
$k = ''; try { $k = [string](Get-Content -Raw -Encoding UTF8 $cfgPath | ConvertFrom-Json).key } catch { }
if ($k -notmatch '^[0-9a-f]{20,}$') { Write-Host 'עדיין לא הוזן מפתח. קודם מריצים את start-agent.bat, מדביקים את המפתח, ורק אז את ההתקנה הזו.'; exit 1 }
Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Where-Object { $_.CommandLine -like '*alma-print-agent.ps1*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
$agent = Join-Path $PSScriptRoot 'alma-print-agent.ps1'
$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$agent`"" -WorkingDirectory $PSScriptRoot
$trigger = @((New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME), (New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 5) -RepetitionDuration (New-TimeSpan -Days 3650)))
$settings = New-ScheduledTaskSettingsSet -RestartCount 99 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::Zero) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew
Register-ScheduledTask -TaskName 'Alma Print Agent' -Action $action -Trigger $trigger -Settings $settings -Description 'סוכן ההדפסה של עלמא' -Force | Out-Null
Start-ScheduledTask -TaskName 'Alma Print Agent'
Write-Host 'הסוכן הותקן והופעל. הוא יתחיל לבד בכל כניסה למחשב.'
