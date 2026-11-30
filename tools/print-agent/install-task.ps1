# מתקין את הסוכן כך שיופעל לבד בכל כניסה של המשתמש הנוכחי ל-Windows, ויופעל מחדש אם נפל.
# מריצים פעם אחת: לחיצה ימנית על הקובץ ← Run with PowerShell.
$agent = Join-Path $PSScriptRoot 'alma-print-agent.ps1'
$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$agent`"" -WorkingDirectory $PSScriptRoot
$trigger = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
$settings = New-ScheduledTaskSettingsSet -RestartCount 99 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::Zero) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
Register-ScheduledTask -TaskName 'Alma Print Agent' -Action $action -Trigger $trigger -Settings $settings -Description 'סוכן ההדפסה של עלמא' -Force | Out-Null
Start-ScheduledTask -TaskName 'Alma Print Agent'
Write-Host 'הסוכן הותקן והופעל. הוא יתחיל לבד בכל כניסה למחשב.'
