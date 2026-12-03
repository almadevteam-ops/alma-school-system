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

// ---------- הגדרות סינון ושמות ----------
function mail_rules(): array {
  $l = fn(string $k, string $d) => array_values(array_filter(array_map('trim', preg_split('/[,\n،]+/u', setting_get($k, $d)) ?: [])));
  $since = setting_get('mail_since', '2026-09-01'); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) $since = '2026-09-01';
  return ['kw' => $l('mail_kw_doc', 'חשבונית, קבלה, חשבון מס, invoice, receipt'), 'ours' => $l('mail_names_ours', 'שבילי יחד'), 'excl' => $l('mail_names_excl', 'ישעיהו שטרן, אסתי שטרן'), 'review' => $l('mail_names_review', 'תהילה, עלמא'), 'since' => $since];
}
function mail_norm(string $t): array {   // טוקנים מנורמלים (בלי ניקוד/פיסוק), באותיות קטנות
  $t = preg_replace('/[\x{0591}-\x{05C7}]/u', '', $t) ?? $t; $t = str_replace(['"', '״', '׳', "'", '`'], '', $t);
  return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}
function mail_rev(string $w): string { return implode('', array_reverse(preg_split('//u', $w, -1, PREG_SPLIT_NO_EMPTY) ?: [])); }
/** האם שם (אחד או יותר מילים) מופיע בטקסט: בכל סדר מילים בחלון קרוב, גם בכתיבה הפוכה (PDF), וגם עם אות שימוש (ל/ב/ו...). */
function mail_name_hit(array $toks, string $name): bool {
  $nw = mail_norm($name); if (!$nw) return false; $set = [];
  foreach ($toks as $i => $w) { $set[$i] = [$w, mail_rev($w)]; }
  $m = function (string $x, string $n): bool { return $x === $n || (mb_strlen($x) === mb_strlen($n) + 1 && mb_substr($x, 1) === $n && preg_match('/^[ולבהכמש]/u', $x)); };
  $pos = []; foreach ($nw as $k => $n) { $pos[$k] = []; foreach ($set as $i => $v) if ($m($v[0], $n) || $m($v[1], $n) || $m($v[0], mail_rev($n)) ) $pos[$k][] = $i; if (!$pos[$k]) return false; }
  if (count($nw) === 1) return true;
  foreach ($pos[0] as $p0) { $ok = true; for ($k = 1; $k < count($nw); $k++) { $f = false; foreach ($pos[$k] as $pk) if (abs($pk - $p0) <= 4) { $f = true; break; } if (!$f) { $ok = false; break; } } if ($ok) return true; }
  return false;
}
function mail_squash(string $t): string { return implode('', mail_norm($t)); }
/** התאמה "דחוסה" לטקסט שחולץ בלי כלי חיצוני (מילים מפוצלות/הפוכות): בלי רווחים, בשני הכיוונים. */
function mail_sq_has(string $text, string $needle): bool { $a = mail_squash($text); $n = mail_squash($needle); return $n !== '' && (mb_strpos($a, $n) !== false || mb_strpos($a, mail_rev($n)) !== false); }
function mail_names_scan(string $text, array $rules, bool $sq = false): array {
  $toks = mail_norm($text); $r = ['ours' => false, 'excl' => false, 'review' => false];
  foreach (['ours', 'excl', 'review'] as $k) foreach ($rules[$k] as $n) if (mail_name_hit($toks, $n) || ($sq && mail_sq_has($text, $n))) { $r[$k] = true; break; }
  return $r;
}
function mail_is_doc(string $text, array $rules, bool $sq = false): bool { $l = mb_strtolower($text); foreach ($rules['kw'] as $k) if ($k !== '' && (mb_strpos($l, mb_strtolower($k)) !== false || ($sq && mail_sq_has($text, $k)))) return true; return false; }
/** מחזיר [סטטוס, סיבה]: skipped | check | new. */
function mail_decide(array $hit, bool $hasText): array {
  if ($hit['excl'] && !$hit['ours'] && !$hit['review']) return ['skipped', 'על שם בעלי הבית'];
  if ($hit['excl']) return ['check', 'מופיע גם שם שלא נלקח וגם שם אחר: לבירור'];
  if ($hit['ours'] && !$hit['review']) return ['new', ''];
  if ($hit['ours'] && $hit['review']) return ['check', 'מופיע גם שבילי יחד וגם שם לבירור'];
  if ($hit['review']) return ['check', 'על שם תהילה / עלמא: לבירור שם ושיוך'];
  return ['check', $hasText ? 'לא נמצא שם מוכר במסמך: לבירור' : 'אי אפשר לקרוא טקסט מהמסמך (תמונה או PDF סרוק): לבירור'];
}
/** סכום כולל מתוך טקסט חשבונית (מילות מפתח, ואם אין: הגדול ביותר עם אגורות). */
function mail_amount(string $t): ?float {
  $num = '(\d{1,3}(?:,\d{3})*\.\d{2}|\d+\.\d{2})'; $best = null;
  if (preg_match_all('/(?:סה"כ|סה״כ|סהכ|לתשלום|total|amount due|grand total)[^\d]{0,40}' . $num . '/iu', $t, $m)) foreach ($m[1] as $x) { $v = (float)str_replace(',', '', $x); if ($best === null || $v > $best) $best = $v; }
  if ($best !== null) return $best;
  if (preg_match_all('/' . $num . '/', $t, $m)) foreach ($m[1] as $x) { $v = (float)str_replace(',', '', $x); if ($best === null || $v > $best) $best = $v; }
  return $best;
}

// ---------- חילוץ טקסט מ-PDF ----------
function pdf_text(string $data, bool &$viaPhp = false): string {
  $viaPhp = false;
  if (strlen($data) < 20 || !str_starts_with(ltrim($data), '%PDF')) return '';
  if (!(bool)cfg('pdftotext_off', false) && function_exists('proc_open')) {
    $tmp = tempnam(sys_get_temp_dir(), 'mpdf'); if ($tmp !== false) {
      file_put_contents($tmp, $data); $t = '';
      $p = @proc_open(['pdftotext', '-q', '-enc', 'UTF-8', '-l', '5', $tmp, '-'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
      if (is_resource($p)) { stream_set_timeout($pipes[1], 15); $t = (string)stream_get_contents($pipes[1], 400000); fclose($pipes[1]); $rc = proc_close($p); if ($rc !== 0 && $rc !== -1) $t = ''; }
      @unlink($tmp); if (trim($t) !== '') return $t;
    }
  }
  $viaPhp = true; return pdf_text_php($data);
}
/** חילוץ מינימלי בלי כלים חיצוניים: פותח זרמי Flate, קורא ToUnicode לכל פונט ומפענח Tj/TJ. */
function pdf_text_php(string $d): string {
  $objs = []; if (!preg_match_all('/(\d+)\s+\d+\s+obj(.*?)endobj/s', $d, $mm, PREG_SET_ORDER)) return '';
  $streams = []; $fontCmap = []; $nameFont = [];
  foreach ($mm as $o) {
    $id = (int)$o[1]; $body = $o[2]; $dict = $body; $st = null;
    if (preg_match('/^(.*?)stream\r?\n(.*)endstream/s', $body, $x)) { $dict = $x[1]; $raw = rtrim($x[2], "\r\n"); $st = str_contains($dict, 'FlateDecode') ? (@gzuncompress($raw) ?: @gzinflate(substr($raw, 2)) ?: '') : $raw; }
    $objs[$id] = [$dict, $st];
  }
  foreach ($objs as $id => [$dict, $st]) {   // פונטים -> ToUnicode
    if (preg_match('/\/ToUnicode\s+(\d+)\s+0\s+R/', $dict, $x) && isset($objs[(int)$x[1]][1])) $fontCmap[$id] = pdf_cmap((string)$objs[(int)$x[1]][1]);
    if (preg_match_all('/\/(F[\w\-]+|[A-Za-z]\d+)\s+(\d+)\s+0\s+R/', $dict, $fm, PREG_SET_ORDER)) foreach ($fm as $f) $nameFont[$f[1]] ??= (int)$f[2];
  }
  $out = '';
  foreach ($objs as [$dict, $st]) {
    if ($st === null || $st === '' || !preg_match('/\b(BT|Tj|TJ)\b/', $st)) continue;
    $map = null; $wide = false;
    foreach (preg_split('/\r?\n/', $st) as $ln) {
      if (preg_match('/\/([\w\-]+)\s+[\d.]+\s+Tf/', $ln, $x)) { $fid = $nameFont[$x[1]] ?? 0; $map = $fontCmap[$fid][0] ?? null; $wide = $fontCmap[$fid][1] ?? false; }
      if (!preg_match('/(Tj|TJ|\')\s*$/', $ln) && !str_contains($ln, 'TJ') && !str_contains($ln, 'Tj')) { if (str_contains($ln, 'ET') || str_contains($ln, 'Td') || str_contains($ln, 'T*')) $out .= "\n"; continue; }
      if (preg_match_all('/<([0-9A-Fa-f\s]+)>|\(((?:[^()\\\\]|\\\\.)*)\)/s', $ln, $sm, PREG_SET_ORDER)) {
        foreach ($sm as $s) {
          $bytes = isset($s[1]) && $s[1] !== '' ? (string)hex2bin(preg_replace('/\s+/', '', $s[1]) . (strlen(preg_replace('/\s+/', '', $s[1])) % 2 ? '0' : '')) : stripcslashes($s[2] ?? '');
          if ($map !== null) { $step = $wide ? 2 : 1; for ($i = 0; $i + $step <= strlen($bytes); $i += $step) { $c = $step === 2 ? (ord($bytes[$i]) << 8 | ord($bytes[$i + 1])) : ord($bytes[$i]); $out .= $map[$c] ?? ''; } }
          else $out .= preg_replace('/[^\x20-\x7e]/', '', $bytes);
        }
        $out .= ' ';
      }
      $out .= "\n";
    }
  }
  return $out;
}
function pdf_cmap(string $c): array {
  $map = []; $wide = false; $u = fn(string $h) => (string)mb_convert_encoding((string)hex2bin(str_pad($h, (int)(ceil(strlen($h) / 4) * 4), '0', STR_PAD_LEFT)), 'UTF-8', 'UTF-16BE');
  if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $c, $b)) foreach ($b[1] as $blk) if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $p, PREG_SET_ORDER)) foreach ($p as $x) { if (strlen($x[1]) >= 4) $wide = true; $map[hexdec($x[1])] = $u($x[2]); }
  if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $c, $b)) foreach ($b[1] as $blk) if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]+>|\[[^\]]*\])/', $blk, $p, PREG_SET_ORDER)) foreach ($p as $x) {
    if (strlen($x[1]) >= 4) $wide = true; $a = hexdec($x[1]); $z = min(hexdec($x[2]), $a + 4000);
    if ($x[3][0] === '[') { preg_match_all('/<([0-9A-Fa-f]+)>/', $x[3], $arr); foreach ($arr[1] as $k => $h) $map[$a + $k] = $u($h); }
    else { $base = hexdec(trim($x[3], '<>')); for ($k = 0; $a + $k <= $z; $k++) $map[$a + $k] = $u(dechex($base + $k)); }
  }
  return [$map, $wide];
}

// ---------- גוף ההודעה וקישורים ----------
function mail_decode_part(array $h, string $body): string {
  $enc = strtolower(trim((string)($h['content-transfer-encoding'] ?? '')));
  $d = $enc === 'base64' ? (string)base64_decode(preg_replace('/\s+/', '', $body) ?? '', false) : ($enc === 'quoted-printable' ? quoted_printable_decode($body) : $body);
  $cs = preg_match('/charset="?([\w\-]+)/i', (string)($h['content-type'] ?? ''), $m) ? $m[1] : 'UTF-8';
  if (strtoupper($cs) !== 'UTF-8') { $x = @iconv($cs, 'UTF-8//IGNORE', $d); if ($x !== false) $d = $x; }
  return $d;
}
/** ['text' => טקסט נקי, 'links' => [[url, טקסט הקישור]]] מכל חלקי ה-text וה-html. */
function mail_bodies(array $h, string $body, int $depth = 0): array {
  $ct = (string)($h['content-type'] ?? 'text/plain'); $r = ['text' => '', 'links' => []]; if ($depth > 6) return $r;
  if (stripos($ct, 'multipart/') === 0 && preg_match('/boundary="?([^";\s]+)"?/i', $ct, $b)) {
    foreach (preg_split('/\r?\n?--' . preg_quote($b[1], '/') . '(?:--)?\r?\n?/', $body) as $part) { if (trim($part) === '') continue; [$ph, $pb] = mail_split($part); if (!$ph) continue; $x = mail_bodies($ph, $pb, $depth + 1); $r['text'] .= "\n" . $x['text']; $r['links'] = array_merge($r['links'], $x['links']); }
    return $r;
  }
  $mime = strtolower(trim(explode(';', $ct)[0])); if (str_contains(strtolower((string)($h['content-disposition'] ?? '')), 'attachment')) return $r;
  if ($mime === 'text/html') {
    $html = mail_decode_part($h, $body);
    if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $m, PREG_SET_ORDER)) foreach ($m as $x) $r['links'][] = [html_entity_decode($x[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), trim(html_entity_decode(strip_tags($x[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))];
    $t = preg_replace('/<(script|style)\b.*?<\/\1>/is', ' ', $html) ?? $html; $t = preg_replace('/<br\s*\/?>|<\/(p|div|tr|li|h\d)>/i', "\n", $t) ?? $t;
    $r['text'] = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  } elseif ($mime === 'text/plain' || $mime === '') {
    $t = mail_decode_part($h, $body); $r['text'] = $t;
    if (preg_match_all('~https?://[^\s<>"\')\]]+~i', $t, $m)) foreach ($m[0] as $u) $r['links'][] = [rtrim($u, '.,;'), ''];
  }
  return $r;
}
/** קישורים שנראים כקישור לחשבונית/קבלה, לפי טקסט הקישור או הכתובת. */
function mail_pick_links(array $links, array $rules, int $max = 3): array {
  $kw = array_merge($rules['kw'], ['הורד', 'לצפייה', 'צפייה', 'download', 'view', 'pdf', 'invoice', 'receipt', 'doc']); $out = [];
  foreach ($links as [$u, $txt]) {
    if (!preg_match('~^https?://~i', $u) || mb_strlen($u) > 580) continue; $l = mb_strtolower($u . ' ' . $txt);
    if (preg_match('~unsubscribe|mailto:|facebook\.com|instagram\.com|twitter\.com|linkedin\.com|google\.com/(?:maps|policies)|/privacy|/terms~i', $l)) continue;
    $hit = false; foreach ($kw as $k) if ($k !== '' && mb_strpos($l, mb_strtolower($k)) !== false) { $hit = true; break; }
    if ($hit && !in_array($u, $out, true)) $out[] = $u; if (count($out) >= $max) break;
  }
  return $out;
}

// ---------- הורדה בטוחה מקישור ----------
function mail_url_ok(string $url, ?string &$ip): bool {
  $p = parse_url($url); $ip = null; if (!$p || empty($p['host'])) return false; $sch = strtolower((string)($p['scheme'] ?? '')); $local = (bool)cfg('mail_link_allow_local', false);
  if (!($sch === 'https' || ($local && $sch === 'http'))) return false; if (isset($p['user']) || isset($p['pass'])) return false;
  $port = (int)($p['port'] ?? ($sch === 'https' ? 443 : 80)); if (!$local && $port !== 443) return false;
  $host = $p['host']; $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(@gethostbynamel($host) ?: [], array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
  if (!$ips) return false;
  foreach ($ips as $i) { if (!filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && !($local && str_starts_with($i, '127.'))) return false; }   // בבדיקות בלבד אפשר לולאה-חוזרת מקומית
  $ip = $ips[0]; return true;
}
/** מוריד עד 4 הפניות ידניות, עד 10MB. מחזיר [mime, תוכן, כתובת סופית] או null. */
function mail_fetch_url(string $url, int $hop = 0): ?array {
  if (!function_exists('curl_init')) return null; $cur = $url; $local = (bool)cfg('mail_link_allow_local', false);
  for ($r = 0; $r < 5; $r++) {
    if (!mail_url_ok($cur, $ip)) return null; $p = parse_url($cur); $port = (int)($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80)); $buf = ''; $loc = ''; $over = false;
    $ch = curl_init($cur); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; AlmaInvoiceFetch)',
      CURLOPT_RESOLVE => [$p['host'] . ':' . $port . ':' . $ip], CURLOPT_PROTOCOLS => $local ? (CURLPROTO_HTTP | CURLPROTO_HTTPS) : CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => !$local,
      CURLOPT_HTTPHEADER => ['Accept: application/pdf,text/html;q=0.8,*/*;q=0.5'],
      CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9)); return strlen($h); },
      CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, &$over) { $buf .= $d; if (strlen($buf) > 10 * 1024 * 1024) { $over = true; return -1; } return strlen($d); }]);
    curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch); if ($over) return null;
    if ($code >= 300 && $code < 400 && $loc !== '') { if (!preg_match('~^https?://~i', $loc)) { $b = parse_url($cur); $loc = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '') . ($loc[0] === '/' ? $loc : '/' . $loc); } $cur = $loc; continue; }
    if ($code !== 200 || $buf === '') return null;
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($buf); return [$mime, $buf, $cur];
  }
  return null;
}
/** מנסה להגיע לקובץ חשבונית מקישור: PDF/תמונה ישירות, או דף HTML עם קישור אחד נוסף לקובץ. */
function mail_follow(string $url, array $rules): ?array {
  $f = mail_fetch_url($url); if (!$f) return null;
  if (in_array($f[0], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) return [$f[1], $f[0]];
  if ($f[0] === 'text/html' || $f[0] === 'text/plain') {
    $links = []; if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $f[1], $m, PREG_SET_ORDER)) foreach ($m as $x) { $u = html_entity_decode($x[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'); if (!preg_match('~^https?://~i', $u)) { $b = parse_url($f[2]); $u = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '') . ($u !== '' && $u[0] === '/' ? $u : '/' . $u); } $links[] = [$u, trim(strip_tags($x[2]))]; }
    if (preg_match_all('~(?:href|src|url)["\']?\s*[:=]\s*["\'](https?://[^"\']+\.pdf[^"\']*)["\']~i', $f[1], $m)) foreach ($m[1] as $u) array_unshift($links, [html_entity_decode($u), 'pdf']);
    foreach (array_slice(mail_pick_links($links, $rules, 2), 0, 2) as $u) { $g = mail_fetch_url($u); if ($g && $g[0] === 'application/pdf') return [$g[1], $g[0]]; }
  }
  return null;
}

// ---------- שיוך לתנועה ----------
function mail_attach(array $d, int $tx, string $who): void {
  $pdo = db();
  $pdo->prepare("INSERT INTO budget_docs (tx_id, payable_id, kind, orig_name, stored, mime, size, created_by, created_at) VALUES (?,NULL,'inv',?,?,?,?,?,?)")->execute([$tx, $d['orig_name'], $d['stored'], $d['mime'], (int)$d['size'], mb_substr($who, 0, 100), now()]);
  $pdo->prepare('UPDATE budget_tx SET has_invoice = 1, updated_at = ? WHERE id = ?')->execute([now(), $tx]);
  $pdo->prepare("UPDATE mail_docs SET status = 'assigned', tx_id = ?, handled_by = ?, handled_at = ? WHERE id = ?")->execute([$tx, $who, now(), (int)$d['id']]);
  try { bdrive_after(); } catch (Throwable $t) {}
}
/** תנועת הוצאה אחת בלבד (בלי חשבונית) שסכומה זהה לסכום המסמך, בסביבת תאריך ההודעה. אחרת null. */
function mail_unique_tx(float $amt, string $day): ?int {
  $from = date('Y-m-d', strtotime($day . ' -75 days')); $to = date('Y-m-d', strtotime($day . ' +45 days'));
  $q = db()->prepare('SELECT id FROM budget_tx WHERE is_income = 0 AND has_invoice = 0 AND doc_na = 0 AND ABS(ABS(amount) - ?) < 0.005 AND tx_date BETWEEN ? AND ? LIMIT 3'); $q->execute([$amt, $from, $to]); $r = $q->fetchAll();
  return count($r) === 1 ? (int)$r[0]['id'] : null;
}

/** שואבת חשבוניות מתיבה אחת. מחזיר [מספר מסמכים חדשים, שגיאה, האם נשארו עוד]. */
function mail_sync(int $aid): array {
  $pdo = db(); $q = $pdo->prepare('SELECT * FROM mail_accounts WHERE id = ?'); $q->execute([$aid]); $a = $q->fetch(); if (!$a) return [0, 'התיבה לא נמצאה.', false];
  if (!bulk_lock('mailsync' . $aid)) return [0, 'שאיבה אחרת רצה עכשיו.', false];
  @set_time_limit(120); $t0 = time(); $rules = mail_rules(); $new = 0; $err = ''; $im = null; $maxUid = (int)$a['last_uid']; $more = false; $sx = 0; $so = 0; $au = 0; $total = 0;
  try {
    [$host, $port, $tls] = mail_host(); $im = new MiniImap($host, $port, $tls);
    if (!$im->login((string)$a['email'], mail_pass($a))) throw new RuntimeException('ההתחברות נכשלה. בדוק שסיסמת האפליקציה נכונה ושיש אימות דו-שלבי בחשבון גוגל.');
    if (!$im->select((string)$a['folder'])) throw new RuntimeException('התיקייה "' . $a['folder'] . '" לא נמצאה.');
    $uids = (int)$a['last_uid'] > 0 ? array_values(array_filter($im->search('UID ' . ((int)$a['last_uid'] + 1) . ':*'), fn($u) => $u > (int)$a['last_uid'])) : $im->search('SINCE ' . date('d-M-Y', strtotime($rules['since'])));
    sort($uids); $total = count($uids); $more = $total > MAIL_PER_RUN; $uids = array_slice($uids, 0, MAIL_PER_RUN);
    $ins = $pdo->prepare('INSERT IGNORE INTO mail_docs (account_id, uid, idx, msg_date, from_name, from_email, subject, orig_name, stored, mime, size, status, reason, src_url, amount, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($uids as $k => $uid) {
      if (time() - $t0 > 70) { $more = true; break; }
      $maxUid = max($maxUid, $uid); $sz = $im->size($uid); if ($sz <= 0 || $sz > MAIL_MAX_MSG) continue;
      $raw = $im->fetch($uid); if ($raw === null) continue; [$h, $body] = mail_split($raw);
      $ts = strtotime((string)($h['date'] ?? '')); if ($ts && $ts < strtotime($rules['since'])) continue;   // לפני תאריך ההתחלה
      $from = mail_hdr_decode((string)($h['from'] ?? '')); $fe = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : trim($from); $fn = trim(preg_replace('/<[^>]*>/', '', $from) ?? '', " \"'");
      $md = $ts ? date('Y-m-d H:i:s', $ts) : now(); $subj = mb_substr(mail_hdr_decode((string)($h['subject'] ?? '')), 0, 300);
      $atts = mail_atts($h, $body); $bd = mail_bodies($h, $body); $btxt = $subj . "\n" . $bd['text'];
      // מסמכים לבדיקה: קבצים מצורפים, ואם אין, קבצים מקישורים
      $docs = []; foreach ($atts as $i => [$nm, $mime, $data]) $docs[] = ['i' => min($i, 90), 'nm' => $nm, 'mime' => $mime, 'data' => $data, 'url' => ''];
      $bodyDoc = mail_is_doc($btxt, $rules); $linkFail = '';
      if (!$docs && $bodyDoc) {
        $cands = array_values(array_filter(mail_pick_links($bd['links'], $rules, 3), fn($u) => mail_url_ok($u, $ipx)));   // רק כתובות ציבוריות ובטוחות
        foreach ($cands as $j => $u) { $f = mail_follow($u, $rules); if ($f) { $docs[] = ['i' => 100 + $j, 'nm' => 'חשבונית מקישור.' . ($f[1] === 'application/pdf' ? 'pdf' : 'jpg'), 'mime' => $f[1], 'data' => $f[0], 'url' => $u]; break; } }
        if (!$docs && $cands) $linkFail = $cands[0];
      }
      if (!$docs && $linkFail === '') { $so++; continue; }   // אין מסמך ואין קישור: לא חשבונית שאפשר לקחת
      if ($linkFail !== '') {   // קישור שלא הצלחנו להוריד: לבירור ידני
        $hit = mail_names_scan($btxt, $rules); if ($hit['excl'] && !$hit['ours'] && !$hit['review']) { $sx++; continue; }
        $ins->execute([$aid, $uid, 100, $md, mb_substr($fn, 0, 200), mb_substr($fe, 0, 200), $subj, 'קישור לחשבונית', '', '', 0, 'check', 'קישור שלא הצלחנו להוריד אוטומטית: לפתוח ולהוריד ידנית', $linkFail, null, now()]); if ($ins->rowCount()) $new++; continue;
      }
      foreach ($docs as $dc) {
        $viaPhp = false; $text = $dc['mime'] === 'application/pdf' ? pdf_text($dc['data'], $viaPhp) : ''; $hasText = mb_strlen(trim($text)) > 30;
        if ($dc['url'] === '' && !$bodyDoc && !mail_is_doc($dc['nm'] . ' ' . $text, $rules, $viaPhp)) { $so++; continue; }   // קובץ מצורף שאינו חשבונית (לפי נושא/שם קובץ/תוכן)
        $hit = mail_names_scan($hasText ? $text : $btxt, $rules, $hasText && $viaPhp); [$st, $why] = mail_decide($hit, $hasText);
        if ($st === 'skipped') { $sx++; continue; }
        $amt = $hasText ? mail_amount($text) : null;
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$dc['mime']]; $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (file_put_contents(bdoc_dir() . '/' . $stored, $dc['data'], LOCK_EX) === false) continue; @chmod(bdoc_dir() . '/' . $stored, 0600);
        $ins->execute([$aid, $uid, $dc['i'], $md, mb_substr($fn, 0, 200), mb_substr($fe, 0, 200), $subj, mb_substr(preg_replace('/[\r\n\/\\\\]+/', ' ', $dc['nm']) ?? '', 0, 200), $stored, $dc['mime'], strlen($dc['data']), $st, $why, mb_substr($dc['url'], 0, 600), $amt, now()]);
        if ($ins->rowCount() < 1) { @unlink(bdoc_dir() . '/' . $stored); continue; } $new++; $id = (int)$pdo->lastInsertId();
        if ($st === 'new' && $amt !== null && ($tx = mail_unique_tx($amt, $md)) !== null) {   // על שם שבילי יחד וסכום תואם לתנועה אחת בלבד: משייכים
          $rq = $pdo->prepare('SELECT * FROM mail_docs WHERE id = ?'); $rq->execute([$id]); $row = $rq->fetch(); if ($row) { mail_attach($row, $tx, 'שיוך אוטומטי (ממייל)'); $au++; }
        }
      }
    }
  } catch (Throwable $t) { $err = mb_substr($t->getMessage(), 0, 240); }
  if ($im) $im->close();
  $pdo->prepare('UPDATE mail_accounts SET last_uid = ?, last_run = ?, last_err = ?, skip_excl = skip_excl + ?, skip_other = skip_other + ?, auto_n = auto_n + ? WHERE id = ?')->execute([$err === '' ? $maxUid : (int)$a['last_uid'], now(), $err, $sx, $so, $au, $aid]);
  return [$new, $err, $more && $err === ''];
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
  $rows = $q->fetchAll();
  if (($d['amount'] ?? null) !== null) { $qa = db()->prepare('SELECT id, tx_date, name, descr, amount FROM budget_tx WHERE is_income = 0 AND has_invoice = 0 AND doc_na = 0 AND ABS(ABS(amount) - ?) < 0.005 AND tx_date BETWEEN ? AND ? LIMIT 30'); $qa->execute([(float)$d['amount'], $from, $to]); $seen = array_column($rows, 'id'); foreach ($qa->fetchAll() as $x) if (!in_array($x['id'], $seen)) $rows[] = $x; }   // התאמת סכום לא נחתכת במגבלת השורות
  foreach ($rows as $r) {
    $t = mb_strtolower($r['name'] . ' ' . $r['descr']); $s = 0; foreach ($tok as $w) if (mb_strpos($t, $w) !== false) $s += 10;
    if (($d['amount'] ?? null) !== null && abs(abs((float)$r['amount']) - (float)$d['amount']) < 0.005) $s += 50;   // סכום זהה
    if ($s > 0) { $s += max(0, 5 - (int)(abs(strtotime((string)$r['tx_date']) - strtotime($day)) / 86400 / 10)); $sc[] = [$s, $r]; }
  }
  usort($sc, fn($a, $b) => $b[0] <=> $a[0]); return array_map(fn($x) => $x[1], array_slice($sc, 0, $limit));
}
function mail_new_count(): int { if (!mail_ready()) return 0; try { return (int)db()->query("SELECT COUNT(*) FROM mail_docs WHERE status IN ('new','check')")->fetchColumn(); } catch (Throwable $t) { return 0; } }
