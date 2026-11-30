@echo off
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0alma-print-agent.ps1"
echo.
echo The agent stopped. Read the message above.
pause
