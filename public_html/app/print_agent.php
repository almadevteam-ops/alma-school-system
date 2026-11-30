<?php
// ממשק לסוכן ההדפסה שבבית הספר (שרת-לשרת, בלי התחברות רגילה). האימות: מפתח סוכן בכותרת Authorization: Bearer ...
// הסוכן רק פונה אלינו (אין צורך לפתוח שום דבר ברשת בית הספר): next = משיכת עבודה, file = הקובץ, done = דיווח.
require __DIR__ . '/../../private/lib/bootstrap.php';
function pa_out(int $code, array $j): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($j, JSON_UNESCAPED_UNICODE); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') pa_out(405, ['ok' => false, 'msg' => 'POST only']);
if (!print_ready()) pa_out(503, ['ok' => false, 'msg' => 'not ready']);
$h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? $_SERVER['HTTP_X_PRINT_KEY'] ?? '');
$key = trim(preg_replace('/^Bearer\s+/i', '', $h) ?? '');
$hash = setting_get('print_agent_hash', '');
if ($hash === '' || $key === '' || !hash_equals($hash, hash('sha256', $key))) { usleep(800000); pa_out(401, ['ok' => false, 'msg' => 'unauthorized']); }
setting_set('print_agent_seen', (string)time(), 'agent');
$a = (string)($_GET['a'] ?? '');
if ($a === 'next') {
  if (isset($_POST['printers'])) {   // הסוכן מדווח אילו מדפסות מותקנות אצלו, והמנהלת בוחרת מביניהן
    $pl = json_decode((string)$_POST['printers'], true);
    if (is_array($pl)) { $pl = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => is_string($x) ? mb_substr(trim($x), 0, 120) : '', $pl)))), 0, 40); if (json_encode($pl, JSON_UNESCAPED_UNICODE) !== setting_get('print_printers', '')) setting_set('print_printers', json_encode($pl, JSON_UNESCAPED_UNICODE), 'agent'); }
  }
  print_housekeeping();
  if (!bulk_lock('print_claim')) pa_out(200, ['ok' => true, 'job' => null, 'printer' => print_printer_chosen()]);
  $pdo = db(); $pdo->beginTransaction();
  $j = $pdo->query("SELECT id, copies, duplex, paper, orig_name FROM print_jobs WHERE status = 'queued' ORDER BY id LIMIT 1 FOR UPDATE")->fetch();
  if (!$j) { $pdo->commit(); pa_out(200, ['ok' => true, 'job' => null, 'printer' => print_printer_chosen()]); }
  $pdo->prepare("UPDATE print_jobs SET status = 'printing', claimed_at = ? WHERE id = ?")->execute([now(), (int)$j['id']]); $pdo->commit();
  pa_out(200, ['ok' => true, 'job' => ['id' => (int)$j['id'], 'copies' => (int)$j['copies'], 'duplex' => (bool)$j['duplex'], 'paper' => (string)$j['paper']], 'printer' => print_printer_chosen()]);
}
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$q = db()->prepare("SELECT * FROM print_jobs WHERE id = ? AND status = 'printing'"); $q->execute([$id]); $j = $q->fetch();
if (!$j) pa_out(404, ['ok' => false, 'msg' => 'job not found or not in printing state']);
if ($a === 'file') {
  $pdf = print_read_file((string)$j['stored']);
  if ($pdf === null) { db()->prepare("UPDATE print_jobs SET status = 'failed', error = ?, finished_at = ? WHERE id = ?")->execute(['הקובץ לא נמצא בשרת.', now(), $id]); pa_out(410, ['ok' => false, 'msg' => 'file missing']); }
  header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf)); header('Cache-Control: no-store'); echo $pdf; exit;
}
if ($a === 'done') {
  $ok = (string)($_POST['ok'] ?? '') === '1'; $msg = mb_substr(trim((string)($_POST['msg'] ?? '')), 0, 240);
  db()->prepare('UPDATE print_jobs SET status = ?, error = ?, finished_at = ? WHERE id = ?')->execute([$ok ? 'done' : 'failed', $ok ? '' : ($msg !== '' ? $msg : 'ההדפסה נכשלה בתחנת ההדפסה.'), now(), $id]);
  print_drop_file((string)$j['stored']);
  pa_out(200, ['ok' => true]);
}
pa_out(400, ['ok' => false, 'msg' => 'bad action']);
