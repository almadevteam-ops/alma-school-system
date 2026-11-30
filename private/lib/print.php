<?php
declare(strict_types=1);
// הדפסה מרחוק: מורות מעלות PDF, והסוכן שבבית הספר מושך את העבודות ומדפיס במדפסת הרשת.
// הקבצים נשמרים מוצפנים (כמו מסמכי תלמידות) ונמחקים מיד אחרי ההדפסה.
const PRINT_MAX_BYTES = 20 * 1024 * 1024;
const PRINT_MAX_PAGES = 200;
const PRINT_MAX_COPIES = 50;
const PRINT_MAX_QUEUED = 10;
const PRINT_ROLES = ['admin', 'secretary', 'teacher'];
const PRINT_STATUS = ['queued' => 'ממתינה', 'printing' => 'מודפסת עכשיו', 'done' => 'הודפסה', 'failed' => 'נכשלה', 'cancelled' => 'בוטלה'];
const PRINT_STUCK_MIN = 15;

function print_ready(): bool {
  try { return (bool)db()->query("SHOW TABLES LIKE 'print_jobs'")->fetchColumn(); } catch (Throwable $t) { return false; }
}
function print_default_quota(): int { return max(0, (int)setting_get('print_quota_default', '300')); }
/** מכסה חודשית של משתמשת: ערך אישי, ואם אין אז ברירת המחדל. */
function print_quota_of(int $uid): int {
  $q = db()->prepare('SELECT print_quota FROM users WHERE id = ?'); $q->execute([$uid]); $v = $q->fetchColumn();
  return ($v === false || $v === null) ? print_default_quota() : (int)$v;
}
/** עמודים (כולל עותקים) שנוצלו החודש, בלי עבודות שנכשלו או בוטלו. */
function print_used(int $uid): int {
  $q = db()->prepare("SELECT COALESCE(SUM(pages * copies), 0) FROM print_jobs WHERE user_id = ? AND created_at >= ? AND status IN ('queued','printing','done')");
  $q->execute([$uid, date('Y-m-01 00:00:00')]); return (int)$q->fetchColumn();
}
/** כמה זמן עבר מאז שהסוכן פנה למערכת לאחרונה (בשניות), או null אם מעולם לא. */
function print_agent_age(): ?int { $t = (int)setting_get('print_agent_seen', '0'); return $t > 0 ? time() - $t : null; }

/**
 * מספר העמודים ב-PDF. מחזיר null אם לא הצלחנו לקרוא.
 * סופר אובייקטי /Type /Page, גם אלה שבתוך זרמי אובייקטים דחוסים (ObjStm).
 */
function pdf_pages(string $b): ?int {
  if (!str_starts_with(ltrim(substr($b, 0, 1024)), '%PDF-')) return null;
  $corpus = $b;
  if (preg_match_all('/(<<(?:(?!>>\s*stream).){0,400}?\/Type\s*\/ObjStm.{0,400}?>>)\s*stream\r?\n/s', $b, $mm, PREG_OFFSET_CAPTURE)) {
    foreach ($mm[0] as [$hdr, $off]) {
      $start = $off + strlen($hdr); $end = strpos($b, 'endstream', $start); if ($end === false) continue;
      $raw = substr($b, $start, $end - $start);
      $dec = @gzuncompress($raw); if ($dec === false) $dec = @gzinflate(substr($raw, 2)); if ($dec === false) $dec = @gzinflate(rtrim($raw, "\r\n"));
      if (is_string($dec)) $corpus .= "\n" . $dec;
      if (strlen($corpus) > 80 * 1024 * 1024) return null;
    }
  }
  $n = preg_match_all('/\/Type\s*\/Page(?![A-Za-z])/', $corpus);
  return $n >= 1 ? $n : null;
}
function pdf_encrypted(string $b): bool { return (bool)preg_match('/\/Encrypt\s+\d+\s+\d+\s+R|\/Encrypt\s*<</', $b); }

/** שומרת עבודת הדפסה. מחזירה [id, '']  או [0, 'הודעת שגיאה']. */
function print_submit(array $f, int $uid, int $copies, bool $duplex, string $paper): array {
  if (!print_ready()) return [0, 'צריך להריץ "עדכון מסד נתונים".'];
  if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return [0, upload_error_text((int)($f['error'] ?? UPLOAD_ERR_NO_FILE))];
  if (!is_uploaded_file($f['tmp_name']) && !(defined('TESTING_UPLOADS') && TESTING_UPLOADS)) return [0, 'קובץ לא תקין.'];
  $size = (int)filesize($f['tmp_name']);
  if ($size <= 0) return [0, 'הקובץ ריק.'];
  if ($size > PRINT_MAX_BYTES) return [0, 'הקובץ גדול מדי (עד 20MB).'];
  $plain = (string)file_get_contents($f['tmp_name']);
  if ((string)(new finfo(FILEINFO_MIME_TYPE))->buffer($plain) !== 'application/pdf') return [0, 'אפשר להעלות רק קובץ PDF. ב-Word בוחרים "שמירה בשם" ← PDF.'];
  if (pdf_encrypted($plain)) return [0, 'הקובץ מוגן בסיסמה, ולכן אי אפשר להדפיס אותו. שמרו עותק בלי הגנה.'];
  $pages = pdf_pages($plain);
  if ($pages === null) return [0, 'לא הצלחתי לקרוא את מספר העמודים בקובץ. נסו לשמור אותו מחדש כ-PDF.'];
  if ($pages > PRINT_MAX_PAGES) return [0, 'הקובץ ארוך מדי (עד ' . PRINT_MAX_PAGES . ' עמודים).'];
  $copies = max(1, min(PRINT_MAX_COPIES, $copies)); $paper = in_array($paper, ['A4', 'A3'], true) ? $paper : 'A4';
  if (!bulk_lock('print_u' . $uid)) return [0, 'ההדפסה הקודמת עדיין נשמרת. נסו שוב בעוד רגע.'];
  $q = db()->prepare("SELECT COUNT(*) FROM print_jobs WHERE user_id = ? AND status IN ('queued','printing')"); $q->execute([$uid]);
  if ((int)$q->fetchColumn() >= PRINT_MAX_QUEUED) return [0, 'יש כבר ' . PRINT_MAX_QUEUED . ' הדפסות שממתינות. נא להמתין שיודפסו.'];
  $need = $pages * $copies; $quota = print_quota_of($uid); $used = print_used($uid);
  if ($used + $need > $quota) return [0, 'חריגה ממכסת העמודים החודשית: נוצלו ' . $used . ' מתוך ' . $quota . ', וההדפסה הזו דורשת עוד ' . $need . ' (עמודים כפול עותקים). אפשר לבקש מהמנהלת להגדיל את המכסה.'];
  $stored = bin2hex(random_bytes(16)); $path = PRIV . '/storage/' . $stored . '.bin';
  if (file_put_contents($path, enc_bytes($plain, 'print:' . $stored), LOCK_EX) === false) return [0, 'שמירת הקובץ נכשלה.'];
  @chmod($path, 0600);
  try {
    db()->prepare('INSERT INTO print_jobs (user_id, orig_name, stored, size, pages, copies, duplex, paper, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
      ->execute([$uid, clean_name((string)$f['name']), $stored, $size, $pages, $copies, $duplex ? 1 : 0, $paper, 'queued', now()]);
  } catch (Throwable $t) { @unlink($path); throw $t; }
  return [(int)db()->lastInsertId(), ''];
}
function print_drop_file(string $stored): void { if (preg_match('/^[0-9a-f]{32}$/', $stored)) @unlink(PRIV . '/storage/' . $stored . '.bin'); }
function print_read_file(string $stored): ?string {
  if (!preg_match('/^[0-9a-f]{32}$/', $stored)) return null;
  $p = PRIV . '/storage/' . $stored . '.bin'; if (!is_file($p)) return null;
  return dec_bytes((string)file_get_contents($p), 'print:' . $stored);
}
/** ביטול עבודה שממתינה (ע"י מי שיצרה אותה, או מנהלת). */
function print_cancel(int $id, ?int $onlyUid): bool {
  $q = db()->prepare("SELECT * FROM print_jobs WHERE id = ? AND status = 'queued'" . ($onlyUid !== null ? ' AND user_id = ?' : '')); $q->execute($onlyUid !== null ? [$id, $onlyUid] : [$id]); $j = $q->fetch();
  if (!$j) return false;
  $u = db()->prepare("UPDATE print_jobs SET status = 'cancelled', finished_at = ? WHERE id = ? AND status = 'queued'"); $u->execute([now(), $id]);
  if ($u->rowCount() < 1) return false;
  print_drop_file((string)$j['stored']); return true;
}
/** תחזוקה: עבודות שנתקעו בהדפסה, ועבודות ישנות שלא נאספו. */
function print_housekeeping(): void {
  $s = db()->prepare("SELECT id, stored FROM print_jobs WHERE status = 'printing' AND claimed_at < ?"); $s->execute([date('Y-m-d H:i:s', time() - PRINT_STUCK_MIN * 60)]);
  foreach ($s->fetchAll() as $j) {   // לא מחזירים לתור, כדי לא להדפיס פעמיים
    db()->prepare("UPDATE print_jobs SET status = 'failed', error = ?, finished_at = ? WHERE id = ? AND status = 'printing'")->execute(['הסוכן לא דיווח על סיום ההדפסה. בדקו במדפסת לפני שליחה חוזרת.', now(), (int)$j['id']]); print_drop_file((string)$j['stored']);
  }
  $o = db()->prepare("SELECT id, stored FROM print_jobs WHERE status = 'queued' AND created_at < ?"); $o->execute([date('Y-m-d H:i:s', time() - 3 * 86400)]);
  foreach ($o->fetchAll() as $j) {
    db()->prepare("UPDATE print_jobs SET status = 'failed', error = ?, finished_at = ? WHERE id = ? AND status = 'queued'")->execute(['לא נאספה להדפסה תוך 3 ימים (תחנת ההדפסה לא הייתה מחוברת).', now(), (int)$j['id']]); print_drop_file((string)$j['stored']);
  }
}

/** לשוניות אזור "הדפסות": שליחה להדפסה, ולמנהלת גם ניהול (מדפסת, מכסות, יומן). */
function print_tabs(string $cur): void {
  $u = user(); if (!$u || $u['role'] !== 'admin') return;
  echo '<nav class="prtabs" aria-label="הדפסות">';
  foreach (['print.php' => 'שליחה להדפסה', 'print_admin.php' => 'מדפסת, מכסות ויומן'] as $f => $l) echo '<a href="' . $f . '"' . ($f === $cur ? ' class="on" aria-current="page"' : '') . '>' . e($l) . '</a>';
  echo '</nav>';
}
/** המדפסות שהסוכן דיווח עליהן (שמות), והמדפסת שנבחרה. */
function print_printers(): array { $j = json_decode(setting_get('print_printers', '[]'), true); return is_array($j) ? array_values(array_filter($j, 'is_string')) : []; }
function print_printer_chosen(): string { return setting_get('print_printer', ''); }
