<?php
// הורדת קובץ התקנה לסוכן ההדפסה, עם המפתח שנוצר זה עתה. נגיש למנהלת בלבד, והמפתח חייב להתאים למפתח הפעיל.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_can_manage($u)) redirect('print.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('print_admin.php');
csrf_check();
$key = (string)($_POST['key'] ?? '');
$qs = db()->prepare('SELECT id, name FROM print_stations WHERE key_hash = ?'); $qs->execute([hash('sha256', $key)]); $stn = $qs->fetch();
if (!preg_match('/^[0-9a-f]{20,64}$/', $key) || !$stn) fail_page(400, 'המפתח לא תקף. צרי מפתח חדש ונסי שוב.');
$base = 'https://' . preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . '/app/print_setup.php';
$agentUrl = 'https://' . preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . '/app/print_agent.php';
audit('print_installer', 'print', '', 'הורד קובץ התקנה לתחנה: ' . $stn['name']);
$bat = "@echo off\r\nchcp 65001 >nul\r\ntitle Alma print agent setup\r\n"
  . "echo Installing the Alma print agent, please wait...\r\n"
  . "powershell.exe -NoProfile -ExecutionPolicy Bypass -Command \"\$key='$key'; \$setup='$base'; \$base='$agentUrl'; \$wc=New-Object Net.WebClient; \$wc.Encoding=[Text.Encoding]::UTF8; [Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12; Invoke-Expression (\$wc.DownloadString(\$setup+'?f=setup'))\"\r\n"
  . "echo.\r\necho You can close this window and delete this file.\r\npause\r\n";
header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="install-alma-print.bat"'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($bat));
echo $bat;
