<?php
// החלפת סריקת זהות בגרסה שתאריך ההנפקה בה טושטש (בדפדפן). הקובץ המקורי נמחק לצמיתות מהשרת.
require __DIR__ . '/../../private/lib/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
function fr_out(bool $ok, string $msg, int $code = 200): never { http_response_code($code); echo json_encode(['ok' => $ok, 'msg' => $msg], JSON_UNESCAPED_UNICODE); exit; }
$u = require_login();
if (!can_edit() || !can_see_ids()) fr_out(false, 'אין הרשאה.', 403);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fr_out(false, 'POST בלבד.', 405);
csrf_check();
if (!sf_has_red()) fr_out(false, 'צריך להריץ "עדכון מסד נתונים".', 503);
$id = (int)($_POST['id'] ?? 0);
if (!bulk_lock('redact' . $id)) fr_out(false, 'הקובץ בטיפול. נסו שוב.', 409);
$q = db()->prepare('SELECT * FROM student_files WHERE id = ?'); $q->execute([$id]); $r = $q->fetch();
if (!$r || !in_array($r['kind'], ID_KINDS, true)) fr_out(false, 'הקובץ לא נמצא.', 404);
$f = $_FILES['f'] ?? null;
if (!$f || ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) fr_out(false, 'לא התקבל קובץ.', 400);
$size = (int)filesize($f['tmp_name']); if ($size <= 0 || $size > FILE_MAX) fr_out(false, 'גודל הקובץ לא תקין (עד 10MB).', 400);
$plain = (string)file_get_contents($f['tmp_name']);
$mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($plain);
if (!in_array($mime, ['image/jpeg', 'application/pdf'], true)) fr_out(false, 'סוג קובץ לא נתמך.', 400);
if (!file_marked($plain)) fr_out(false, 'הקובץ לא עבר טשטוש.', 400);
$new = bin2hex(random_bytes(16)); $path = PRIV . '/storage/' . $new . '.bin';
if (file_put_contents($path, enc_bytes($plain, 'file:' . $new), LOCK_EX) === false) fr_out(false, 'שמירת הקובץ נכשלה.', 500);
@chmod($path, 0600);
$base = preg_replace('/\.[^.]*$/', '', (string)$r['orig_name']) ?: 'scan';
$up = db()->prepare('UPDATE student_files SET stored = ?, mime = ?, size = ?, orig_name = ?, redacted = 1 WHERE id = ? AND stored = ?');
$up->execute([$new, $mime, $size, clean_name($base . ($mime === 'application/pdf' ? '.pdf' : '.jpg')), $id, $r['stored']]);
if ($up->rowCount() < 1) { @unlink($path); fr_out(false, 'הקובץ הוחלף בינתיים על ידי מישהי אחרת.', 409); }
remove_stored_file((string)$r['stored']);   // המקור נמחק לצמיתות
audit('file_redact', 'student', (string)$r['student_id'], FILE_KINDS[$r['kind']] . ': ' . clean_name((string)$r['orig_name']));
fr_out(true, 'הקובץ הוחלף בגרסה מטושטשת.');
