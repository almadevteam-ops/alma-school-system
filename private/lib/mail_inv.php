<?php
declare(strict_types=1);
// חשבוניות ממייל: מתחבר לתיבות Gmail ב-IMAP (סיסמת אפליקציה שמוזנת רק בדף הניהול ונשמרת מוצפנת), שואב קבצי חשבונית מצורפים
// (PDF ותמונות) ושומר אותם ב"תיבת חשבוניות" לשיוך לתנועות בנק. קריאה בלבד: ההודעות לא מסומנות כנקראו ולא נמחקות.
const MAIL_MAX_MSG = 15 * 1024 * 1024;
const MAIL_PER_RUN = 40;
function mail_ready(): bool { try { return (bool)db()->query("SHOW TABLES LIKE 'mail_docs'")->fetchColumn(); } catch (Throwable $t) { return false; } }
function mail_host(): array { $h = (string)cfg('imap_host', ''); if (str_starts_with($h, '127.0.0.1:')) return [explode(':', $h)[0], (int)explode(':', $h)[1], false]; return ['imap.gmail.com', 993, true]; }   // כתובת מקומית רק לבדיקות

/** לקוח IMAP מינימלי (התחברות, בחירת תיקייה, חיפוש והבאת הודעה). */
final class MiniImap {
  private $fp; private int $n = 0;
  public function __construct(string $host, int $port, bool $tls) {
    $ctx = stream_context_create($tls ? ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]] : []);
    $this->fp = @stream_socket_client(($tls ? 'ssl://' : 'tcp://') . $host . ':' . $port, $en, $es, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$this->fp) throw new RuntimeException('אין חיבור לשרת הדואר (' . $es . ').');
    stream_set_timeout($this->fp, 30); fgets($this->fp, 4096);
  }
  /** שולח פקודה; מחזיר [הצלחה, טקסט התשובה כולל מילוליים]. */
  public function cmd(string $c, bool $secret = false): array {
    $tag = 'A' . (++$this->n); fwrite($this->fp, $tag . ' ' . $c . "\r\n"); $buf = '';
    while (($l = fgets($this->fp, 65536)) !== false) {
      $buf .= $l;
      if (preg_match('/\{(\d+)\}\r?\n$/', $l, $m)) { $need = (int)$m[1]; $got = ''; while (strlen($got) < $need) { $r = fread($this->fp, min(65536, $need - strlen($got))); if ($r === false || $r === '') break; $got .= $r; } $buf .= $got; continue; }
      if (str_starts_with($l, $tag . ' ')) return [stripos($l, $tag . ' OK') === 0, $buf];
    }
    return [false, $buf];
  }
  public function login(string $u, string $p): bool { [$ok] = $this->cmd('LOGIN "' . addcslashes($u, '"\\') . '" "' . addcslashes($p, '"\\') . '"', true); return $ok; }
  public function select(string $f): bool { [$ok] = $this->cmd('SELECT "' . addcslashes($f, '"\\') . '"'); return $ok; }
  /** מזהי הודעות (UID) לפי תנאי חיפוש. */
  public function search(string $crit): array { [$ok, $r] = $this->cmd('UID SEARCH ' . $crit); if (!$ok || !preg_match('/\* SEARCH([ \d]*)/', $r, $m)) return []; return array_map('intval', preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY)); }
  public function size(int $uid): int { [$ok, $r] = $this->cmd('UID FETCH ' . $uid . ' (RFC822.SIZE)'); return $ok && preg_match('/RFC822\.SIZE (\d+)/', $r, $m) ? (int)$m[1] : 0; }
  public function fetch(int $uid): ?string {   // BODY.PEEK: לא מסמן כנקראה
    [$ok, $r] = $this->cmd('UID FETCH ' . $uid . ' (BODY.PEEK[])'); if (!$ok || !preg_match('/BODY\[\] \{(\d+)\}\r?\n/', $r, $m, PREG_OFFSET_CAPTURE)) return null;
    return substr($r, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]);
  }
  public function close(): void { if ($this->fp) { @fwrite($this->fp, "Z LOGOUT\r\n"); @fclose($this->fp); $this->fp = null; } }
}
function mail_hdr_decode(string $v): string { $v = preg_replace('/\r?\n[ \t]+/', ' ', $v) ?? $v; $d = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8'); return trim($d !== false ? $d : $v); }
function mail_split(string $raw): array { $p = preg_split('/\r?\n\r?\n/', $raw, 2); $h = []; if (preg_match_all('/^([A-Za-z0-9\-]+):\s*((?:.|\r?\n[ \t])*)/m', $p[0], $m, PREG_SET_ORDER)) foreach ($m as $x) $h[strtolower($x[1])] ??= $x[2]; return [$h, $p[1] ?? '']; }
function mail_param(string $hdr, string $name): string {
  if (preg_match('/' . $name . '\*\d*\*?=(?:UTF-8|utf-8)\'[^\']*\'([^;]+)/i', $hdr, $m)) return rawurldecode(trim($m[1], " \"\r\n\t"));
  if (preg_match('/' . $name . '="((?:[^"\\\\]|\\\\.)*)"/i', $hdr, $m)) return mail_hdr_decode(stripslashes($m[1]));
  if (preg_match('/' . $name . '=([^;\s]+)/i', $hdr, $m)) return mail_hdr_decode($m[1]); return '';
}
/** עובר על חלקי ההודעה ומחזיר קבצים מצורפים רלוונטיים: [שם, mime, תוכן]. */
function mail_atts(array $h, string $body, int $depth = 0): array {
  $ct = (string)($h['content-type'] ?? 'text/plain'); $out = []; if ($depth > 6) return [];
  if (stripos($ct, 'multipart/') === 0 && preg_match('/boundary="?([^";\s]+)"?/i', $ct, $b)) {
    foreach (preg_split('/\r?\n?--' . preg_quote($b[1], '/') . '(?:--)?\r?\n?/', $body) as $part) { if (trim($part) === '') continue; [$ph, $pb] = mail_split($part); if ($ph) $out = array_merge($out, mail_atts($ph, $pb, $depth + 1)); }
    return $out;
  }
  $cd = (string)($h['content-disposition'] ?? ''); $name = mail_param($cd, 'filename') ?: mail_param($ct, 'name'); $mime = strtolower(trim(explode(';', $ct)[0]));
  if ($name === '' && !in_array($mime, ['application/pdf'], true)) return [];
  $enc = strtolower(trim((string)($h['content-transfer-encoding'] ?? '')));
  $data = $enc === 'base64' ? (string)base64_decode(preg_replace('/\s+/', '', $body) ?? '', false) : ($enc === 'quoted-printable' ? quoted_printable_decode($body) : $body);
  if ($data === '') return [];
  $real = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($data);   // סוג אמיתי לפי התוכן, לא לפי מה שההודעה טוענת
  if (!in_array($real, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) return [];
  if ($real !== 'application/pdf' && strlen($data) < 30000) return [];   // לוגואים וחתימות
  return [[$name !== '' ? $name : 'attachment', $real, $data]];
}
function mail_pass(array $a): string { return (string)(dec_text((string)$a['pass_enc'], 'mail:pass') ?? ''); }
/** שואבת חשבוניות חדשות מתיבה אחת. מחזיר [מספר מסמכים חדשים, הודעת שגיאה]. */
function mail_sync(int $aid): array {
  $pdo = db(); $q = $pdo->prepare('SELECT * FROM mail_accounts WHERE id = ?'); $q->execute([$aid]); $a = $q->fetch(); if (!$a) return [0, 'התיבה לא נמצאה.'];
  if (!bulk_lock('mailsync' . $aid)) return [0, 'שאיבה אחרת רצה עכשיו.'];
  $new = 0; $err = ''; $im = null; $maxUid = (int)$a['last_uid'];
  try {
    [$host, $port, $tls] = mail_host(); $im = new MiniImap($host, $port, $tls);
    if (!$im->login((string)$a['email'], mail_pass($a))) throw new RuntimeException('ההתחברות נכשלה. בדוק שסיסמת האפליקציה נכונה, ש-IMAP מופעל ב-Gmail (הגדרות ← העברה ו-POP/IMAP) ושיש אימות דו-שלבי.');
    if (!$im->select((string)$a['folder'])) throw new RuntimeException('התיקייה "' . $a['folder'] . '" לא נמצאה.');
    $uids = (int)$a['last_uid'] > 0 ? array_values(array_filter($im->search('UID ' . ((int)$a['last_uid'] + 1) . ':*'), fn($u) => $u > (int)$a['last_uid'])) : $im->search('SINCE ' . date('d-M-Y', strtotime('-30 days')));
    sort($uids); $uids = array_slice($uids, 0, MAIL_PER_RUN);
    $ins = $pdo->prepare('INSERT IGNORE INTO mail_docs (account_id, uid, idx, msg_date, from_name, from_email, subject, orig_name, stored, mime, size, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($uids as $uid) {
      $maxUid = max($maxUid, $uid); $sz = $im->size($uid); if ($sz <= 0 || $sz > MAIL_MAX_MSG) continue;
      $raw = $im->fetch($uid); if ($raw === null) continue; [$h, $body] = mail_split($raw); $atts = mail_atts($h, $body); if (!$atts) continue;
      $from = mail_hdr_decode((string)($h['from'] ?? '')); $fe = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : trim($from); $fn = trim(preg_replace('/<[^>]*>/', '', $from) ?? '', " \"'");
      $ts = strtotime((string)($h['date'] ?? '')); $md = $ts ? date('Y-m-d H:i:s', $ts) : now(); $subj = mb_substr(mail_hdr_decode((string)($h['subject'] ?? '')), 0, 300);
      foreach ($atts as $i => [$nm, $mime, $data]) {
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime]; $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (file_put_contents(bdoc_dir() . '/' . $stored, $data, LOCK_EX) === false) continue; @chmod(bdoc_dir() . '/' . $stored, 0600);
        $ins->execute([$aid, $uid, min($i, 250), $md, mb_substr($fn, 0, 200), mb_substr($fe, 0, 200), $subj, mb_substr(preg_replace('/[\r\n\/\\\\]+/', ' ', $nm) ?? '', 0, 200), $stored, $mime, strlen($data), now()]);
        if ($ins->rowCount() < 1) @unlink(bdoc_dir() . '/' . $stored); else $new++;
      }
    }
  } catch (Throwable $t) { $err = mb_substr($t->getMessage(), 0, 240); }
  if ($im) $im->close();
  $pdo->prepare('UPDATE mail_accounts SET last_uid = ?, last_run = ?, last_err = ? WHERE id = ?')->execute([$err === '' ? $maxUid : (int)$a['last_uid'], now(), $err, $aid]);
  return [$new, $err];
}
/** שאיבה אוטומטית מכל התיבות הפעילות אם עברו 30 דקות מהשאיבה האחרונה (נקרא בפתיחת דף חשבוניות ממייל). */
function mail_sync_soon(): int {
  if (!mail_ready()) return 0; $n = 0;
  foreach (db()->query("SELECT id FROM mail_accounts WHERE active = 1 AND (last_run IS NULL OR last_run < '" . date('Y-m-d H:i:s', time() - 1800) . "')")->fetchAll() as $r) { $res = mail_sync((int)$r['id']); $n += (int)$res[0]; }
  return $n;
}
/** הצעות תנועות הוצאה בבנק (בלי חשבונית) לפי שם השולח, ובדומה לתאריך ההודעה. */
function mail_suggest(array $d, int $limit = 12): array {
  $tok = array_values(array_filter(preg_split('/[\s@.\-_,()]+/u', mb_strtolower($d['from_name'] . ' ' . explode('@', (string)$d['from_email'])[0])), fn($w) => mb_strlen($w) >= 3 && !in_array($w, ['info', 'noreply', 'billing', 'invoice', 'office', 'support', 'the', 'ltd', 'בעמ', 'חשבוניות'], true)));
  $day = (string)($d['msg_date'] ?? date('Y-m-d')); $from = date('Y-m-d', strtotime($day . ' -75 days')); $to = date('Y-m-d', strtotime($day . ' +45 days'));
  $q = db()->prepare('SELECT id, tx_date, name, descr, amount FROM budget_tx WHERE is_income = 0 AND has_invoice = 0 AND doc_na = 0 AND tx_date BETWEEN ? AND ? ORDER BY tx_date DESC LIMIT 400'); $q->execute([$from, $to]); $sc = [];
  foreach ($q->fetchAll() as $r) {
    $t = mb_strtolower($r['name'] . ' ' . $r['descr']); $s = 0; foreach ($tok as $w) if (mb_strpos($t, $w) !== false) $s += 10;
    if ($s > 0) { $s += max(0, 5 - (int)(abs(strtotime((string)$r['tx_date']) - strtotime($day)) / 86400 / 10)); $sc[] = [$s, $r]; }
  }
  usort($sc, fn($a, $b) => $b[0] <=> $a[0]); return array_map(fn($x) => $x[1], array_slice($sc, 0, $limit));
}
function mail_new_count(): int { if (!mail_ready()) return 0; try { return (int)db()->query("SELECT COUNT(*) FROM mail_docs WHERE status = 'new'")->fetchColumn(); } catch (Throwable $t) { return 0; } }
