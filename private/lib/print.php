<?php
declare(strict_types=1);
// הדפסה מרחוק: מורות מעלות PDF, והסוכן שבבית הספר מושך את העבודות ומדפיס במדפסת הרשת.
// הקבצים נשמרים מוצפנים (כמו מסמכי תלמידות) ונמחקים מיד אחרי ההדפסה.
const PRINT_MAX_BYTES = 20 * 1024 * 1024;
const PRINT_MAX_PAGES = 200;
const PRINT_MAX_COPIES = 50;
const PRINT_MAX_QUEUED = 10;
const PRINT_ROLES = ['admin', 'secretary', 'teacher', 'printer'];
const PRINT_STATUS = ['pending' => 'ממתינה לאישור מזכירה', 'rejected' => 'לא אושרה', 'queued' => 'ממתינה', 'printing' => 'מודפסת עכשיו', 'done' => 'הודפסה', 'failed' => 'נכשלה', 'cancelled' => 'בוטלה'];
const PRINT_STUCK_MIN = 15;

function print_ready(): bool {
  try { return (bool)db()->query("SHOW TABLES LIKE 'print_stations'")->fetchColumn(); } catch (Throwable $t) { return false; }
}
function print_default_quota(): int { return max(0, (int)setting_get('print_quota_default', '300')); }
/** מכסה חודשית של משתמשת: ערך אישי, ואם אין אז ברירת המחדל. */
function print_quota_of(int $uid): int {
  $q = db()->prepare('SELECT print_quota FROM users WHERE id = ?'); $q->execute([$uid]); $v = $q->fetchColumn();
  return ($v === false || $v === null) ? print_default_quota() : (int)$v;
}
/** עמודים (כולל עותקים) שנוצלו החודש, בלי עבודות שנכשלו או בוטלו. */
function print_used(int $uid): int {
  $q = db()->prepare("SELECT COALESCE(SUM(pages * copies), 0) FROM print_jobs WHERE user_id = ? AND created_at >= ? AND status IN ('pending','queued','printing','done')");
  $q->execute([$uid, date('Y-m-01 00:00:00')]); return (int)$q->fetchColumn();
}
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
function print_submit(array $f, int $uid, int $copies, bool $duplex, string $paper, ?int $by = null, ?int $stationId = null): array {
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
  $q = db()->prepare("SELECT COUNT(*) FROM print_jobs WHERE user_id = ? AND status IN ('pending','queued','printing')"); $q->execute([$uid]);
  if ((int)$q->fetchColumn() >= PRINT_MAX_QUEUED) return [0, 'יש כבר ' . PRINT_MAX_QUEUED . ' הדפסות שממתינות. נא להמתין שיודפסו.'];
  $need = $pages * $copies; $quota = print_quota_of($uid); $used = print_used($uid);
  if ($used + $need > $quota) return [0, 'חריגה ממכסת העמודים החודשית: נוצלו ' . $used . ' מתוך ' . $quota . ', וההדפסה הזו דורשת עוד ' . $need . ' (עמודים כפול עותקים). אפשר לבקש מהמנהלת להגדיל את המכסה.'];
  $stored = bin2hex(random_bytes(16)); $path = PRIV . '/storage/' . $stored . '.bin';
  if (file_put_contents($path, enc_bytes($plain, 'print:' . $stored), LOCK_EX) === false) return [0, 'שמירת הקובץ נכשלה.'];
  @chmod($path, 0600);
  $st = print_station_for($uid, $by, $stationId);
  $status = ($by === null || $by === $uid) && print_needs_approval($uid) ? 'pending' : 'queued';   // מזכירה ששולחת בשם מורה: מאושר מראש
  try {
    db()->prepare('INSERT INTO print_jobs (station_id, user_id, by_user_id, orig_name, stored, size, pages, copies, duplex, paper, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
      ->execute([$st ? (int)$st['id'] : null, $uid, ($by !== null && $by !== $uid) ? $by : null, clean_name((string)$f['name']), $stored, $size, $pages, $copies, $duplex ? 1 : 0, $paper, $status, now()]);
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
  $q = db()->prepare("SELECT * FROM print_jobs WHERE id = ? AND status IN ('queued','pending')" . ($onlyUid !== null ? ' AND user_id = ?' : '')); $q->execute($onlyUid !== null ? [$id, $onlyUid] : [$id]); $j = $q->fetch();
  if (!$j) return false;
  $u = db()->prepare("UPDATE print_jobs SET status = 'cancelled', finished_at = ? WHERE id = ? AND status IN ('queued','pending')"); $u->execute([now(), $id]);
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
  // הדפסות שלא אושרו תוך 7 ימים נסגרות; קבצים של הדפסות שהסתיימו נמחקים אחרי תקופת השמירה להדפסה חוזרת
  if (print_has_approval()) {
    $p = db()->prepare("SELECT id, stored FROM print_jobs WHERE status = 'pending' AND created_at < ?"); $p->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
    foreach ($p->fetchAll() as $j) { db()->prepare("UPDATE print_jobs SET status = 'rejected', reject_note = ?, finished_at = ? WHERE id = ? AND status = 'pending'")->execute(['לא אושרה תוך 7 ימים', now(), (int)$j['id']]); print_drop_file((string)$j['stored']); }
  }
  $k = db()->prepare("SELECT id, stored FROM print_jobs WHERE status IN ('done','failed') AND stored <> '' AND finished_at < ? LIMIT 200"); $k->execute([date('Y-m-d H:i:s', time() - print_keep_days() * 86400)]);
  foreach ($k->fetchAll() as $j) { print_drop_file((string)$j['stored']); db()->prepare("UPDATE print_jobs SET stored = '' WHERE id = ?")->execute([(int)$j['id']]); }
}
/** כמה ימים נשמר קובץ שהודפס, כדי לאפשר הדפסה חוזרת (0 = נמחק מיד אחרי ההדפסה). */
function print_keep_days(): int { return max(0, min(365, (int)setting_get('print_keep_days', '30'))); }
function print_has_approval(): bool { static $v = null; if ($v === null) { try { $v = (bool)db()->query("SHOW COLUMNS FROM users LIKE 'print_approval'")->fetch(); } catch (Throwable $t) { $v = false; } } return $v; }
/** האם ההדפסות של המשתמשת עוברות לאישור מזכירה. */
function print_needs_approval(int $uid): bool {
  if (!print_has_approval()) return false;
  $q = db()->prepare('SELECT print_approval FROM users WHERE id = ?'); $q->execute([$uid]); return (int)$q->fetchColumn() === 1;
}
function print_pending_count(): int { if (!print_has_approval()) return 0; try { return (int)db()->query("SELECT COUNT(*) FROM print_jobs WHERE status = 'pending'")->fetchColumn(); } catch (Throwable $t) { return 0; } }
/** יש קובץ שמור להדפסה חוזרת? */
function print_job_has_file(array $j): bool { $s = (string)($j['stored'] ?? ''); return preg_match('/^[0-9a-f]{32}$/', $s) === 1 && is_file(PRIV . '/storage/' . $s . '.bin'); }
/** אישור עבודה שממתינה. */
function print_approve(int $id, int $by): bool {
  $q = db()->prepare("SELECT stored FROM print_jobs WHERE id = ? AND status = 'pending'"); $q->execute([$id]); $j = $q->fetch(); if (!$j || !print_job_has_file($j)) return false;
  $u = db()->prepare("UPDATE print_jobs SET status = 'queued', approved_by = ?, approved_at = ? WHERE id = ? AND status = 'pending'"); $u->execute([$by, now(), $id]); return $u->rowCount() > 0;
}
/** דחיית עבודה שממתינה (הקובץ נמחק). */
function print_reject(int $id, int $by, string $note): bool {
  $q = db()->prepare("SELECT stored FROM print_jobs WHERE id = ? AND status = 'pending'"); $q->execute([$id]); $j = $q->fetch(); if (!$j) return false;
  $u = db()->prepare("UPDATE print_jobs SET status = 'rejected', approved_by = ?, approved_at = ?, reject_note = ?, finished_at = ? WHERE id = ? AND status = 'pending'"); $u->execute([$by, now(), mb_substr(trim($note), 0, 200), now(), $id]);
  if ($u->rowCount() < 1) return false; print_drop_file((string)$j['stored']); return true;
}
/** הדפסה חוזרת של עבודה קודמת מתוך הקובץ השמור. מנהלת/מזכירה: לכל משתמשת; אחרת רק על עבודה של $by עצמה. מחזיר [id, הודעה]. */
function print_reprint(int $jobId, int $by, bool $manager, int $copies = 0): array {
  $q = db()->prepare('SELECT * FROM print_jobs WHERE id = ?'); $q->execute([$jobId]); $j = $q->fetch();
  if (!$j || (!$manager && (int)$j['user_id'] !== $by)) return [0, 'ההדפסה לא נמצאה.'];
  if (!in_array($j['status'], ['done', 'failed'], true)) return [0, 'אפשר להדפיס שוב רק הדפסה שהסתיימה.'];
  $plain = print_read_file((string)$j['stored']); if ($plain === null) return [0, 'הקובץ כבר לא שמור בשרת (נשמר ' . print_keep_days() . ' ימים). יש להעלות אותו מחדש.'];
  $uid = (int)$j['user_id']; $copies = $copies > 0 ? max(1, min(PRINT_MAX_COPIES, $copies)) : (int)$j['copies']; $pages = (int)$j['pages'];
  if (!bulk_lock('print_u' . $uid)) return [0, 'ההדפסה הקודמת עדיין נשמרת. נסו שוב בעוד רגע.'];
  $c = db()->prepare("SELECT COUNT(*) FROM print_jobs WHERE user_id = ? AND status IN ('pending','queued','printing')"); $c->execute([$uid]);
  if ((int)$c->fetchColumn() >= PRINT_MAX_QUEUED) return [0, 'יש כבר ' . PRINT_MAX_QUEUED . ' הדפסות שממתינות. נא להמתין שיודפסו.'];
  $quota = print_quota_of($uid); $used = print_used($uid);
  if ($used + $pages * $copies > $quota) return [0, 'חריגה ממכסת העמודים החודשית: נוצלו ' . $used . ' מתוך ' . $quota . ', וההדפסה החוזרת דורשת עוד ' . ($pages * $copies) . '.'];
  $stored = bin2hex(random_bytes(16)); $path = PRIV . '/storage/' . $stored . '.bin';
  if (file_put_contents($path, enc_bytes($plain, 'print:' . $stored), LOCK_EX) === false) return [0, 'שמירת הקובץ נכשלה.'];
  @chmod($path, 0600);
  $st = print_station_for($uid, $by, $j['station_id'] !== null ? (int)$j['station_id'] : null);
  $status = !$manager && print_needs_approval($uid) ? 'pending' : 'queued';
  try {
    db()->prepare('INSERT INTO print_jobs (station_id, user_id, by_user_id, orig_name, stored, size, pages, copies, duplex, paper, status, created_at, reprint_of) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
      ->execute([$st ? (int)$st['id'] : null, $uid, $by !== $uid ? $by : null, (string)$j['orig_name'], $stored, (int)$j['size'], $pages, $copies, (int)$j['duplex'], (string)$j['paper'], $status, now(), $jobId]);
  } catch (Throwable $t) { @unlink($path); throw $t; }
  return [(int)db()->lastInsertId(), $status === 'pending' ? 'נשלח לאישור מזכירה.' : 'נשלח להדפסה חוזרת.'];
}

/** האם המשתמשת רשאית לנהל תחנות, מדפסות ומכסות: מנהלת תמיד; מזכירה כל עוד המנהלת לא כיבתה את ההרשאה. */
function print_can_manage(?array $u = null): bool { $u = $u ?? user(); if (!$u) return false; return $u['role'] === 'admin' || ($u['role'] === 'secretary' && setting_get('print_sec_admin', '1') === '1'); }
/** לשוניות אזור "הדפסות": שליחה, כרטיסי מורות ודשבורדים (מנהלת ומזכירות), וניהול (מנהלת בלבד). */
function print_tabs(string $cur): void {
  $u = user(); if (!$u || !in_array($u['role'], ['admin', 'secretary'], true)) return;
  $pc = print_pending_count();
  $tabs = ['print.php' => 'שליחה להדפסה', 'print_approve.php' => 'אישורים' . ($pc ? ' (' . $pc . ')' : ''), 'print_teachers.php' => 'כרטיסי מורות', 'print_dash.php' => 'דשבורדים חודשיים', 'print_log.php' => 'כל ההדפסות'];
  if (print_can_manage($u)) $tabs['print_admin.php'] = 'מדפסת, מכסות ויומן';
  if (print_can_add_users($u)) $tabs['print_users.php'] = 'משתמשות הדפסה';
  echo '<nav class="prtabs" aria-label="הדפסות">';
  foreach ($tabs as $f => $l) echo '<a href="' . $f . '"' . ($f === $cur ? ' class="on" aria-current="page"' : '') . '>' . e($l) . '</a>';
  echo '</nav>';
}
/** מורות פעילות (למנהלת/מזכירות: כרטיסים ודשבורדים). */
function print_teacher_list(): array { return db()->query("SELECT id, display_name, username, print_quota FROM users WHERE active = 1 AND role = 'teacher' ORDER BY display_name")->fetchAll(); }
/** חודש תקין בצורת YYYY-MM, ואם לא תקין החודש הנוכחי. */
function print_month_arg(string $m): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : date('Y-m'); }
/** שורות חודשים לבחירה: 12 החודשים האחרונים. */
function print_month_chips(string $cur, string $page, string $extra = ''): void {
  echo '<nav class="prtabs mchips" aria-label="חודש">';
  for ($i = 0; $i < 12; $i++) { $ym = date('Y-m', strtotime('first day of -' . $i . ' month')); echo '<a href="' . $page . '?m=' . $ym . $extra . '"' . ($ym === $cur ? ' class="on" aria-current="page"' : '') . '>' . e(print_month_label($ym)) . '</a>'; }
  echo '</nav>';
}
function print_month_label(string $ym): string {
  static $n = [1 => 'ינואר', 'פברואר', 'מרץ', 'אפריל', 'מאי', 'יוני', 'יולי', 'אוגוסט', 'ספטמבר', 'אוקטובר', 'נובמבר', 'דצמבר'];
  return $n[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
}
/** נתוני חודש למורה אחת: עמודים שהודפסו, ממתינים, מספר עבודות, כשלים, ופירוט לפי יום. */
function print_month_stats(int $uid, string $ym): array {
  $from = $ym . '-01 00:00:00'; $to = date('Y-m-d H:i:s', strtotime($from . ' +1 month'));
  $q = db()->prepare('SELECT status, pages, copies, created_at FROM print_jobs WHERE user_id = ? AND created_at >= ? AND created_at < ?'); $q->execute([$uid, $from, $to]);
  $r = ['done' => 0, 'queued' => 0, 'jobs' => 0, 'failed' => 0, 'cancelled' => 0, 'days' => []];
  foreach ($q->fetchAll() as $j) {
    $p = (int)$j['pages'] * (int)$j['copies']; $r['jobs']++;
    if ($j['status'] === 'done') { $r['done'] += $p; $d = (int)substr((string)$j['created_at'], 8, 2); $r['days'][$d] = ($r['days'][$d] ?? 0) + $p; }
    elseif (in_array($j['status'], ['queued', 'printing'], true)) $r['queued'] += $p;
    elseif ($j['status'] === 'failed') $r['failed']++; else $r['cancelled']++;
  }
  return $r;
}
/** גרף עמודות יומי (SVG בלי עיצוב בתוך ה-HTML). */
function print_days_svg(array $days, string $ym): string {
  $n = (int)date('t', strtotime($ym . '-01')); $max = max(1, $days ? max($days) : 1); $w = 100 / $n;
  $o = '<svg class="pdays" viewBox="0 0 100 30" preserveAspectRatio="none" role="img" aria-label="הדפסות לפי יום בחודש"><rect class="bg" width="100" height="30"/>';
  foreach ($days as $d => $v) { $h = max(1, round($v / $max * 28, 1)); $o .= '<rect class="fg" x="' . round(($d - 1) * $w + 0.3, 2) . '" y="' . (30 - $h) . '" width="' . round($w - 0.6, 2) . '" height="' . $h . '"><title>' . $d . ': ' . $v . ' עמ׳</title></rect>'; }
  return $o . '</svg>';
}
/** כרטיס דשבורד של מורה לחודש. */
function print_dash_panel(array $t, string $ym, bool $link = true): void {
  $uid = (int)$t['id']; $s = print_month_stats($uid, $ym); $quota = print_quota_of($uid); $pc = $quota > 0 ? min(100, (int)round(($s['done'] + $s['queued']) / $quota * 100)) : 100;
  echo '<div class="card pdash"><div class="prh"><b>' . ($link ? '<a href="print_teacher.php?id=' . $uid . '&amp;m=' . e($ym) . '">' . e($t['display_name']) . '</a>' : e($t['display_name'])) . '</b><span class="mu">מכסה: ' . $quota . ' עמ׳</span></div>';
  echo '<div class="pkpi"><div><b>' . $s['done'] . '</b><span>עמודים שהודפסו</span></div><div><b>' . $s['jobs'] . '</b><span>עבודות</span></div><div><b>' . $s['queued'] . '</b><span>ממתינים</span></div><div><b>' . $s['failed'] . '</b><span>נכשלו</span></div></div>';
  echo '<svg class="pbar' . ($pc >= 90 ? ' hot' : '') . '" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect class="bg" width="100" height="8"/><rect class="fg" width="' . $pc . '" height="8"/></svg>';
  echo print_days_svg($s['days'], $ym) . '</div>';
}
/** טבלת הדפסות של משתמשת (כרטיס מורה). */
function print_jobs_table(array $jobs, bool $cancel = true, bool $reprint = true): void {
  if (!$jobs) { echo '<p class="mu">אין הדפסות בחודש זה.</p>'; return; }
  echo '<table class="prt"><tr><th>קובץ</th><th>עמודים</th><th>עותקים</th><th>נשלח</th><th>מצב</th><th></th></tr>';
  foreach ($jobs as $j) {
    echo '<tr><td data-l="קובץ">' . e($j['orig_name']) . (!empty($j['by_name']) ? ' <span class="mu">(נשלח ע"י ' . e($j['by_name']) . ')</span>' : '') . '</td><td data-l="עמודים">' . (int)$j['pages'] . '</td><td data-l="עותקים">' . (int)$j['copies'] . ($j['duplex'] ? ' · דו־צדדי' : '') . ' · ' . e($j['paper']) . '</td>'
      . '<td data-l="נשלח">' . e(date('d/m H:i', strtotime($j['created_at']))) . '</td><td data-l="מצב"><span class="pill pj-' . e($j['status']) . '">' . e(PRINT_STATUS[$j['status']] ?? $j['status']) . '</span>' . ($j['error'] !== '' ? ' <span class="er">' . e($j['error']) . '</span>' : '') . '</td><td>';
    if (print_job_has_file($j)) echo '<a class="btn sec" target="_blank" rel="noopener noreferrer" href="print_view.php?id=' . (int)$j['id'] . '">צפייה</a> ';
    if ($reprint && in_array($j['status'], ['done', 'failed'], true) && print_job_has_file($j)) echo print_reprint_form((int)$j['id']);
    if ($cancel && in_array($j['status'], ['queued', 'pending'], true)) echo '<form method="post" class="inl">' . csrf_field() . '<input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="' . (int)$j['id'] . '"><button class="sec">ביטול</button></form>';
    echo '</td></tr>';
  }
  echo '</table>';
}
/** תחנות הדפסה (מחשב + מדפסת). */
function print_stations(): array { try { return db()->query('SELECT s.*, u.display_name owner_name FROM print_stations s LEFT JOIN users u ON u.id = s.owner_id ORDER BY s.is_default DESC, s.id')->fetchAll(); } catch (Throwable $t) { return []; } }
function print_station_get(int $id): ?array { $q = db()->prepare('SELECT * FROM print_stations WHERE id = ?'); $q->execute([$id]); return $q->fetch() ?: null; }
/** התחנות שמשתמשת רשאית להדפיס בהן: מנהלת כל התחנות; אחרות: התחנה שלה (owner) ועוד תחנות שהמנהלת סימנה במשתמשים; אם אין אף אחת, תחנת ברירת המחדל. */
function print_allowed_stations(int $uid): array {
  static $cache = [];
  if (isset($cache[$uid])) return $cache[$uid];
  $all = print_stations(); if (!$all) return $cache[$uid] = [];
  $q = db()->prepare('SELECT role FROM users WHERE id = ?'); $q->execute([$uid]); if ($q->fetchColumn() === 'admin') return $cache[$uid] = $all;
  $ids = [];
  foreach ($all as $st) if ((int)$st['owner_id'] === $uid) $ids[(int)$st['id']] = true;
  try { $l = db()->prepare('SELECT station_id FROM print_station_users WHERE user_id = ?'); $l->execute([$uid]); foreach ($l->fetchAll(PDO::FETCH_COLUMN) as $x) $ids[(int)$x] = true; } catch (Throwable $t) { }
  $out = array_values(array_filter($all, fn($st) => isset($ids[(int)$st['id']])));
  if (!$out) { foreach ($all as $st) if ((int)$st['is_default'] === 1) { $out = [$st]; break; } if (!$out) $out = [$all[0]]; }
  return $cache[$uid] = $out;
}
/** התחנה שבה מודפסת עבודה של $uid שנשלחה ע"י $by. $want = תחנה שנבחרה בטופס: תתקבל רק אם השולחת רשאית אליה. ללא בחירה: התחנה של השולחת, ואם אין אז ברירת המחדל. */
function print_station_for(int $uid, ?int $by = null, ?int $want = null): ?array {
  $sender = $by ?? $uid; $allowed = print_allowed_stations($sender);
  if ($want) foreach ($allowed as $st) if ((int)$st['id'] === $want) return $st;
  foreach ($allowed as $st) if ((int)$st['owner_id'] === $sender) return $st;
  if ($allowed) return $allowed[0];
  return db()->query('SELECT * FROM print_stations ORDER BY is_default DESC, id LIMIT 1')->fetch() ?: null;
}
/** מזכירות שהמנהלת הסמיכה להוסיף משתמשות הדפסה (מדפסות בלבד). */
function print_user_mgr_ids(): array { return array_values(array_filter(array_map('intval', explode(',', setting_get('print_user_mgrs', ''))))); }
function print_can_add_users(?array $u = null): bool { $u = $u ?? user(); if (!$u) return false; return $u['role'] === 'admin' || ($u['role'] === 'secretary' && in_array((int)$u['id'], print_user_mgr_ids(), true)); }
/** מפתח התחנה (מוצפן בבסיס הנתונים) או null אם עוד לא נשמר. */
function print_station_key(array $st): ?string { $k = (string)($st['key_enc'] ?? ''); if ($k === '') return null; $v = dec_text($k, 'print:stkey'); return ($v !== null && preg_match('/^[0-9a-f]{20,64}$/', $v)) ? $v : null; }
function print_station_key_store(int $sid, string $key): void { try { db()->prepare('UPDATE print_stations SET key_enc = ? WHERE id = ?')->execute([enc_text($key, 'print:stkey'), $sid]); } catch (Throwable $t) { } }

/** שניות מאז הפנייה האחרונה של התחנה, או null אם מעולם לא. */
function print_station_age(?array $s): ?int { $t = (int)($s['seen_at'] ?? 0); return $t > 0 ? time() - $t : null; }
function print_station_ok(?array $s): bool { $a = print_station_age($s); return $a !== null && $a < 300; }
function print_station_printers(?array $s): array { $j = json_decode((string)($s['printers'] ?? '[]'), true); return is_array($j) ? array_values(array_filter($j, 'is_string')) : []; }
/** הודעת מצב התחנה למי ששולחת הדפסה. */
function print_station_note(?array $s): void {
  if (!$s) { echo '<p class="aptn">עוד לא הוגדרה תחנת הדפסה. המנהלת מוסיפה תחנה בדף "מדפסת, מכסות ויומן".</p>'; return; }
  if (!print_station_ok($s)) echo '<p class="aptn">תחנת ההדפסה "' . e($s['name']) . '" לא מחוברת כרגע. אפשר לשלוח, וההדפסה תתבצע ברגע שהיא תתחבר.</p>';
  else echo '<p class="mu">מדפיסה בתחנה: ' . e($s['name']) . '.</p>';
}

/** טופס "הדפסה חוזרת" קטן בשורה של עבודה (נשלח ל-print_job.php וחוזר לעמוד הנוכחי). */
function print_reprint_form(int $id): string {
  $back = basename((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)); $qs = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
  return '<form method="post" action="print_job.php" class="inl">' . csrf_field() . once_field('reprint' . $id) . '<input type="hidden" name="act" value="reprint"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . e($back . ($qs !== '' ? '?' . $qs : '')) . '"><button class="sec" data-confirm="לשלוח שוב להדפסה?">הדפסה חוזרת</button></form>';
}
