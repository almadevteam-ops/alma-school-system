<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(COLLECTION_ROLES);
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$err = ''; $msg = '';

function load_family(int $id): ?array { $st = db()->prepare('SELECT * FROM families WHERE id = ?'); $st->execute([$id]); return $st->fetch() ?: null; }

// פתיחת תיק גבייה לתלמידה שאין לה
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'create') {
  csrf_check();
  $sid = (int)($_POST['student_id'] ?? 0);
  $st = db()->prepare('SELECT id, name, family_id FROM students WHERE id = ?'); $st->execute([$sid]); $s = $st->fetch();
  if (!$s) fail_page(404, 'התלמידה לא נמצאה.');
  if ($s['family_id']) redirect('family.php?id=' . (int)$s['family_id']);
  $pdo = db(); $pdo->beginTransaction();
  $pdo->prepare('INSERT INTO families (name, created_at, updated_at) VALUES (?,?,?)')->execute([family_default_name([$s['name']]), now(), now()]);
  $nid = (int)$pdo->lastInsertId();
  $pdo->prepare('UPDATE students SET family_id = ? WHERE id = ?')->execute([$nid, $sid]);
  $pdo->commit();
  audit('family_create', 'family', (string)$nid, $s['name']);
  redirect('family.php?id=' . $nid);
}
$fam = $id ? load_family($id) : null;
if (!$fam) fail_page(404, 'תיק הגבייה לא נמצא.');

$famSnap = (string)($_POST['_snap'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $act = (string)($_POST['act'] ?? '');
  $pdo = db();
  if ($act === 'save') {
    $monthly = money_in((string)($_POST['monthly'] ?? '0')); $months = (int)($_POST['months'] ?? 10);
    $day = trim((string)($_POST['collect_day'] ?? '')); $method = (string)($_POST['method'] ?? '');
    $pk = (string)($_POST['payer'] ?? 'parents'); $payer = 0; $kind = 'parents';
    if (preg_match('/^p:(\d+)$/', $pk, $pm)) { $payer = (int)$pm[1]; $kind = 'org'; } elseif (isset(PAYER_KINDS[$pk])) $kind = $pk;
    $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
    if ($name === '') $err = 'נא למלא שם משפחה.';
    elseif ($monthly === null) $err = 'התעריף החודשי לא תקין (מספר חיובי).';
    elseif ($months < 1 || $months > 12) $err = 'מספר החודשים חייב להיות בין 1 ל-12.';
    elseif ($day !== '' && (!ctype_digit($day) || (int)$day < 1 || (int)$day > 31)) $err = 'יום גבייה חייב להיות בין 1 ל-31.';
    elseif ($method !== '' && !isset(PAY_METHODS[$method])) $err = 'צורת תשלום לא תקינה.';
    else {
      if ($payer) { $c = $pdo->prepare('SELECT 1 FROM payers WHERE id = ?'); $c->execute([$payer]); if (!$c->fetchColumn()) { $payer = 0; $kind = 'parents'; } }
      $new = ['name' => $name, 'monthly' => $monthly, 'months' => $months, 'method' => $method, 'collect_day' => $day === '' ? null : (int)$day, 'payer_id' => $payer ?: null, 'payer_kind' => $kind, 'discount_note' => mb_substr(trim((string)($_POST['discount_note'] ?? '')), 0, 255)];
      $cq = $pdo->prepare('SELECT * FROM families WHERE id = ? FOR UPDATE'); $pdo->beginTransaction(); $cq->execute([$id]); $cur = $cq->fetch() ?: $fam;
      [$sv, $cf, $th] = snap_merge(snap_read((string)($_POST['_snap'] ?? '')), $cur, $new);
      $lbl = ['name' => 'שם', 'monthly' => 'תעריף חודשי', 'months' => 'מספר חודשים', 'method' => 'צורת תשלום', 'collect_day' => 'יום גבייה', 'payer_id' => 'מי משלם', 'payer_kind' => 'מי משלם', 'discount_note' => 'הערת הנחה'];
      $names = fn(array $ks) => implode(', ', array_unique(array_map(fn($k) => $lbl[$k] ?? $k, $ks)));
      if ($cf) {
        $pdo->rollBack(); $fam = array_merge($fam, $new); $famSnap = snap_make($cur);
        $err = 'בזמן שעבדת על התיק, ' . last_editor('family', $id) . ' שינתה את: ' . $names($cf) . '. השינוי שלה לא נדרס. בדקי את הערכים שמופיעים בטופס ושמרי שוב אם את רוצה להחליף אותם.';
      } else {
        if ($sv) { $pdo->prepare('UPDATE families SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($sv))) . ', updated_at = ? WHERE id = ?')->execute([...array_values($sv), now(), $id]); }
        $pdo->commit();
        audit('family_update', 'family', (string)$id, 'שדות: ' . ($sv ? implode(',', array_keys($sv)) : 'ללא שינוי') . ' · תעריף ' . $monthly . ' × ' . $months);
        redirect('family.php?id=' . $id . '&open=set&m=' . rawurlencode('נשמר.' . ($th ? ' שימי לב: ' . $names($th) . ' שונו בינתיים ע"י מישהי אחרת ונשארו כפי שהם.' : '')));
      }
    }
  } elseif ($act === 'add_charge') {
    $amt = money_in((string)($_POST['amount'] ?? '')); $kind = (string)($_POST['kind'] ?? 'other'); $label = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 100);
    if (strpos($kind, 'c:') === 0 && in_array(substr($kind, 2), charge_cats_custom(), true)) { $custom = substr($kind, 2); $kind = 'other'; if ($label === '') $label = $custom; elseif ($label !== $custom) $label = $custom . ' – ' . $label; }
    if (!isset(CHARGE_KINDS[$kind])) $kind = 'other';
    if ($label === '') $label = CHARGE_KINDS[$kind];
    if ($amt === null || $amt <= 0) $err = 'סכום החיוב לא תקין.';
    else {
      $pdo->prepare('INSERT INTO charges (family_id, kind, label, amount, created_by, created_at) VALUES (?,?,?,?,?,?)')->execute([$id, $kind, $label, $amt, $u['id'], now()]);
      audit('charge_add', 'family', (string)$id, "$label $amt");
      redirect('family.php?id=' . $id . '&open=chg&m=' . rawurlencode('החיוב נוסף.'));
    }
  } elseif ($act === 'void_charge') {
    $cid = (int)($_POST['cid'] ?? 0);
    $pdo->prepare('UPDATE charges SET voided_at = ? WHERE id = ? AND family_id = ? AND voided_at IS NULL')->execute([now(), $cid, $id]);
    audit('charge_void', 'family', (string)$id, 'חיוב ' . $cid);
    redirect('family.php?id=' . $id . '&open=chg&m=' . rawurlencode('החיוב בוטל.'));
  } elseif ($act === 'add_payment') {
    $amt = money_in((string)($_POST['amount'] ?? '')); $date = date_in((string)($_POST['paid_on'] ?? ''));
    $method = (string)($_POST['method'] ?? 'other'); $target = (string)($_POST['target'] ?? 'tuition');
    $ref = mb_substr(trim((string)($_POST['ref'] ?? '')), 0, 60); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255);
    $fm = (int)($_POST['for_month'] ?? 0); $chargeId = null;
    if (!isset(PAY_METHODS[$method])) $method = 'other';
    if ($amt === null || $amt <= 0) $err = 'הסכום לא תקין.';
    elseif (!$date) $err = 'התאריך לא תקין (למשל 29/10/2026).';
    elseif (preg_match('/\d{12,}/', preg_replace('/[\s\-]/', '', $ref . $note))) $err = 'נראה שהוקלד מספר ארוך (אולי כרטיס אשראי). אל תכניסי מספרי כרטיס; אפשר רק מספר אסמכתא קצר.';
    else {
      if (str_starts_with($target, 'c')) {
        $chargeId = (int)substr($target, 1);
        $c = $pdo->prepare('SELECT id FROM charges WHERE id = ? AND family_id = ? AND voided_at IS NULL'); $c->execute([$chargeId, $id]);
        if (!$c->fetchColumn()) { $err = 'החיוב לא נמצא.'; }
        $fm = 0;
      }
      if (!$err) {
        bulk_lock('pay' . $id);   // שתי רושמות באותו תיק באותו רגע: אחת מחכה לשנייה בבדיקת הכפילות
        if (!once_take('payment')) redirect('family.php?id=' . $id . '&open=pay&m=' . rawurlencode('הטופס כבר נשלח, לא נרשם תשלום נוסף.'));
        $dq = $pdo->prepare('SELECT p.created_at, COALESCE(u.username, \'\') un FROM payments p LEFT JOIN users u ON u.id = p.created_by WHERE p.family_id = ? AND p.amount = ? AND p.paid_on = ? AND p.method = ? AND p.ref = ? AND p.voided_at IS NULL AND COALESCE(p.charge_id, 0) = ? LIMIT 1');
        $dq->execute([$id, $amt, $date, $method, $ref, (int)$chargeId]); $dp = $dq->fetch();
        if ($dp) $err = 'תשלום זהה (סכום, תאריך, אמצעי ואסמכתא) כבר נרשם' . ($dp['un'] !== '' ? ' ע"י ' . $dp['un'] : '') . ' ב-' . date('H:i d/m', strtotime($dp['created_at'])) . '. אם זה באמת תשלום נוסף, הוסיפי אסמכתא שונה.';
      }
      if (!$err) {
        $pdo->prepare('INSERT INTO payments (family_id, charge_id, for_month, amount, paid_on, method, ref, note, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
          ->execute([$id, $chargeId, ($fm >= 1 && $fm <= 12) ? $fm : null, $amt, $date, $method, $ref, $note, $u['id'], now()]);
        audit('payment_add', 'family', (string)$id, "$amt " . $method . ($fm ? " חודש $fm" : ''));
        redirect('family.php?id=' . $id . '&open=pay&m=' . rawurlencode('התשלום נרשם.'));
      }
    }
  } elseif ($act === 'void_payment') {
    $pid = (int)($_POST['pid'] ?? 0);
    $pdo->prepare('UPDATE payments SET voided_at = ?, voided_by = ? WHERE id = ? AND family_id = ? AND voided_at IS NULL')->execute([now(), $u['id'], $pid, $id]);
    audit('payment_void', 'family', (string)$id, 'תשלום ' . $pid);
    redirect('family.php?id=' . $id . '&open=pay&m=' . rawurlencode('התשלום בוטל (נשמר ביומן).'));
  } elseif ($act === 'month_set') {
    $m = (int)($_POST['month'] ?? 0); $op = (string)($_POST['op'] ?? '');
    if ($m < 1 || $m > (int)$fam['months'] || !in_array($op, ['paid', 'w', 'r', 'n', 'clear', 'amt'], true)) $err = 'בחירת חודש או פעולה לא תקינה.';
    elseif ($op === 'amt' && (($am = money_in((string)($_POST['amount'] ?? ''))) === null || $am < 0)) $err = 'יש להזין סכום חיוב לחודש (מספר, 0 ומעלה).';
    else {
      $cur = collection_data([$id])[$id];
      if ($op === 'paid') {
        $miss = round(($cur['mo'][$m] ?? $cur['monthly']) - (float)$cur['cov'][$m], 2);
        if ($miss <= 0.004) $err = 'החודש כבר שולם במלואו.';
        else {
          $pdo->prepare('INSERT INTO payments (family_id, charge_id, for_month, amount, paid_on, method, ref, note, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, null, $m, $miss, date('Y-m-d'), $fam['method'] !== '' && isset(PAY_METHODS[$fam['method']]) && $fam['method'] !== 'payer' ? $fam['method'] : 'other', '', 'סומן שולם ידנית', $u['id'], now()]);
          $pdo->prepare('DELETE FROM month_marks WHERE family_id = ? AND month = ?')->execute([$id, $m]);
          audit('month_paid', 'family', (string)$id, SCHOOL_MONTHS[$m] . " $miss");
        }
      } elseif ($op === 'amt') {
        $old = $pdo->prepare('SELECT mark FROM month_marks WHERE family_id = ? AND month = ?'); $old->execute([$id, $m]); $om = (string)($old->fetchColumn() ?: ''); if ($om === 'n') $om = '';
        $pdo->prepare('REPLACE INTO month_marks (family_id, month, mark, amount, updated_by, updated_at) VALUES (?,?,?,?,?,?)')->execute([$id, $m, $om, $am, $u['id'], now()]); audit('month_amount', 'family', (string)$id, SCHOOL_MONTHS[$m] . ' ' . $am);
      } elseif ($op === 'clear') { $pdo->prepare('DELETE FROM month_marks WHERE family_id = ? AND month = ?')->execute([$id, $m]); audit('month_mark', 'family', (string)$id, SCHOOL_MONTHS[$m] . ' נוקה'); }
      else { $pdo->prepare('REPLACE INTO month_marks (family_id, month, mark, updated_by, updated_at) VALUES (?,?,?,?,?)')->execute([$id, $m, $op, $u['id'], now()]); audit('month_mark', 'family', (string)$id, SCHOOL_MONTHS[$m] . ' ' . $op); }
      if (!$err) redirect('family.php?id=' . $id . '&m=' . rawurlencode('החודש עודכן.'));
    }
  } elseif ($act === 'card_ok') {
    $pdo->prepare('UPDATE families SET card_ok = ?, updated_at = ? WHERE id = ?')->execute([!empty($_POST['ok']) ? date('Y-m-d') : null, now(), $id]);
    audit('card_ok', 'family', (string)$id, !empty($_POST['ok']) ? 'האשראי הוסדר' : 'בוטל סימון הסדרת אשראי');
    redirect('family.php?id=' . $id . '&m=' . rawurlencode('עודכן.'));
  } elseif ($act === 'charge_edit') {
    $cid = (int)($_POST['cid'] ?? 0); $amt = money_in((string)($_POST['amount'] ?? '')); $da = trim((string)($_POST['disc_amt'] ?? '')) === '' ? 0.0 : money_in((string)$_POST['disc_amt']);
    $mk = (string)($_POST['mark'] ?? ''); if (!in_array($mk, ['', 'w', 'r', 'n'], true)) $mk = '';
    if ($amt === null || $amt <= 0) $err = 'סכום החיוב לא תקין.';
    elseif ($da === null || $da < 0 || $da > $amt) $err = 'ההנחה חייבת להיות בין 0 לסכום החיוב.';
    else {
      $pdo->prepare('UPDATE charges SET amount = ?, disc_amt = ?, disc_by = ?, disc_note = ?, mark = ? WHERE id = ? AND family_id = ? AND voided_at IS NULL')
        ->execute([$amt, $da, mb_substr(trim((string)($_POST['disc_by'] ?? '')), 0, 100), mb_substr(trim((string)($_POST['disc_note'] ?? '')), 0, 255), $mk, $cid, $id]);
      audit('charge_edit', 'family', (string)$id, "חיוב $cid: $amt, הנחה $da, סימון $mk");
      redirect('family.php?id=' . $id . '&open=chg&m=' . rawurlencode('החיוב עודכן.'));
    }
  } elseif (in_array($act, ['rem_add', 'rem_off', 'rem_now'], true)) {
    if (!rem_ready()) redirect('family.php?id=' . $id . '&open=rem&e=' . rawurlencode('יש להריץ "עדכון מסד נתונים" כדי להפעיל תזכורות.'));
    if ($act === 'rem_add') {
      $kind = ($_POST['kind'] ?? '') === 'monthly' ? 'monthly' : 'once';
      $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 150); $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 3000);
      $remUsers = rem_users(); $rc = array_values(array_filter(array_map('intval', (array)($_POST['rcpt'] ?? [])), fn($x) => isset($remUsers[$x])));
      if (!rem_has_rcpt() || !isset($_POST['rcpt_form'])) $rc = [(int)$u['id']];   // טופס ישן או לפני העדכון: היוצרת בלבד, כמו קודם
      $rcBad = array_filter($rc, fn($x) => $remUsers[$x][1] === '');
      $dom = (int)($_POST['dom'] ?? 0); $date = date_in((string)($_POST['date'] ?? '')); $until = trim((string)($_POST['until'] ?? '')) === '' ? null : date_in((string)$_POST['until']);
      if ($title === '') $err = 'נא למלא כותרת.';
      elseif (!$rc) $err = 'נא לבחור למי לשלוח את התזכורת.';
      elseif ($rcBad) $err = 'למשתמשים שנבחרו אין כתובת מייל: ' . implode(', ', array_map(fn($x) => $remUsers[$x][0], $rcBad)) . '. אפשר להגדיר מייל ב"אבטחה", או לבחור אחרים.';
      elseif ($kind === 'once' && ($date === null || $date < date('Y-m-d'))) $err = 'נא לבחור תאריך להיום או לעתיד.';
      elseif ($kind === 'monthly' && ($dom < 1 || $dom > 31)) $err = 'נא לבחור יום בחודש (1–31).';
      elseif ($kind === 'monthly' && trim((string)($_POST['until'] ?? '')) !== '' && $until === null) $err = 'תאריך הסיום לא תקין.';
      else {
        $nx = $kind === 'once' ? $date : rem_next_dom($dom, date('Y-m-d'));
        if ($kind === 'monthly' && $until !== null && $nx > $until) { $err = 'תאריך הסיום מוקדם מהתזכורת הראשונה.'; }
        else {
          $pdo->prepare('INSERT INTO reminders (family_id, user_id, kind, day_of_month, next_at, until_at, title, body, created_at' . (rem_has_rcpt() ? ', rcpt' : '') . ') VALUES (?,?,?,?,?,?,?,?,?' . (rem_has_rcpt() ? ',?' : '') . ')')
              ->execute(array_merge([$id, $u['id'], $kind, $kind === 'monthly' ? $dom : null, $nx, $kind === 'monthly' ? $until : null, $title, $body, now()], rem_has_rcpt() ? [implode(',', $rc)] : []));
          audit('reminder_add', 'family', (string)$id, $title . ' · ' . ($kind === 'monthly' ? "כל חודש ב-$dom" : $date));
          redirect('family.php?id=' . $id . '&open=rem&m=' . rawurlencode('התזכורת נוצרה. היא תישלח אל ' . implode(', ', array_map(fn($x) => $remUsers[$x][0], $rc)) . ' ב-' . date_out($nx) . '.'));
        }
      }
    } else {
      $rid = (int)($_POST['rid'] ?? 0); $q = $pdo->prepare('SELECT * FROM reminders WHERE id = ? AND family_id = ?'); $q->execute([$rid, $id]); $rr = $q->fetch();
      if (!$rr) $err = 'התזכורת לא נמצאה.';
      elseif ($act === 'rem_off') { $pdo->prepare("UPDATE reminders SET status = 'off', next_at = NULL WHERE id = ?")->execute([$rid]); audit('reminder_off', 'family', (string)$id, (string)$rr['title']); redirect('family.php?id=' . $id . '&open=rem&m=' . rawurlencode('התזכורת בוטלה.')); }
      else { [$ok, $info] = rem_send($rr, [(int)$u['id']]); redirect('family.php?id=' . $id . '&open=rem&' . ($ok ? 'm=' . rawurlencode('נשלח מייל בדיקה אל ' . $info . '.') : 'e=' . rawurlencode('השליחה נכשלה: ' . $info))); }
    }
  } elseif ($act === 'add_student') {
    $sid = (int)($_POST['student_id'] ?? 0);
    $pdo->prepare('UPDATE students SET family_id = ? WHERE id = ? AND family_id IS NULL')->execute([$id, $sid]);
    audit('family_student_add', 'family', (string)$id, 'תלמידה ' . $sid);
    redirect('family.php?id=' . $id . '&open=stu&m=' . rawurlencode('התלמידה צורפה.'));
  } elseif ($act === 'remove_student') {
    $sid = (int)($_POST['student_id'] ?? 0);
    $pdo->prepare('UPDATE students SET family_id = NULL WHERE id = ? AND family_id = ?')->execute([$sid, $id]);
    audit('family_student_remove', 'family', (string)$id, 'תלמידה ' . $sid);
    redirect('family.php?id=' . $id . '&open=stu&m=' . rawurlencode('התלמידה הוסרה מהתיק.'));
  }
  $fam = array_merge($fam, array_intersect_key($_POST, $fam));
}
if (!empty($_GET['m'])) $msg = mb_substr((string)$_GET['m'], 0, 200);
if (!empty($_GET['e'])) $err = mb_substr((string)$_GET['e'], 0, 500);
$sum = collection_data([$id])[$id];
if (isset($_GET['pv']) && $fam && $_SERVER['REQUEST_METHOD'] === 'GET') {   // תצוגה מקדימה: איך התשלום יתחלק בין החודשים
  header('Content-Type: application/json; charset=utf-8'); $a = money_in((string)($_GET['amount'] ?? '')); $fm = (int)($_GET['for_month'] ?? 0);
  if ($a === null || $a <= 0) { echo json_encode(['rows' => [], 'credit' => 0]); exit; }
  $aft = collection_data([$id], null, [$id => [[$a, ($fm >= 1 && $fm <= 12) ? $fm : 0]]])[$id]; $rows = [];
  foreach (SCHOOL_MONTHS as $m => $nm) { if ($m > $sum['months']) break; $dlt = round((float)$aft['cov'][$m] - (float)$sum['cov'][$m], 2); if ($dlt > 0.004) $rows[] = ['m' => $nm, 'a' => $dlt, 'f' => $m > $sum['cur']]; }
  echo json_encode(['rows' => $rows, 'credit' => $aft['credit'], 'surplus' => round($a - array_sum(array_column($rows, 'a')), 2)], JSON_UNESCAPED_UNICODE); exit;
}
rem_lazy();
$studs = family_students($id);
$payers = db()->query('SELECT id, name FROM payers ORDER BY name')->fetchAll();
$divorced = (bool)array_filter($studs, fn($x) => ($x['marital'] ?? '') === 'divorced');
$ch = db()->prepare('SELECT c.*, (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.charge_id = c.id AND p.voided_at IS NULL) paid FROM charges c WHERE c.family_id = ? ORDER BY c.id'); $ch->execute([$id]); $charges = $ch->fetchAll();
$py = db()->prepare('SELECT p.*, u.display_name who FROM payments p LEFT JOIN users u ON u.id = p.created_by WHERE p.family_id = ? ORDER BY p.paid_on DESC, p.id DESC'); $py->execute([$id]); $pays = $py->fetchAll();
$free = db()->query('SELECT id, name, grade FROM students WHERE family_id IS NULL AND status = \'active\' AND archived_at IS NULL ORDER BY name')->fetchAll();
$chargeNames = array_column($charges, 'label', 'id');
if ($err && $_SERVER['REQUEST_METHOD'] === 'POST') $_GET['open'] = ['add_payment' => 'pay', 'void_payment' => 'pay', 'save' => 'set', 'add_charge' => 'chg', 'void_charge' => 'chg', 'add_student' => 'stu', 'remove_student' => 'stu', 'charge_edit' => 'chg', 'rem_add' => 'rem', 'rem_off' => 'rem', 'rem_now' => 'rem'][$_POST['act'] ?? ''] ?? 'notes';
page_head($fam['name']);
?>
<div class="sub"><div class="in"><a href="collection.php">‹ חזרה לגבייה</a><b class="nm"><?= e($fam['name']) ?></b><span class="mu">תיק גבייה</span><span class="gap"></span><span class="mu"><?= $sum['balance'] < -0.004 ? 'זכות' : 'חוב' ?></span><b class="bal <?= $sum['balance'] > 0.004 ? 'er' : 'ok' ?>"><?= e(money(abs($sum['balance']))) ?></b><a class="btn" href="family.php?id=<?= $id ?>&amp;open=pay#s-pay">רישום תשלום</a></div></div>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<?= presence_box('family', $id) ?>
<div class="hero">
  <div class="stats">
    <div><span class="mu">שכר לימוד לשנה</span><b><?= e(money($sum['tuition'])) ?></b></div>
    <div><span class="mu">חיובים נוספים</span><b><?= e(money($sum['charges'])) ?></b></div>
    <div><span class="mu">שולם</span><b class="ok"><?= e(money($sum['paid'])) ?></b></div>
    <div><span class="mu"><?= $sum['balance'] < -0.004 ? 'יתרת זכות' : 'חוב נוכחי (עד ' . e(SCHOOL_MONTHS[$sum['cur']]) . ')' ?></span><b class="<?= $sum['balance'] > 0.004 ? 'er' : 'ok' ?>"><?= e(money(abs($sum['balance']))) ?></b></div>
  </div>
  <div class="mbs"><?= month_cells($sum, true) ?></div>
  <?php if (in_array($u['role'], ['admin', 'finance'], true) || can_edit()): ?>
  <form method="post" class="bar mset"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="month_set">
    <label>חודש<select name="month"><?php foreach (SCHOOL_MONTHS as $k => $v) if ($k <= (int)$fam['months']) echo '<option value="' . $k . '">' . e($v) . '</option>'; ?></select></label>
    <label>פעולה<select name="op"><option value="paid">סימון שולם (רושם תשלום לחוסר)</option><option value="amt">חיוב מותאם לחודש (למשל חצי חודש)</option><option value="w">בטיפול</option><option value="r">החזר</option><option value="n">לא רלוונטי (ללא חיוב)</option><option value="clear">ניקוי סימון</option></select></label>
    <label>סכום חיוב לחודש (₪) – לפעולת "חיוב מותאם"<input name="amount" inputmode="decimal" placeholder="<?= e(money($sum['monthly'] ?? 0)) ?>"></label>
    <button class="sec">עדכון חודש</button>
    <?php if (pay_url() !== ''): ?><a class="btn" href="<?= e(pay_url()) ?>" target="_blank" rel="noopener">💳 תשלום מאובטח</a><?php endif; ?>
  </form>
  <p class="mu">…=בטיפול · ↺=החזר · –=לא רלוונטי. "בטיפול" ו"החזר" לא נספרים כאיחור; "לא רלוונטי" מוריד את החודש מהחיוב. "חיוב מותאם" קובע סכום אחר לחודש אחד בלבד (למשל חצי מהתעריף לתלמידה שהצטרפה באמצע החודש); "ניקוי סימון" מחזיר לתעריף הרגיל.</p>
  <?php endif; ?>
</div>
<?php if ($fam['method'] === 'hok_card'): $cp = family_contacts([$id])[$id] ?? []; $p1 = ($cp['m'][2] ?? '') ?: ($cp['f'][2] ?? ''); ?>
<div class="card"><h2>הסדרת אשראי</h2>
  <p class="mu">העדכון נעשה באתר המאובטח של חברת הסליקה. אין להקליד או לשמור פרטי אשראי במערכת.</p>
  <div class="bar"><?php if (pay_url() !== ''): ?><a class="btn" href="<?= e(pay_url()) ?>" target="_blank" rel="noopener">💳 עדכון אשראי בקישור המאובטח</a>
    <?php if ($p1 !== ''): ?><a class="btn sec" href="<?= e(wa_url($p1, 'שלום, לעדכון פרטי האשראי לתשלום שכר הלימוד של ' . implode(', ', array_column($studs ?? family_students($id), 'name')) . ' נא להיכנס לקישור המאובטח: ' . pay_url())) ?>" target="_blank" rel="noopener">שליחת הקישור להורה בוואטסאפ</a><?php endif; endif; ?>
    <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="card_ok"><label class="chk"><input type="checkbox" name="ok" value="1"<?= $fam['card_ok'] ? ' checked' : '' ?>> האשראי הוסדר<?= $fam['card_ok'] ? ' (' . e(date_out($fam['card_ok'])) . ')' : '' ?></label> <button class="sec">עדכון</button></form></div>
</div>
<?php endif; ?>
<?php if (in_array($u['role'], ['admin', 'secretary'], true) && nedarim_ready()): $nl = nedarim_links([$id])[$id] ?? []; $nw = nedarim_family_monthly($id); ?>
<div class="card"><h2>נדרים פלוס</h2>
  <?php if (isset($_GET['nmsg'])) echo '<p class="' . (str_starts_with((string)$_GET['nmsg'], '✓') ? 'ok' : 'er') . '">' . e(mb_substr((string)$_GET['nmsg'], 0, 300)) . '</p>'; ?>
  <?php if (!$nl): ?><p class="mu">אין הוראת קבע משויכת לתיק. אפשר למשוך ולשייך הוראות בדף <a href="nedarim_orders.php">נדרים פלוס (גבייה)</a>.</p>
  <?php else: ?><div class="sc"><table><tr><th>סוג</th><th>הוראה</th><th>סכום בנדרים פלוס</th><th>נדרש לפי שכר לימוד</th><th></th></tr>
  <?php foreach ($nl as $r): $nd = abs($nw - (float)$r['amount']) > 0.004; ?>
  <tr><td><?= $r['kind'] === 'bank' ? 'הוראת קבע בנקאית' : 'הוראת קבע באשראי' ?><?= $r['kind'] === 'card' && $r['last4'] !== '' ? ' (' . e($r['last4']) . ')' : '' ?></td><td><?= (int)$r['keva_id'] ?></td><td class="n"><?= e(money($r['amount'])) ?></td><td class="n"><?= e(money($nw)) ?></td>
  <td><?php if (count($nl) > 1): ?><form method="post" action="nedarim_orders.php" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="push"><input type="hidden" name="back" value="family"><input type="hidden" name="kind" value="<?= e($r['kind']) ?>"><input type="hidden" name="keva" value="<?= (int)$r['keva_id'] ?>"><input name="amt" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format((float)$r['amount'], 2, '.', ''), '0'), '.')) ?>" size="6" aria-label="סכום חדש"> <button data-confirm="לעדכן בנדרים פלוס את סכום ההוראה הזו? הסכום החדש יחויב בחיוב הבא.">עדכון</button></form>
  <?php elseif ($nd): ?><form method="post" action="nedarim_orders.php"><?= csrf_field() ?><input type="hidden" name="act" value="push"><input type="hidden" name="back" value="family"><input type="hidden" name="kind" value="<?= e($r['kind']) ?>"><input type="hidden" name="keva" value="<?= (int)$r['keva_id'] ?>"><button data-confirm="לעדכן בנדרים פלוס את סכום ההוראה מ-<?= e(money($r['amount'])) ?> ל-<?= e(money($nw)) ?>? הסכום החדש יחויב בחיוב הבא.">עדכון בנדרים פלוס ל-<?= e(money($nw)) ?></button></form><?php else: ?><span class="ok">מסונכרן ✓</span><?php endif; ?></td></tr>
  <?php endforeach; ?></table></div>
  <?php if (count($nl) > 1): $tot = array_sum(array_map(fn($x) => (float)$x['amount'], $nl)); ?><p class="<?= abs($tot - $nw) < 0.005 ? 'ok' : 'er' ?>">סה"כ בנדרים פלוס: <?= e(money($tot)) ?> · נדרש לפי שכר לימוד: <?= e(money($nw)) ?></p><?php endif; ?>
  <?php endif; ?>
  <?php $np = nedarim_payers($id); ?>
  <?php if ($u['role'] === 'admin'): ?>
  <details class="sec"><summary>הקמת הוראת קבע בנקאית חדשה</summary>
    <p class="mu">פרטי הבנק נשלחים ישירות לנדרים פלוס ואינם נשמרים במערכת. לאחר ההקמה נדרים פלוס שולחים טופס הרשאה למייל, וצריך לפקס אותו לסניף הבנק (או לסמן שהטופס כבר חתום או שהבנק כבר אישר).</p>
    <form method="post" action="nedarim.php" enctype="multipart/form-data" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="newbank"><input type="hidden" name="fid" value="<?= $id ?>">
      <label>משלם<select name="payer"><?php foreach ($np as $k => $pp) echo '<option value="' . e($k) . '">' . e($pp['label'] . ': ' . $pp['name']) . '</option>'; ?><option value="">אחר (למלא ידנית)</option></select></label>
      <label>שם (אם שונה)<input name="name" maxlength="50"></label><label>ת"ז (אם שונה)<input name="zeout" inputmode="numeric" maxlength="9"></label>
      <label>בנק<input name="bank" inputmode="numeric" maxlength="2" size="3" required></label><label>סניף<input name="agency" inputmode="numeric" maxlength="3" size="4" required></label><label>חשבון<input name="account" inputmode="numeric" maxlength="9" required autocomplete="off"></label>
      <label>יום גבייה<select name="day"><?php foreach (NEDARIM_BANK_DAYS as $dd) echo '<option>' . $dd . '</option>'; ?></select></label>
      <label>סכום חודשי (₪)<input name="amount" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format($nw, 2, '.', ''), '0'), '.')) ?>" required></label>
      <label>מספר חיובים (ריק = ללא הגבלה)<input name="tashlumim" inputmode="numeric" maxlength="3" size="4"></label>
      <label>טופס הרשאה<select name="status"><option value="2">טופס פיזי חתום (יש לנו)</option><option value="3">כבר אושר בבנק</option><option value="1">חתימה דיגיטלית (תמונת חתימה)</option></select></label>
      <label>תמונת חתימה (לחתימה דיגיטלית, PNG/JPG עד 500KB)<input type="file" name="sign" accept="image/png,image/jpeg"></label>
      <button data-confirm="להקים הוראת קבע בנקאית בנדרים פלוס לתיק הזה?">הקמה בנדרים פלוס</button>
    </form></details>
  <?php if (nedarim_card_ready()): ?>
  <details class="sec"><summary>הקמת הוראת קבע באשראי חדשה</summary>
    <p class="mu">לאחר הלחיצה נפתח חלון מאובטח של נדרים פלוס להקלדת פרטי הכרטיס. הפרטים לא עוברים דרך המערכת ולא נשמרים בה.</p>
    <form method="post" action="nedarim_card.php" class="bar"><?= csrf_field() ?><input type="hidden" name="fid" value="<?= $id ?>">
      <label>משלם<select name="payer"><?php foreach ($np as $k => $pp) echo '<option value="' . e($k) . '">' . e($pp['label'] . ': ' . $pp['name']) . '</option>'; ?><option value="">אחר (למלא ידנית)</option></select></label>
      <label>שם (אם שונה)<input name="name" maxlength="50"></label><label>ת"ז (אם שונה)<input name="zeout" inputmode="numeric" maxlength="9"></label>
      <label>סכום חודשי (₪)<input name="amount" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format($nw, 2, '.', ''), '0'), '.')) ?>" required></label>
      <label>מספר חיובים (ריק = ללא הגבלה)<input name="months" inputmode="numeric" maxlength="3" size="4"></label>
      <label>חיוב ראשון<input name="start" value="<?= e(date('d/m/Y', strtotime('+1 day'))) ?>" required></label>
      <button>המשך לפרטי הכרטיס</button>
    </form></details>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php notes_card(array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name']], $studs), 'family.php?id=' . $id); ?>
<?php sec_open('pay', 'רישום תשלום והיסטוריה', count($pays) . ' תשלומים · שולם ' . money($sum['paid']), '₪'); ?>
  <form method="post" class="bar"><?= csrf_field() ?><?= once_field('payment') ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="add_payment">
    <label>סכום (₪)<input name="amount" inputmode="decimal" required></label>
    <label>תאריך<input name="paid_on" value="<?= e(date('d/m/Y')) ?>" required></label>
    <label>אמצעי<select name="method"><?php foreach (PAY_METHODS as $k => $v) if ($k !== 'payer') echo '<option value="' . $k . '"' . ($fam['method'] === $k ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select></label>
    <label>עבור<select name="target"><option value="tuition">שכר לימוד</option><?php foreach ($charges as $c) if (!$c['voided_at']) echo '<option value="c' . (int)$c['id'] . '">' . e($c['label']) . '</option>'; ?></select></label>
    <label>חודש (לשכר לימוד)<select name="for_month"><option value="0">אוטומטי – לפי הסדר</option><?php foreach (SCHOOL_MONTHS as $k => $v) if ($k <= (int)$fam['months']) echo '<option value="' . $k . '">' . e($v) . '</option>'; ?></select></label>
    <label>אסמכתא / מס׳ צ׳ק<input name="ref" maxlength="60"></label>
    <label>הערה<input name="note" maxlength="255"></label>
    <button>רישום</button>
  </form>
  <p class="mu" id="pvbox" data-url="family.php?id=<?= $id ?>&pv=1" aria-live="polite"></p>
  <p class="mu">לא מקלידים מספרי כרטיס אשראי. החיוב עצמו מתבצע בנדרים פלוס, ופה נרשם רק שהתשלום התקבל.</p>
  <div class="sc"><table><tr><th>תאריך</th><th>סכום</th><th>אמצעי</th><th>עבור</th><th>אסמכתא</th><th>הערה</th><th>נרשם ע״י</th><th></th></tr>
  <?php foreach ($pays as $p): $v = $p['voided_at'] !== null; ?>
    <tr class="<?= $v ? 'void' : '' ?>"><td><?= e(date_out($p['paid_on'])) ?></td><td><?= e(money($p['amount'])) ?></td><td><?= e(method_label($p['method'])) ?></td>
    <td><?= $p['charge_id'] ? e($chargeNames[$p['charge_id']] ?? 'חיוב') : 'שכר לימוד' . ($p['for_month'] ? ' – ' . e(SCHOOL_MONTHS[(int)$p['for_month']] ?? '') : '') ?></td>
    <td><?= e($p['ref']) ?></td><td><?= e($p['note']) ?></td><td><?= e($p['who'] ?? '') ?></td>
    <td><?php if ($v): ?><span class="mu">בוטל</span><?php else: ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="void_payment"><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>"><button class="sec">ביטול</button></form><?php endif; ?></td></tr>
  <?php endforeach; if (!$pays) echo '<tr><td colspan="8" class="mu">עדיין לא נרשמו תשלומים.</td></tr>'; ?>
  </table></div>
<?php sec_close(); ?>
<?php $rem = rem_family_rows($id); $remAct = count(array_filter($rem, fn($x) => $x['status'] === 'active')); $remMail = rem_email((int)$u['id']);
sec_open('rem', 'תזכורות', $remAct ? $remAct . ' פעילות' : 'להזכיר למשפחה או להתקשר', $remAct ? '🔴' : '🔔'); ?>
<?php if (!rem_ready()): ?><p class="aptn">כדי להפעיל תזכורות יש להריץ "עדכון מסד נתונים" (תחזוקה).</p><?php else: ?>
<?php foreach ($rem as $r): $act = $r['status'] === 'active'; ?>
  <div class="rem<?= $act ? '' : ' rd' ?><?= $r['last_err'] !== '' ? ' rx' : '' ?>">
    <div class="rt"><span class="rb" aria-hidden="true">!!</span><b><?= e($r['title']) ?></b><span class="rw"><?= e(rem_when($r)) ?></span></div>
    <?php if ($r['body'] !== ''): ?><p class="rbd"><?= nl2br(e($r['body'])) ?></p><?php endif; ?>
    <div class="rm"><?php if ($act): ?><span>הבאה: <b><?= e(date_out($r['next_at'])) ?></b></span><?php else: ?><span><?= $r['status'] === 'off' ? 'בוטלה' : 'נשלחה' ?></span><?php endif; ?>
      <span>נוצרה ע"י <?= e((string)$r['who']) ?></span><?php if (rem_has_rcpt() && trim((string)($r['rcpt'] ?? '')) !== ''): ?><span>נשלחת אל: <?= e(rem_rcpt_names($r)) ?></span><?php endif; ?><?php if ($r['sent_count']): ?><span>נשלחה <?= (int)$r['sent_count'] ?> פעמים<?= $r['last_sent_at'] ? ' · לאחרונה ' . e(date_out($r['last_sent_at'])) : '' ?></span><?php endif; ?>
      <?php if ($r['last_err'] !== ''): ?><span class="er">⚠ לא נשלחה: <?= e($r['last_err']) ?></span><?php endif; ?></div>
    <?php if ($act): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
      <button name="act" value="rem_now" class="sec">שלחי לי בדיקה</button> <button name="act" value="rem_off" class="dg" data-confirm="לבטל את התזכורת?">ביטול</button></form><?php endif; ?>
  </div>
<?php endforeach; if (!$rem) echo '<p class="mu">אין תזכורות לתיק הזה.</p>'; ?>
<form method="post" class="remf"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="rem_add">
  <h3>תזכורת חדשה</h3>
  <label>כותרת המייל<input name="title" maxlength="150" value="<?= e('תזכורת גבייה – משפחת ' . $fam['name']) ?>" required></label>
  <label>תוכן המייל<textarea name="body" rows="4" maxlength="3000"><?= e('להתקשר למשפחה ' . $fam['name'] . ' ולשאול מה עם התשלום.') ?></textarea></label>
  <fieldset class="rk"><legend>מתי להזכיר?</legend>
    <label class="opt"><input type="radio" name="kind" value="once" checked> <span>פעם אחת בתאריך</span> <input type="date" name="date" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" min="<?= e(date('Y-m-d')) ?>"></label>
    <label class="opt"><input type="radio" name="kind" value="monthly"> <span>כל חודש ביום</span> <input type="number" name="dom" min="1" max="31" value="5" class="n3"> <span>עד תאריך (לא חובה)</span> <input type="date" name="until"></label>
  </fieldset>
  <?php if (rem_has_rcpt()): $ru = rem_users(); ?>
  <fieldset class="rk"><legend>למי לשלוח?</legend><input type="hidden" name="rcpt_form" value="1">
    <?php foreach ($ru as $uid => [$un, $um]): $self = $uid === (int)$u['id']; ?>
    <label class="opt"><input type="checkbox" name="rcpt[]" value="<?= $uid ?>"<?= $self && $um !== '' ? ' checked' : '' ?><?= $um === '' ? ' disabled' : '' ?>> <span><?= e($un) ?><?= $self ? ' (אני)' : '' ?></span> <?= $um !== '' ? '<bdi dir="ltr" class="mu">' . e($um) . '</bdi>' : '<span class="mu">אין כתובת מייל (אפשר להגדיר ב<a href="security.php">אבטחה</a>)</span>' ?></label>
    <?php endforeach; ?>
    <p class="mu">אפשר לבחור אחת או יותר: אותי, אחרות מהצוות, או שילוב. הכותרת תקבל סימני קריאה אדומים ❗❗ כדי שתבלוט בתיבת הדואר.</p>
  </fieldset>
  <?php elseif ($remMail): ?><p class="mu">התזכורת תישלח למייל שלך: <bdi dir="ltr"><?= e($remMail) ?></bdi>. הכותרת תקבל סימני קריאה אדומים ❗❗ כדי שתבלוט בתיבת הדואר.</p>
  <?php else: ?><p class="aptn">אין כתובת מייל בחשבון שלך, ולכן התזכורת לא תישלח. אפשר להגדיר אותה ב<a href="security.php">אבטחה</a>.</p><?php endif; ?>
  <button>יצירת תזכורת</button>
</form>
<?php endif; sec_close(); ?>
<?php sec_open('set', 'הגדרות גבייה', money($fam['monthly']) . ' לחודש · ' . (int)$fam['months'] . ' חודשים · ' . payer_label($fam), '⚙'); ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="_snap" value="<?= e($famSnap !== '' ? $famSnap : snap_make($fam)) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="save">
  <div class="fg">
    <label>שם משפחה<input name="name" maxlength="120" value="<?= e($fam['name']) ?>" required></label>
    <label>תעריף חודשי למשפחה (₪)<input name="monthly" inputmode="decimal" value="<?= e((float)$fam['monthly'] == 0 ? '0' : rtrim(rtrim((string)$fam['monthly'], '0'), '.')) ?>"></label>
    <label>מספר חודשים (מספטמבר ואילך)<select name="months"><?php foreach (SCHOOL_MONTHS as $k => $v) echo '<option value="' . $k . '"' . ((int)$fam['months'] === $k ? ' selected' : '') . '>' . $k . ' (ספטמבר–' . e($v) . ')</option>'; ?></select></label>
    <p class="mu">תלמידה שמשלמת רק חלק מהחודשים: בוחרים כאן את מספר החודשים (למשל 8 = ספטמבר–אפריל). אם החודשים שלא משלמים אינם בסוף התקופה, משאירים 10 ומסמנים בכרטיס "לא רלוונטי" לכל חודש שפטור.</p>
    <label>צורת תשלום<select name="method"><option value="">לא נקבע</option><?php foreach (PAY_METHODS as $k => $v) echo '<option value="' . $k . '"' . ($fam['method'] === $k ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select></label>
    <label>יום גבייה בחודש<input name="collect_day" inputmode="numeric" maxlength="2" value="<?= e((string)($fam['collect_day'] ?? '')) ?>"></label>
    <label>מי משלם<select name="payer"><?php
      $cur = $fam['payer_kind'] === 'org' && $fam['payer_id'] ? 'p:' . (int)$fam['payer_id'] : $fam['payer_kind'];
      if ($divorced) { echo '<option value="parents"' . ($cur === 'parents' ? ' selected' : '') . '>לא נבחר (הורים גרושים)</option>';
        foreach (['father', 'mother'] as $k) echo '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . e(PAYER_KINDS[$k]) . '</option>'; }
      else echo '<option value="parents"' . ($cur === 'parents' || $cur === 'father' || $cur === 'mother' ? ' selected' : '') . '>הורים</option>';
      foreach ($payers as $p) echo '<option value="p:' . (int)$p['id'] . '"' . ($cur === 'p:' . (int)$p['id'] ? ' selected' : '') . '>' . e($p['name']) . '</option>'; ?></select></label>
    <label>הנחה / סיבה<input name="discount_note" maxlength="255" value="<?= e($fam['discount_note']) ?>" placeholder="למשל: הנחת אחיות"></label>
  </div>
  <button>שמירה</button> <a class="btn sec" href="collection.php">חזרה לגבייה</a>
</form>
<?php sec_close(); ?>
<?php sec_open('stu', 'תלמידות בתיק', count($studs) . ' תלמידות', '☺'); ?>
  <div class="sc"><table><tr><th>שם</th><th>כיתה</th><th>אב</th><th>אם</th><th></th></tr>
  <?php foreach ($studs as $s): ?>
    <tr><td><a href="student.php?id=<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a></td><td><?= e($s['grade']) ?></td>
    <td><?= e(trim($s['f_name'] . ' ' . fmt_phone((string)$s['f_phone']))) ?></td><td><?= e(trim($s['m_name'] . ' ' . fmt_phone((string)$s['m_phone']))) ?></td>
    <td><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="remove_student"><input type="hidden" name="student_id" value="<?= (int)$s['id'] ?>"><button class="sec">הסרה מהתיק</button></form></td></tr>
  <?php endforeach; if (!$studs) echo '<tr><td colspan="5" class="mu">אין תלמידות בתיק.</td></tr>'; ?>
  </table></div>
  <form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="add_student">
    <label>צירוף תלמידה לתיק<select name="student_id" required><option value="">בחרי…</option><?php foreach ($free as $s) echo '<option value="' . (int)$s['id'] . '">' . e($s['name'] . ' (' . $s['grade'] . ')') . '</option>'; ?></select></label>
    <button>צירוף</button></form>
<?php sec_close(); ?>
<?php sec_open('chg', 'חיובים נוספים', 'ספרים, סיור, חוגים · ' . count($charges) . ' חיובים', '＋'); ?>
  <form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="add_charge">
    <label>סוג<select name="kind"><?php foreach (CHARGE_KINDS as $k => $v) echo '<option value="' . $k . '">' . e($v) . '</option>'; if ($cc = charge_cats_custom()) { echo '<optgroup label="קטגוריות נוספות">'; foreach ($cc as $v) echo '<option value="c:' . e($v) . '">' . e($v) . '</option>'; echo '</optgroup>'; } ?></select></label>
    <label>תיאור<input name="label" maxlength="100" placeholder="אופציונלי"></label>
    <label>סכום (₪)<input name="amount" inputmode="decimal" required></label>
    <button>הוספת חיוב</button></form>
  <div class="sc"><table><tr><th>חיוב</th><th>סכום</th><th>הנחה</th><th>שולם</th><th>סימון</th><th></th></tr>
  <?php foreach ($charges as $c): $v = $c['voided_at'] !== null; $mkl = ['' => '', 'w' => 'בטיפול', 'r' => 'החזר', 'n' => 'לא רלוונטי'][$c['mark']] ?? ''; ?>
    <tr class="<?= $v ? 'void' : '' ?>"><td><?= e($c['label']) ?></td><td><?= e(money($c['amount'])) ?></td><td><?= (float)$c['disc_amt'] > 0 ? e('−' . money($c['disc_amt'])) . ($c['disc_by'] !== '' || $c['disc_note'] !== '' ? ' <span class="mu">' . e(trim($c['disc_by'] . ' ' . $c['disc_note'])) . '</span>' : '') : '' ?></td><td><?= e(money($c['paid'])) ?></td><td><?= e($mkl) ?></td>
    <td><?php if ($v): ?><span class="mu">בוטל</span><?php else: ?>
      <details class="ced"><summary class="btn sec">עריכה</summary>
      <form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="charge_edit"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>">
        <label>סכום (₪)<input name="amount" inputmode="decimal" value="<?= e(rtrim(rtrim((string)$c['amount'], '0'), '.')) ?>" required></label>
        <label>הנחה (₪)<input name="disc_amt" inputmode="decimal" value="<?= (float)$c['disc_amt'] > 0 ? e(rtrim(rtrim((string)$c['disc_amt'], '0'), '.')) : '' ?>"></label>
        <label>מי אישרה<input name="disc_by" maxlength="100" value="<?= e($c['disc_by']) ?>"></label>
        <label>הערה<input name="disc_note" maxlength="255" value="<?= e($c['disc_note']) ?>"></label>
        <label>סימון<select name="mark"><?php foreach (['' => 'ללא', 'w' => 'בטיפול', 'r' => 'החזר', 'n' => 'לא רלוונטי'] as $k => $t) echo '<option value="' . $k . '"' . ($c['mark'] === $k ? ' selected' : '') . '>' . e($t) . '</option>'; ?></select></label>
        <button>שמירה</button></form></details>
      <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="act" value="void_charge"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><button class="dg" data-confirm="לבטל את החיוב?">ביטול חיוב</button></form><?php endif; ?></td></tr>
  <?php endforeach; if (!$charges) echo '<tr><td colspan="6" class="mu">אין חיובים נוספים.</td></tr>'; ?>
  </table></div>
<?php sec_close(); ?>
<?php page_foot();
