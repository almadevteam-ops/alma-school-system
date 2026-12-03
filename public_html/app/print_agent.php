<?php
// ממשק לסוכן ההדפסה שבבית הספר (שרת-לשרת, בלי התחברות רגילה). האימות: מפתח סוכן בכותרת Authorization: Bearer ...
// הסוכן רק פונה אלינו (אין צורך לפתוח שום דבר ברשת בית הספר): next = משיכת עבודה, file = הקובץ, done = דיווח.
require __DIR__ . '/../../private/lib/bootstrap.php';
function pa_out(int $code, array $j): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($j, JSON_UNESCAPED_UNICODE); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') pa_out(405, ['ok' => false, 'msg' => 'POST only']);
if (!print_ready()) pa_out(503, ['ok' => false, 'msg' => 'not ready']);
$h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? $_SERVER['HTTP_X_PRINT_KEY'] ?? '');
$key = trim(preg_replace('/^Bearer\s+/i', '', $h) ?? '');
$st = null;
if ($key !== '' && preg_match('/^[0-9a-f]{20,64}$/', $key)) { $qs = db()->prepare('SELECT * FROM print_stations WHERE key_hash = ? LIMIT 1'); $qs->execute([hash('sha256', $key)]); $st = $qs->fetch() ?: null; }
if (!$st) { usleep(800000); pa_out(401, ['ok' => false, 'msg' => 'unauthorized']); }
$sid = (int)$st['id'];
db()->prepare('UPDATE print_stations SET seen_at = ? WHERE id = ?')->execute([time(), $sid]);
$a = (string)($_GET['a'] ?? '');
if ($a === 'next') {
  if (isset($_POST['printers'])) {   // הסוכן מדווח אילו מדפסות מותקנות אצלו, והמנהלת בוחרת מביניהן
    $pl = json_decode((string)$_POST['printers'], true);
    if (is_array($pl)) { $pl = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => is_string($x) ? mb_substr(trim($x), 0, 120) : '', $pl)))), 0, 40); $pj = json_encode($pl, JSON_UNESCAPED_UNICODE); if ($pj !== (string)$st['printers']) { db()->prepare('UPDATE print_stations SET printers = ? WHERE id = ?')->execute([$pj, $sid]); } }
  }
  print_housekeeping();
  if (!bulk_lock('print_claim')) pa_out(200, ['ok' => true, 'job' => null, 'printer' => (string)$st['printer']]);
  $pdo = db(); $pdo->beginTransaction();
  $j = $pdo->query("SELECT id, copies, duplex, paper, orig_name FROM print_jobs WHERE status = 'queued' AND (station_id = " . $sid . " OR station_id IS NULL) ORDER BY id LIMIT 1 FOR UPDATE")->fetch();
  if (!$j) { $pdo->commit(); pa_out(200, ['ok' => true, 'job' => null, 'printer' => (string)$st['printer']]); }
  $pdo->prepare("UPDATE print_jobs SET status = 'printing', claimed_at = ? WHERE id = ?")->execute([now(), (int)$j['id']]); $pdo->commit();
  pa_out(200, ['ok' => true, 'job' => ['id' => (int)$j['id'], 'copies' => (int)$j['copies'], 'duplex' => (bool)$j['duplex'], 'paper' => (string)$j['paper']], 'printer' => (string)$st['printer']]);
}
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$q = db()->prepare("SELECT * FROM print_jobs WHERE id = ? AND status = 'printing' AND (station_id = ? OR station_id IS NULL)"); $q->execute([$id, $sid]); $j = $q->fetch();
if (!$j) pa_out(404, ['ok' => false, 'msg' => 'job not found or not in printing state']);
if ($a === 'file') {
  $pdf = print_read_file((string)$j['stored']);
  if ($pdf === null) { db()->prepare("UPDATE print_jobs SET status = 'failed', error = ?, finished_at = ? WHERE id = ?")->execute(['הקובץ לא נמצא בשרת.', now(), $id]); pa_out(410, ['ok' => false, 'msg' => 'file missing']); }
  header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf)); header('Cache-Control: no-store'); echo $pdf; exit;
}
if ($a === 'done') {
  $ok = (string)($_POST['ok'] ?? '') === '1'; $msg = mb_substr(trim((string)($_POST['msg'] ?? '')), 0, 240);
  db()->prepare('UPDATE print_jobs SET status = ?, error = ?, finished_at = ? WHERE id = ?')->execute([$ok ? 'done' : 'failed', $ok ? '' : ($msg !== '' ? $msg : 'ההדפסה נכשלה בתחנת ההדפסה.'), now(), $id]);
  if (print_keep_days() === 0) { print_drop_file((string)$j['stored']); db()->prepare("UPDATE print_jobs SET stored = '' WHERE id = ?")->execute([$id]); }   // אחרת נשמר להדפסה חוזרת עד פקיעת תקופת השמירה
  pa_out(200, ['ok' => true]);
}
pa_out(400, ['ok' => false, 'msg' => 'bad action']);
