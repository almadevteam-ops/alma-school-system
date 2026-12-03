<?php
declare(strict_types=1);
// נדרים פלוס: קריאה בלבד מ-API הניהול (Manage3). מפתח ה-API נשמר מוצפן בהגדרות ולא נרשם ביומנים.
const NEDARIM_BASE = 'https://matara.pro/nedarimplus/Reports/';
function nedarim_url(string $page = 'Manage3'): string { $u = (string)cfg('nedarim_url', ''); return str_starts_with($u, 'http://127.0.0.1') ? $u : NEDARIM_BASE . $page . '.aspx'; }   // כתובת מקומית רק לבדיקות
function nedarim_mosad(): string { return trim(setting_get('nedarim_mosad', '')); }
function nedarim_key(): string { $v = setting_get('nedarim_key', ''); return $v === '' ? '' : (string)(dec_text($v, 'nedarim.key') ?? ''); }
function nedarim_ready(): bool { return nedarim_mosad() !== '' && nedarim_key() !== ''; }
function nedarim_save(string $mosad, string $key, string $by): ?string {
  $mosad = trim($mosad); $key = trim($key);
  if (!preg_match('/^\d{5,9}$/', $mosad)) return 'מספר המוסד צריך להיות ספרות בלבד (7 ספרות).';
  if ($key !== '' && !preg_match('/^npk_[A-Za-z0-9_\-]{8,200}$/', $key)) return 'המפתח צריך להתחיל ב-npk_ ולהכיל אותיות ומספרים בלבד.';
  setting_set('nedarim_mosad', $mosad, $by);
  if ($key !== '') setting_set('nedarim_key', enc_text($key, 'nedarim.key'), $by);
  return null;
}
/** קריאה לפעולה ב-Manage3. מחזיר [ok, data|null, הודעה]. */
function nedarim_call(string $action, array $params = [], string $page = 'Manage3', bool $get = false): array {
  if (!nedarim_ready()) return [false, null, 'לא הוגדרו מספר מוסד ומפתח API.'];
  $post = http_build_query(['Action' => $action, 'MosadId' => nedarim_mosad(), 'ApiPassword' => nedarim_key()] + $params, '', '&', PHP_QUERY_RFC3986);
  $ch = curl_init($get ? nedarim_url($page) . '?' . $post : nedarim_url($page));   // רוב כרטיסי המס"ב קוראים מה-Query String בלבד
  curl_setopt_array($ch, [CURLOPT_POST => !$get, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded']] + ($get ? [CURLOPT_HTTPGET => true] : []));
  if (!$get) curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
  $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_error($ch); curl_close($ch);
  if ($res === false) return [false, null, 'אין חיבור לנדרים פלוס: ' . mb_substr($er, 0, 120)];
  $j = json_decode(ltrim((string)$res, "\xEF\xBB\xBF"), true);
  if (!is_array($j)) return [false, null, 'תשובה לא צפויה (קוד ' . $code . '): ' . mb_substr(trim(strip_tags((string)$res)), 0, 160)];
  $st = (string)($j['Result'] ?? $j['Status'] ?? '');
  if ($st === 'Error') return [false, $j, (string)($j['Message'] ?? 'שגיאה')];
  return [true, $j, ''];
}
/** שורות הרשימה מתוך תשובת GetHistoryJson (מערך ישיר או בתוך מפתח). */
function nedarim_rows(array $j): array {
  if (array_is_list($j)) return $j;
  foreach (['data', 'Data', 'Rows', 'Items', 'List'] as $k) if (isset($j[$k]) && is_array($j[$k])) return $j[$k];
  return [];
}
function nedarim_time(string $s): ?string {
  if (preg_match('~(\d{1,2})/(\d{1,2})/(\d{4})(?:\s+(\d{1,2}):(\d{2}))?~', $s, $m)) return sprintf('%04d-%02d-%02d %02d:%02d:00', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0);
  $t = strtotime($s); return $t ? date('Y-m-d H:i:s', $t) : null;
}
/** כמה שניות עברו מאז ערך הזמן ששמור בהגדרה (לחסימת משיכות חוזרות: נדרים פלוס מגבילים ל-20 בשעה). */
function nedarim_ago(string $setting): int { $v = setting_get($setting, ''); return $v === '' ? 99999 : max(0, time() - (int)strtotime($v)); }
const NEDARIM_PULL_GAP = 120;
/** משיכת היסטוריית עסקאות רק מתאריך זה והלאה (תחילת שנת הלימודים). */
const NEDARIM_FROM = '2026-09-01';
/** משיכת עסקאות חדשות (עד $pages עמודים של 500). מחזיר [חדשות, סה"כ שנקראו, הודעה]. */
function nedarim_pull(int $pages = 4, bool $rescan = false): array {
  $pdo = db(); $stored = (int)setting_get('nedarim_last_tid', '0'); $last = $rescan ? 0 : $stored; $new = 0; $seen = 0; $rc = nedarim_has_rc(); $idx = $rc ? income_index() : [];
  $ins = $pdo->prepare('INSERT IGNORE INTO nedarim_tx (tid,tx_time,client_name,phone,zeout_enc,amount,currency,keva_id,tx_type,last4,comments,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
  $rcUp = $rc ? $pdo->prepare('UPDATE nedarim_tx SET kabala_id = ?, invoice_uuid = ?, family_id = COALESCE(family_id, ?) WHERE tid = ?') : null;
  $kfam = $rc ? $pdo->prepare("SELECT family_id FROM nedarim_keva WHERE kind = 'card' AND keva_id = ?") : null;
  for ($p = 0; $p < $pages; $p++) {
    [$ok, $j, $msg] = nedarim_call('GetHistoryJson', ['LastId' => $last > 0 ? (string)$last : '', 'MaxId' => '500']);
    if (!$ok) return [$new, $seen, $msg];
    $rows = nedarim_rows((array)$j); if (!$rows) break;
    foreach ($rows as $r) {
      $tid = (int)($r['TransactionId'] ?? 0); if ($tid <= 0) continue; $seen++; if ($tid > $last) $last = $tid;
      $z = trim((string)($r['Zeout'] ?? '')); $tt = nedarim_time((string)($r['TransactionTime'] ?? ''));
      if ($tt !== null && $tt !== '' && substr((string)$tt, 0, 10) < NEDARIM_FROM) continue;   // לפני תחילת השנה: לא נשמר
      $ins->execute([$tid, $tt, mb_substr(trim((string)($r['ClientName'] ?? '')), 0, 150), mb_substr(trim((string)($r['Phone'] ?? '')), 0, 40), $z !== '' ? enc_text($z, 'nedarim.zeout') : null,
        (float)($r['Amount'] ?? 0), (int)($r['Currency'] ?? 1), ($r['KevaId'] ?? '') !== '' ? (int)$r['KevaId'] : null, mb_substr((string)($r['TransactionType'] ?? ''), 0, 40), mb_substr((string)($r['LastNum'] ?? ''), 0, 8), mb_substr(trim((string)($r['Comments'] ?? '')), 0, 300), now()]);
      $new += $ins->rowCount();
      if ($rc) {   // מספר קבלה, מזהה מסמך ושיוך לתיק (לפי הוראת הקבע, ובהיעדרה לפי ת"ז/טלפון/שם)
        $kab = preg_replace('/\D/', '', strip_tags((string)($r['KabalaId'] ?? ''))); $uu = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($r['InvoiceData2'] ?? '')); $fam = null;
        if (($r['KevaId'] ?? '') !== '') { $kfam->execute([(int)$r['KevaId']]); $f0 = $kfam->fetchColumn(); if ($f0) $fam = (int)$f0; }
        if ($fam === null && $new >= 0) { $m = income_match(['donor' => trim((string)($r['ClientName'] ?? '')), 'note' => '', 'idn' => preg_replace('/\D/', '', $z), 'phone' => trim((string)($r['Phone'] ?? '')), 'email' => ''], $idx); if (count($m) === 1) $fam = (int)$m[0]; }
        $rcUp->execute([mb_substr($kab, 0, 20), mb_substr($uu, 0, 64), $fam, $tid]);
      }
    }
    if (!$rescan || $last > $stored) setting_set('nedarim_last_tid', (string)$last, 'system');
    if (count($rows) < 500) break;
  }
  setting_set('nedarim_last_pull', now(), 'system');
  return [$new, $seen, ''];
}
function nedarim_has_rc(): bool { static $v = null; if ($v === null) { try { $v = (bool)db()->query("SHOW COLUMNS FROM nedarim_tx LIKE 'kabala_id'")->fetch(); } catch (Throwable $t) { $v = false; } } return $v; }

/** משיכת חיובי הוראות הקבע הבנקאיות (מס"ב) מתחילת השנה, ושיוכם לתיק לפי ההוראה. מחזיר [חדשים, הודעה]. */
function nedarim_pull_masav(): array {
  $pdo = db(); try { $pdo->query('SELECT 1 FROM nedarim_masav_tx LIMIT 1'); } catch (Throwable $t) { return [0, '']; }
  [$ok, $j, $msg] = nedarim_call('GetMasavHistoryNew', ['From' => date('d/m/Y', strtotime(NEDARIM_FROM)), 'To' => date('d/m/Y')], 'Masav3', true);
  if (!$ok) return [0, $msg];
  $kfam = $pdo->prepare("SELECT family_id FROM nedarim_keva WHERE kind = 'bank' AND keva_id = ?");
  $up = $pdo->prepare('INSERT INTO nedarim_masav_tx (hid,keva_id,client_name,tx_date,amount,tx_type,family_id,created_at) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE keva_id=VALUES(keva_id), client_name=VALUES(client_name), tx_date=VALUES(tx_date), amount=VALUES(amount), tx_type=VALUES(tx_type), family_id=COALESCE(nedarim_masav_tx.family_id, VALUES(family_id))');
  $n = 0; $txt = fn($v, int $l) => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $l);
  foreach (nedarim_rows((array)$j) as $r) {
    $hid = (string)($r['DT_RowId'] ?? ''); if (!ctype_digit($hid) || (int)$hid <= 0) continue;   // רק שורות היסטוריה אמיתיות (לא קבצי שידור ממתינים)
    $kid = (int)($r['2'] ?? 0); $fam = null; if ($kid > 0) { $kfam->execute([$kid]); $f0 = $kfam->fetchColumn(); if ($f0) $fam = (int)$f0; }
    $d = nedarim_time((string)($r['4'] ?? '')); $up->execute([(int)$hid, $kid > 0 ? $kid : null, $txt($r['3'] ?? '', 150), $d ? substr($d, 0, 10) : null, (float)preg_replace('/[^\d.\-]/', '', (string)($r['5'] ?? '0')), $txt($r['6'] ?? '', 60), $fam, now()]); $n++;
  }
  return [$n, ''];
}

/** קישור לצפייה בקבלה. $kind: card (מזהה עסקה) | bank (מזהה שורת חיוב). מחזיר [קישור|null, הודעת שגיאה]. */
function nedarim_receipt_link(string $kind, int $id): array {
  $pdo = db();
  if ($kind === 'card') {
    $q = $pdo->prepare('SELECT kabala_id, invoice_uuid FROM nedarim_tx WHERE tid = ?'); $q->execute([$id]); $r = $q->fetch();
    if (!$r) return [null, 'העסקה לא נמצאה.'];
    if ($r['invoice_uuid'] !== '') return ['https://files.ezcount.co.il/front/documents/get/' . rawurlencode((string)$r['invoice_uuid']), ''];
    if ($r['kabala_id'] === '' || $r['kabala_id'] === '0') return [null, 'לא הופקה קבלה לעסקה הזו.'];
    [$ok, $j, $m] = nedarim_call('ShowInvoice', ['TransactionId' => (string)$id], 'Tamal3', true);
  } else {
    $q = $pdo->prepare('SELECT hid FROM nedarim_masav_tx WHERE hid = ?'); $q->execute([$id]); if (!$q->fetch()) return [null, 'החיוב לא נמצא.'];
    [$ok, $j, $m] = nedarim_call('ShowInvoice', ['MasavTransactionId' => (string)$id], 'Tamal3', true);
  }
  if (!$ok) return [null, $m !== '' ? $m : 'נדרים פלוס לא החזירה קישור לקבלה.'];
  $l = trim((string)($j['Message'] ?? ''));
  $h = strtolower((string)parse_url($l, PHP_URL_HOST));
  $local = str_starts_with((string)cfg('nedarim_url', ''), 'http://127.0.0.1') && str_starts_with($l, 'http://127.0.0.1');   // בדיקות מקומיות בלבד
  if (!$local && (!preg_match('~^https://~i', $l) || !$h || !preg_match('~(^|\.)(ezcount\.co\.il|matara\.pro)$~', $h))) return [null, $l !== '' ? mb_substr(strip_tags($l), 0, 160) : 'לא התקבל קישור לקבלה.'];
  return [$l, ''];
}
/** מוריד את קובץ ה-PDF של הקבלה מהקישור (עד 8MB). מחזיר [תוכן|null, הודעת שגיאה]. */
function nedarim_receipt_pdf(string $link): array {
  $ch = curl_init($link); $buf = ''; $max = 8 * 1024 * 1024;
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_USERAGENT => 'AlmaSchool/1.0',
    CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, $max) { $buf .= $d; return strlen($buf) > $max ? 0 : strlen($d); }]);
  curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_error($ch); curl_close($ch);
  if ($code !== 200 || $buf === '') return [null, 'הקבלה לא הורדה' . ($er !== '' ? ' (' . mb_substr($er, 0, 80) . ')' : ' (קוד ' . $code . ')') . '.'];
  if (strncmp($buf, '%PDF', 4) !== 0) return [null, 'הקישור לא החזיר קובץ PDF.'];
  return [$buf, ''];
}
/** הקבלות והתשלומים של תיק, מהחדש לישן (אשראי ומס"ב). */
function nedarim_family_receipts(int $fid): array {
  $o = [];
  try {
    $q = db()->prepare("SELECT tid, tx_time, amount, tx_type, last4, kabala_id, invoice_uuid, keva_id FROM nedarim_tx WHERE family_id = ? AND amount <> 0 AND (tx_time >= '" . NEDARIM_FROM . "' OR tx_time IS NULL)"); $q->execute([$fid]);
    foreach ($q->fetchAll() as $r) $o[] = ['k' => 'card', 'id' => (int)$r['tid'], 't' => (string)$r['tx_time'], 'amt' => (float)$r['amount'], 'type' => $r['keva_id'] ? 'הוראת קבע באשראי' : 'אשראי', 'last4' => (string)$r['last4'], 'rc' => ($r['kabala_id'] !== '' && $r['kabala_id'] !== '0') || $r['invoice_uuid'] !== '' ? ($r['kabala_id'] !== '' ? (string)$r['kabala_id'] : '✓') : ''];
    $q = db()->prepare('SELECT hid, tx_date, amount, tx_type FROM nedarim_masav_tx WHERE family_id = ?'); $q->execute([$fid]);
    foreach ($q->fetchAll() as $r) $o[] = ['k' => 'bank', 'id' => (int)$r['hid'], 't' => (string)$r['tx_date'], 'amt' => (float)$r['amount'], 'type' => 'הוראת קבע בנקאית' . ($r['tx_type'] !== '' ? ' · ' . $r['tx_type'] : ''), 'last4' => '', 'rc' => '?'];
  } catch (Throwable $t) { return []; }
  usort($o, fn($a, $b) => strcmp($b['t'], $a['t']) ?: $b['id'] <=> $a['id']);
  return $o;
}

/** משיכת הוראות הקבע (אשראי ובנקאית) ושיוך אוטומטי לתיק משפחה כשיש התאמה חד-משמעית (ת"ז/טלפון/מייל + שם). קישור שנקבע ידנית לא נדרס. */
function nedarim_pull_keva(): array {
  $pdo = db(); $n = 0; $linked = 0; $idx = income_index(); $errs = [];
  $get = $pdo->prepare('SELECT family_id, link_by FROM nedarim_keva WHERE kind = ? AND keva_id = ?');
  $up = $pdo->prepare('INSERT INTO nedarim_keva (kind,keva_id,client_name,phone,mail,zeout_enc,amount,next_date,last4,bank_info,active,err_text,family_id,link_by,pulled_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE client_name=VALUES(client_name), phone=VALUES(phone), mail=VALUES(mail), zeout_enc=VALUES(zeout_enc), amount=VALUES(amount), next_date=VALUES(next_date), last4=VALUES(last4), bank_info=VALUES(bank_info), active=VALUES(active), err_text=VALUES(err_text), family_id=VALUES(family_id), link_by=VALUES(link_by), pulled_at=VALUES(pulled_at)');
  $txt = fn($v, int $l) => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$v))), 0, $l);
  foreach (['card' => ['GetKevaNew', 'Manage3', false], 'bank' => ['GetMasavKevaNew', 'Masav3', true]] as $kind => [$act, $page, $isGet]) {
    [$ok, $j, $msg] = nedarim_call($act, [], $page, $isGet);
    if (!$ok) { $errs[] = ($kind === 'card' ? 'אשראי' : 'בנקאית') . ': ' . $msg; continue; }
    $rows0 = nedarim_rows((array)$j); if ($rows0) setting_set('nedarim_keys_' . $kind, implode(',', array_slice(array_keys((array)$rows0[0]), 0, 40)), 'system');
    $seen = [];
    foreach ($rows0 as $r) {
      $kid = (int)($r['DT_RowId'] ?? $r['KevaId'] ?? $r['ID'] ?? 0); if ($kid <= 0) continue;
      if ($kind === 'bank' && (string)($r['IsActive'] ?? '1') === '0') continue;                       // רק הוראות פעילות
      if (isset($r['KevaStatus']) && (string)$r['KevaStatus'] !== '1') continue;
      $seen[] = $kid;
      $name = $txt($r['2'] ?? $r['ClientName'] ?? '', 150); $phone = $txt($r['Phone'] ?? '', 80); $mail = $txt($r['Mail'] ?? '', 150); $z = trim((string)($r['Zeout'] ?? ''));
      $amt = (float)preg_replace('/[^\d.]/', '', (string)($kind === 'card' ? ($r['4'] ?? $r['Amount'] ?? '0') : ($r['6'] ?? $r['Amount'] ?? '0')));
      $next = $txt($kind === 'card' ? ($r['9'] ?? $r['NextDate'] ?? '') : ($r['4'] ?? ''), 20);
      $act1 = 1;
      $get->execute([$kind, $kid]); $ex = $get->fetch(); $fam = $ex && $ex['family_id'] !== null ? (int)$ex['family_id'] : null; $by = $ex ? (string)$ex['link_by'] : '';
      if ($fam === null && $by !== 'none') {
        $m = income_match(['donor' => $name, 'note' => '', 'idn' => preg_replace('/\D/', '', $z), 'phone' => $phone, 'email' => strtolower($mail)], $idx);
        if (count($m) === 1) { $fam = (int)$m[0]; $by = 'auto'; $linked++; }
      }
      $up->execute([$kind, $kid, $name, $phone, $mail, $z !== '' ? enc_text($z, 'nedarim.zeout') : null, $amt, $next, $kind === 'card' ? $txt($r['11'] ?? $r['LastNum'] ?? '', 8) : '', $kind === 'bank' ? $txt($r['3'] ?? '', 160) : '', $act1, $kind === 'card' ? $txt($r['10'] ?? $r['ErrorText'] ?? '', 200) : '', $fam, $by, now()]);
      $n++;
    }
    // הוראה ששמורה אצלנו ואינה עוד ברשימת הפעילות בנדרים פלוס (הוקפאה/נמחקה/הסתיימה) מסומנת כלא פעילה
    if ($seen) { $in = implode(',', array_map('intval', $seen)); $pdo->exec("UPDATE nedarim_keva SET active = 0 WHERE kind = " . $pdo->quote($kind) . " AND keva_id NOT IN ($in)"); }
    elseif ($rows0 === []) $pdo->exec("UPDATE nedarim_keva SET active = 0 WHERE kind = " . $pdo->quote($kind));
  }
  setting_set('nedarim_last_keva', now(), 'system');
  return [$n, $linked, implode(' · ', $errs)];
}
/** סכום חודשי נדרש לתיק (אחרי הנחות), לפי חישוב הגבייה. */
function nedarim_family_monthly(int $fid): float { $d = collection_data([$fid]); return (float)($d[$fid]['monthly'] ?? 0); }
/** שליחת עדכון סכום להוראת קבע אחת בנדרים פלוס (עדכון חלקי: רק הסכום), ואימות בקריאה חוזרת. $kind: card | bank. מחזיר [הצלחה, הודעה]. */
function nedarim_push_amount(string $kind, int $kevaId, float $amount, string $by): array {
  $pdo = db(); $amount = round($amount, 2); $kind = $kind === 'bank' ? 'bank' : 'card';
  $k = $pdo->prepare('SELECT * FROM nedarim_keva WHERE kind = ? AND keva_id = ?'); $k->execute([$kind, $kevaId]); $row = $k->fetch();
  $log = fn(bool $ok, string $m) => $pdo->prepare('INSERT INTO nedarim_push_log (kind,keva_id,family_id,old_amount,new_amount,ok,message,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$kind, $kevaId, $row['family_id'] ?? null, $row['amount'] ?? null, $amount, $ok ? 1 : 0, mb_substr($m, 0, 250), mb_substr($by, 0, 100), now()]);
  if (!$row) return [false, 'ההוראה לא נמצאה אצלנו. יש למשוך הוראות קבע מחדש.'];
  if ($amount <= 0 || $amount > 20000) { $log(false, 'סכום לא סביר'); return [false, 'הסכום לא סביר.']; }
  if (!bulk_lock('ned_' . $kind . $kevaId)) return [false, 'עדכון להוראה הזו מתבצע כרגע אצל מישהי אחרת. נסי שוב בעוד רגע.'];
  // לפני שליחה: קוראים את הסכום העדכני בנדרים פלוס. אם מישהי שינתה אותו בינתיים (גם בממשק שלהם), לא דורסים בעיוורון.
  [$pok, $pj] = $kind === 'card' ? nedarim_call('GetKevaId', ['KevaId' => (string)$kevaId]) : nedarim_call('GetMasavId', ['MasavId' => (string)$kevaId], 'Masav3', true);
  $pk = $kind === 'card' ? 'KevaAmount' : 'Amount';
  if ($pok && is_array($pj) && isset($pj[$pk])) {
    $liveAmt = (float)preg_replace('/[^\d.]/', '', (string)$pj[$pk]);
    if (abs($liveAmt - (float)$row['amount']) > 0.004) {
      $pdo->prepare('UPDATE nedarim_keva SET amount = ? WHERE kind = ? AND keva_id = ?')->execute([$liveAmt, $kind, $kevaId]);
      $log(false, "הסכום בנדרים השתנה בינתיים: $liveAmt במקום " . $row['amount']);
      return [false, 'הסכום בנדרים פלוס השתנה בינתיים: עכשיו ' . money($liveAmt) . ' ולא ' . money($row['amount']) . ' כפי שהוצג. הנתון עודכן אצלנו. נא לבדוק ולנסות שוב אם צריך.'];
    }
    if (abs($liveAmt - $amount) <= 0.004) { $log(true, 'כבר מעודכן'); return [true, 'הסכום כבר מעודכן בנדרים פלוס.']; }
  }
  $amt = number_format($amount, 2, '.', ''); $aj = (string)round(microtime(true) * 1000);
  if ($kind === 'card') { [$ok, $j, $m] = nedarim_call('UpdateKevaNew', ['KevaId' => (string)$kevaId, 'Amount' => $amt, 'AjaxId' => $aj]); $vr = $ok ? nedarim_call('GetKevaId', ['KevaId' => (string)$kevaId]) : null; $key = 'KevaAmount'; }
  else { [$ok, $j, $m] = nedarim_call('EditMasavKeva', ['MasavId' => (string)$kevaId, 'Amount' => $amt, 'AjaxId' => $aj], 'Masav3'); $vr = $ok ? nedarim_call('GetMasavId', ['MasavId' => (string)$kevaId], 'Masav3', true) : null; $key = 'Amount'; }
  if (!$ok) { $log(false, $m); return [false, 'נדרים פלוס דחה את העדכון: ' . $m]; }
  $now = $vr && $vr[0] && isset($vr[1][$key]) ? (float)preg_replace('/[^\d.]/', '', (string)$vr[1][$key]) : null;
  if ($now !== null && abs($now - $amount) > 0.004) { $log(false, "אימות נכשל: בנדרים פלוס $now"); return [false, "העדכון נשלח אבל באימות הסכום בנדרים פלוס הוא $now ולא $amount. יש לבדוק בממשק של נדרים פלוס."]; }
  $pdo->prepare('UPDATE nedarim_keva SET amount = ? WHERE kind = ? AND keva_id = ?')->execute([$amount, $kind, $kevaId]);
  $log(true, $now === null ? 'נשלח (לא אומת)' : 'נשלח ואומת');
  return [true, $now === null ? 'העדכון נשלח (לא הצלחנו לאמת בקריאה חוזרת).' : 'הסכום עודכן בנדרים פלוס ואומת.'];
}
/** הוראות הקבע המשויכות לתיק (מערך שורות, ריק אם אין או שהטבלה עדיין לא קיימת). */
function nedarim_links(array $fids): array {
  if (!$fids) return [];
  try { $in = implode(',', array_map('intval', $fids)); $o = [];
    foreach (db()->query("SELECT * FROM nedarim_keva WHERE family_id IN ($in) AND active = 1 ORDER BY kind, keva_id")->fetchAll() as $r) $o[(int)$r['family_id']][] = $r;
    return $o; } catch (Throwable $t) { return []; }
}

const NEDARIM_BANK_DAYS = [1, 5, 10, 15, 20, 25, 28];
/** פרטי משלם מתוך התלמידות בתיק: ['f' => [שם, ת"ז, טלפון, מייל], 'm' => ...]. */
function nedarim_payers(int $fid): array {
  $o = [];
  $st = db()->prepare('SELECT f_name, f_id, f_phone, m_name, m_id, m_phone, email FROM students WHERE archived_at IS NULL AND family_id = ?'); $st->execute([$fid]);
  foreach ($st->fetchAll() as $r) foreach (['f' => 'אבא', 'm' => 'אמא'] as $k => $lab) {
    if (isset($o[$k]) || trim((string)$r[$k . '_name']) === '') continue;
    $o[$k] = ['label' => $lab, 'name' => trim((string)$r[$k . '_name']), 'id' => norm_id((string)$r[$k . '_id']), 'phone' => preg_replace('/\D/', '', (string)$r[$k . '_phone']), 'mail' => trim((string)$r['email'])];
  }
  return $o;
}
/**
 * הקמת הוראת קבע בנקאית (מס"ב) בנדרים פלוס. פרטי הבנק עוברים ישירות ואינם נשמרים אצלנו.
 * $d: name, zeout, phone, mail, bank, agency, account, day, amount, tashlumim, status (1 חתימה דיגיטלית | 2 טופס פיזי חתום | 3 אושר בבנק), sign (בינארי של תמונת חתימה, ל-1).
 * מחזיר [הצלחה, הודעה, masavId].
 */
function nedarim_create_bank(int $fid, array $d, string $by): array {
  $name = mb_substr(trim((string)$d['name']), 0, 50); $z = preg_replace('/\D/', '', (string)$d['zeout']); $z = $z !== '' ? str_pad($z, 9, '0', STR_PAD_LEFT) : '';
  $ph = preg_replace('/\D/', '', (string)$d['phone']); $bank = preg_replace('/\D/', '', (string)$d['bank']); $br = preg_replace('/\D/', '', (string)$d['agency']); $acc = preg_replace('/\D/', '', (string)$d['account']);
  $day = (int)$d['day']; $amt = round((float)$d['amount'], 2); $st = (int)$d['status']; $tash = trim((string)($d['tashlumim'] ?? ''));
  if ($name === '') return [false, 'חסר שם המשלם.', 0];
  if (!valid_il_id($z)) return [false, 'מספר הזהות לא תקין.', 0];
  if (!preg_match('/^\d{1,2}$/', $bank) || !preg_match('/^\d{3}$/', $br) || !preg_match('/^\d{4,9}$/', $acc)) return [false, 'פרטי הבנק לא תקינים: בנק עד 2 ספרות, סניף 3 ספרות, חשבון 4 עד 9 ספרות.', 0];
  if (!in_array($day, NEDARIM_BANK_DAYS, true)) return [false, 'יום גבייה חייב להיות אחד מ: ' . implode(', ', NEDARIM_BANK_DAYS) . '.', 0];
  if ($amt <= 0 || $amt > 20000) return [false, 'הסכום לא סביר.', 0];
  if (!in_array($st, [1, 2, 3], true)) return [false, 'יש לבחור סטטוס טופס.', 0];
  if ($tash !== '' && !preg_match('/^\d{1,3}$/', $tash)) return [false, 'מספר החיובים לא תקין (להשאיר ריק לחיוב ללא הגבלה).', 0];
  $p = ['ClientName' => $name, 'ClientZeout' => $z, 'ClientPhone' => substr($ph, 0, 10), 'ClientMail' => mb_substr(trim((string)$d['mail']), 0, 100), 'Bank' => $bank, 'Agency' => $br, 'Account' => $acc, 'NextDate' => (string)$day,
    'Amount' => number_format($amt, 2, '.', ''), 'Tashlumim' => $tash, 'Status' => (string)$st, 'Groupe' => 'שכר לימוד', 'Comments' => 'תיק ' . $fid, 'AjaxId' => (string)round(microtime(true) * 1000)];
  if ($st === 1) { if (!isset($d['sign']) || $d['sign'] === '' ) return [false, 'בחתימה דיגיטלית יש להעלות תמונת חתימה.', 0]; $p['SignImage'] = base64_encode((string)$d['sign']); }
  [$ok, $j, $m] = nedarim_call('NewMasavKeva', $p, 'Masav3');
  if (!$ok) return [false, 'נדרים פלוס דחה את ההקמה: ' . $m, 0];
  $id = (int)($j['ID'] ?? 0); $fax = trim((string)($j['FaxTo'] ?? ''));
  if ($id > 0) db()->prepare("INSERT INTO nedarim_keva (kind,keva_id,client_name,phone,mail,amount,next_date,bank_info,active,family_id,link_by,pulled_at) VALUES ('bank',?,?,?,?,?,?,?,1,?,'manual',?) ON DUPLICATE KEY UPDATE family_id=VALUES(family_id), link_by='manual'")
    ->execute([$id, $name, $ph, mb_substr((string)$d['mail'], 0, 150), $amt, (string)$day, mb_substr($bank . '-' . $br . '-' . substr($acc, 0, -3) . '***', 0, 160), $fid, now()]);
  $msg = 'ההוראה הוקמה בנדרים פלוס' . ($id ? " (מספר $id)" : '') . '.' . ($st === 1 ? ' נדרים פלוס שלחו למייל טופס הרשאה חתום, שיש לפקס לסניף הבנק' . ($fax !== '' ? " (פקס: $fax)" : '') . '.' : '');
  return [true, $msg, $id];
}

// ---- צ'קים: רישום ההכנסה בנדרים פלוס והפקת קבלה (נדרים פלוס מפיקה דרך איזיקאונט; המערכת שלנו לא מפיקה קבלות בעצמה) ----
const NEDARIM_RCPT_TYPES = ['400' => 'קבלה רגילה', '320' => 'חשבונית מס קבלה', '405' => 'קבלת תרומה'];
function nedarim_rcpt_type(): string { $t = setting_get('ned_receipt_type', '400'); return isset(NEDARIM_RCPT_TYPES[$t]) ? $t : '400'; }
function nedarim_has_chk(): bool { static $v = null; if ($v === null) { try { $v = (bool)db()->query("SHOW COLUMNS FROM payments LIKE 'ned_inc_id'")->fetch(); } catch (Throwable $t) { $v = false; } } return $v; }
/** שולח תשלום בצ'ק לנדרים פלוס (הכנסה חיצונית מסוג צ'ק) ומבקש הפקת קבלה. אפשר לקרוא שוב אחרי כשלון: לא נוצרת הכנסה כפולה. מחזיר [הצלחה, הודעה]. */
function nedarim_issue_receipt(int $pid, string $payerKey, string $by): array {
  if (!nedarim_ready()) return [false, 'נדרים פלוס לא מחובר.'];
  if (!nedarim_has_chk()) return [false, 'יש להריץ "עדכון מסד נתונים" (ניהול) לפני הפקת קבלות.'];
  $pdo = db(); bulk_lock('nedrc' . $pid);
  $q = $pdo->prepare('SELECT p.*, f.name fname FROM payments p JOIN families f ON f.id = p.family_id WHERE p.id = ?'); $q->execute([$pid]); $p = $q->fetch();
  if (!$p) return [false, 'התשלום לא נמצא.'];
  if ($p['voided_at'] !== null) return [false, 'התשלום בוטל.'];
  if ($p['method'] !== 'check') return [false, 'קבלה בנדרים פלוס מופקת רק לתשלום בצ׳ק.'];
  if ($p['ned_receipt_at'] !== null) return [true, 'הקבלה כבר הופקה.'];
  $chk = preg_replace('/\D/', '', (string)$p['ref']);
  if ($chk === '' || strlen($chk) > 20) return [false, 'חסר מספר צ׳ק (ספרות בלבד) בשדה "אסמכתא / מס׳ צ׳ק", לכן לא נשלח לנדרים פלוס.'];
  $fid = (int)$p['family_id']; $inc = (int)$p['ned_inc_id'];
  $set = function (string $err) use ($pdo, $pid): void { $pdo->prepare('UPDATE payments SET ned_err = ? WHERE id = ?')->execute([mb_substr($err, 0, 200), $pid]); };
  if ($inc <= 0) {
    $pp = nedarim_payers($fid); $pay = $pp[$payerKey] ?? ($pp ? reset($pp) : null);
    $name = mb_substr($pay['name'] ?? (string)$p['fname'], 0, 50); $z = $pay ? preg_replace('/\D/', '', (string)$pay['id']) : '';
    $prm = ['Type' => '2', 'Amount' => number_format((float)$p['amount'], 2, '.', ''), 'Date' => date('d/m/Y', strtotime((string)$p['paid_on'])), 'Currency' => '1', 'Groupe' => 'שכר לימוד', 'Avour' => 'תיק ' . $fid, 'Asmahta' => $chk, 'SpecialName' => $name, 'CheckDouble' => '1'];
    if ($z !== '' && valid_il_id(str_pad($z, 9, '0', STR_PAD_LEFT))) $prm['Zeout'] = str_pad($z, 9, '0', STR_PAD_LEFT);
    [$ok, $j, $m] = nedarim_call('SaveAchnasot', $prm, 'Manage3');
    if ($ok && is_array($j) && ($j['Result'] ?? '') === 'Double') { $m = 'נדרים פלוס זיהתה צ׳ק דומה שכבר רשום אצלה, ולכן לא נרשם שוב. בדוק בנדרים פלוס שלא הופקה כבר קבלה.'; $ok = false; }
    if (!$ok) { $set('נדרים פלוס: ' . $m); return [false, 'לא נשלח לנדרים פלוס: ' . $m]; }
    $inc = (int)($j['ID'] ?? 0);
    if ($inc <= 0) { $set('לא התקבל מזהה הכנסה'); return [false, 'נדרים פלוס לא החזירה מזהה הכנסה, לא הופקה קבלה.']; }
    $pdo->prepare('UPDATE payments SET ned_inc_id = ?, ned_err = \'\' WHERE id = ?')->execute([$inc, $pid]);
  }
  [$ok, $j, $m] = nedarim_call('CreateInvoice', ['ID' => (string)$inc, 'Type' => 'Achnasot', 'TamalType' => nedarim_rcpt_type()], 'Tamal3', true);
  if (!$ok) { $set('הקבלה לא הופקה: ' . $m); return [false, 'הצ׳ק נרשם בנדרים פלוס אך הקבלה לא הופקה: ' . $m . ' אפשר ללחוץ שוב על "הפקת קבלה".']; }
  $pdo->prepare('UPDATE payments SET ned_receipt_at = ?, ned_err = \'\' WHERE id = ?')->execute([now(), $pid]);
  audit('nedarim_receipt', 'family', (string)$fid, 'קבלה לצ׳ק ' . number_format((float)$p['amount'], 2, '.', '') . ' (' . NEDARIM_RCPT_TYPES[nedarim_rcpt_type()] . ')');
  return [true, 'הצ׳ק נשלח לנדרים פלוס והקבלה הופקה (איזיקאונט שולחת אותה להורה במייל, לפי הגדרות נדרים פלוס).'];
}

// ---- הקמת הוראת קבע באשראי דרך האייפרם (פרטי הכרטיס מוקלדים רק אצל נדרים פלוס) ----
const NEDARIM_IFRAME = 'https://www.matara.pro/nedarimplus/iframe/';
const NEDARIM_WEBHOOK_IPS = ['18.196.146.117', '18.194.219.73'];
function nedarim_apivalid(): string { return trim(setting_get('nedarim_apivalid', '')); }
function nedarim_hmac_key(): string { $v = setting_get('nedarim_hmac', ''); return $v === '' ? '' : (string)(dec_text($v, 'nedarim.hmac') ?? ''); }
function nedarim_iframe_url(): string { $u = (string)cfg('nedarim_iframe', ''); return str_starts_with($u, 'http://127.0.0.1') ? $u : NEDARIM_IFRAME; }
function nedarim_cb_url(string $token): string { $h = (string)($_SERVER['HTTP_HOST'] ?? ''); return 'https://' . $h . '/app/nedarim_cb.php?t=' . $token; }
function nedarim_card_ready(): bool { return nedarim_mosad() !== '' && nedarim_apivalid() !== ''; }
/** יוצר בקשת הקמה: מחזיר [ok, הודעה|טוקן]. */
function nedarim_card_request(int $fid, array $d, string $by): array {
  $name = mb_substr(trim((string)$d['name']), 0, 100); $z = preg_replace('/\D/', '', (string)$d['zeout']); $z = $z !== '' ? str_pad($z, 9, '0', STR_PAD_LEFT) : '';
  $amt = round((float)$d['amount'], 2); $m = trim((string)($d['months'] ?? '')); $sf = date_in((string)$d['start']);
  if ($name === '') return [false, 'חסר שם המשלם.'];
  if ($z !== '' && !valid_il_id($z)) return [false, 'מספר הזהות לא תקין.'];
  if ($amt <= 0 || $amt > 20000) return [false, 'הסכום לא סביר.'];
  if ($m !== '' && !preg_match('/^\d{1,3}$/', $m)) return [false, 'מספר החודשים לא תקין (ריק = ללא הגבלה).'];
  if (!$sf || $sf < date('Y-m-d') || $sf > date('Y-m-d', strtotime('+400 days'))) return [false, 'תאריך החיוב הראשון חייב להיות מהיום ועד שנה קדימה.'];
  $tok = bin2hex(random_bytes(16));
  db()->prepare('INSERT INTO nedarim_card_req (token,family_id,amount,months,start_from,payer_name,payer_id_enc,phone,mail,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$tok, $fid, $amt, $m !== '' ? (int)$m : null, $sf, $name, $z !== '' ? enc_text($z, 'nedarim.zeout') : null, substr(preg_replace('/\D/', '', (string)$d['phone']), 0, 20), mb_substr(trim((string)$d['mail']), 0, 50), mb_substr($by, 0, 100), now()]);
  return [true, $tok];
}
/** מקבל עדכון Callback של הקמת הוראה מהאייפרם. מחזיר [קוד HTTP, הודעה]. */
function nedarim_cb_handle(string $raw, array $hdr, string $ip, string $qtok): array {
  $log = fn(string $m) => audit('nedarim_cb', 'nedarim', '', mb_substr($m, 0, 200));
  $key = nedarim_hmac_key();
  if ($key !== '') {   // חתימה מופעלת: חובה חתימה תקינה וטרייה
    $ts = (string)($hdr['x-nedarim-timestamp'] ?? ''); $sig = (string)preg_replace('/^v1=/', '', (string)($hdr['x-nedarim-signature'] ?? ''));
    if ($ts === '' || abs(time() - (int)$ts) > 300 || !hash_equals(hash_hmac('sha256', $ts . '.' . $raw, $key), $sig)) { $log('חתימה לא תקינה'); return [401, 'bad signature']; }
  } else {
    $ok = in_array($ip, NEDARIM_WEBHOOK_IPS, true) || (nedarim_url() !== NEDARIM_BASE . 'Manage3.aspx' && $ip === '127.0.0.1');
    if (!$ok) { $log('כתובת IP לא מורשית ' . $ip); return [403, 'forbidden']; }
  }
  $j = json_decode($raw, true); if (!is_array($j)) return [400, 'bad json'];
  $tok = preg_match('/^[a-f0-9]{32}$/', $qtok) ? $qtok : ''; $p1 = (string)($j['Param1'] ?? '');
  if ($tok === '' || ($p1 !== '' && $p1 !== $tok)) { $log('Param לא תקין'); return [400, 'bad token']; }
  $pdo = db(); $q = $pdo->prepare('SELECT * FROM nedarim_card_req WHERE token = ?'); $q->execute([$tok]); $req = $q->fetch();
  if (!$req) { $log('בקשה לא מוכרת'); return [404, 'unknown']; }
  if ($req['status'] !== 'open') return [200, 'already handled'];
  if ((string)($j['Status'] ?? 'OK') === 'Error') { return [200, 'error attempt ignored']; }   // ניסיון שנכשל: הבקשה נשארת פתוחה לניסיון נוסף
  $mosad = (string)($j['MosadNumber'] ?? ''); if ($mosad !== '' && $mosad !== nedarim_mosad()) { $log('מספר מוסד לא תואם'); return [400, 'mosad']; }
  $kid = (int)($j['KevaId'] ?? $j['ID'] ?? 0); $amt = (float)preg_replace('/[^\d.]/', '', (string)($j['Amount'] ?? '0'));
  if ($kid <= 0) { $log('חסר מזהה הוראה'); return [400, 'no id']; }
  if (abs($amt - (float)$req['amount']) > 0.004) {
    $pdo->prepare("UPDATE nedarim_card_req SET status='mismatch', keva_id=?, message=?, done_at=? WHERE token=?")->execute([$kid, "סכום לא תואם: התקבל $amt, צפוי " . $req['amount'], now(), $tok]);
    $log("סכום לא תואם להוראה $kid"); return [200, 'amount mismatch'];
  }
  $pdo->prepare("INSERT INTO nedarim_keva (kind,keva_id,client_name,phone,mail,amount,next_date,last4,active,family_id,link_by,pulled_at) VALUES ('card',?,?,?,?,?,?,?,1,?,'manual',?) ON DUPLICATE KEY UPDATE family_id=VALUES(family_id), link_by='manual', amount=VALUES(amount)")
    ->execute([$kid, mb_substr((string)($j['ClientName'] ?? $req['payer_name']), 0, 150), mb_substr((string)($j['Phone'] ?? $req['phone']), 0, 80), mb_substr((string)($j['Mail'] ?? $req['mail']), 0, 150), $amt, mb_substr((string)($j['NextDate'] ?? ''), 0, 20), mb_substr((string)($j['LastNum'] ?? ''), 0, 8), (int)$req['family_id'], now()]);
  $pdo->prepare("UPDATE nedarim_card_req SET status='paid', keva_id=?, message='הוראה הוקמה', done_at=? WHERE token=?")->execute([$kid, now(), $tok]);
  $log("הוראת קבע באשראי $kid הוקמה לתיק " . $req['family_id']);
  return [200, 'OK'];
}
