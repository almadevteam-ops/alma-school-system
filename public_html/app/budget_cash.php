<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']);
$msg = ''; $err = '';
if (!cash_ready()) { page_head(CASH_NAME); echo '<h1>' . e(CASH_NAME) . '</h1><p class="aptn">כדי להפעיל את הקופה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$pdo = db(); $f = budget_filters(); $range = $f['range'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  $date = date_in((string)($_POST['date'] ?? '')) ?? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['date'] ?? '')) ? (string)$_POST['date'] : null);
  $amt = money_in((string)($_POST['amount'] ?? ''));
  if ($act === 'in' || $act === 'out') {
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 250);
    if ($date === null) $err = 'נא לבחור תאריך.';
    elseif ($amt === null || $amt <= 0) $err = 'נא להזין סכום גדול מאפס.';
    elseif ($act === 'in') {
      $src = (string)($_POST['source'] ?? '');
      if (!isset(CASH_IN_SOURCES[$src])) $err = 'נא לבחור מקור הכנסה.';
      elseif ($src === 'tuition') {   // שכר לימוד: נרשם בגבייה (תשלום במזומן), ולכן מופיע גם בכרטיס הגבייה של התיק
        $fid = (int)($_POST['family'] ?? 0); $fm = (int)($_POST['month'] ?? 0);
        $ok = $pdo->prepare('SELECT COUNT(*) FROM families WHERE id = ?'); $ok->execute([$fid]);
        if (!$ok->fetchColumn()) $err = 'נא לבחור את התיק (התלמידה) ששילמה.';
        else {
          $pdo->prepare('INSERT INTO payments (family_id, charge_id, for_month, amount, paid_on, method, ref, note, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$fid, null, ($fm >= 1 && $fm <= 12) ? $fm : null, $amt, $date, 'cash', '', $note !== '' ? $note : 'נרשם בקופת עלמא', $u['id'], now()]);
          audit('payment_add', 'family', (string)$fid, "$amt cash" . ($fm ? " חודש $fm" : '') . ' · מקופת עלמא'); $msg = 'שכר הלימוד נרשם, ומופיע גם בכרטיס הגבייה של התיק.';
        }
      } else {
        $party = mb_substr(trim((string)($_POST['party'] ?? '')), 0, 150);
        $pdo->prepare("INSERT INTO cash_entries (entry_date, kind, party, source, amount, note, created_by, created_at) VALUES (?,?,?,?,?,?,?,?)")->execute([$date, 'in', $party, $src, $amt, $note, $u['id'], now()]);
        audit('cash_add', 'cash', (string)$pdo->lastInsertId(), 'הכנסה ' . (CASH_IN_SOURCES[$src]) . ' ' . $amt . ($party !== '' ? ' · ' . $party : '')); $msg = 'ההכנסה נרשמה.';
      }
    } else {
      $party = mb_substr(trim((string)($_POST['party'] ?? '')), 0, 150); $cat = mb_substr(trim((string)($_POST['cat'] ?? '')), 0, 100);
      if ($party === '') $err = 'נא למלא למי שולם.';
      else {
        $pdo->prepare("INSERT INTO cash_entries (entry_date, kind, party, category, amount, note, has_doc, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?)")->execute([$date, 'out', $party, $cat, $amt, $note, isset($_POST['doc']) ? 1 : 0, $u['id'], now()]);
        audit('cash_add', 'cash', (string)$pdo->lastInsertId(), 'הוצאה ' . $party . ' ' . $amt); $msg = 'ההוצאה נרשמה.';
      }
    }
  } elseif ($act === 'void') {
    $k = (string)($_POST['key'] ?? ''); $id = (int)substr($k, 1);
    if ($k !== '' && $k[0] === 'p') { $q = $pdo->prepare('UPDATE payments SET voided_at = ?, voided_by = ? WHERE id = ? AND method = \'cash\' AND voided_at IS NULL'); $q->execute([now(), $u['id'], $id]); if ($q->rowCount()) { audit('payment_void', 'family', (string)(int)($_POST['fid'] ?? 0), 'תשלום ' . $id . ' · מקופת עלמא'); $msg = 'התשלום בוטל, גם בכרטיס הגבייה (נשמר ביומן).'; } }
    elseif ($k !== '' && $k[0] === 'c') { $q = $pdo->prepare('UPDATE cash_entries SET voided_at = ?, voided_by = ? WHERE id = ? AND voided_at IS NULL'); $q->execute([now(), $u['id'], $id]); if ($q->rowCount()) { audit('cash_del', 'cash', (string)$id, 'ביטול רישום'); $msg = 'הרישום בוטל (נשמר ביומן).'; } }
  } elseif ($act === 'open') {
    $ca = trim((string)($_POST['cash_open'] ?? '')); $ba = trim((string)($_POST['bank_open'] ?? '')); $bd = (string)($_POST['bank_date'] ?? '');
    $cv = $ca === '' ? 0.0 : money_in($ca); $bv = $ba === '' ? null : money_in($ba);
    if ($cv === null || ($ba !== '' && $bv === null)) $err = 'הסכומים צריכים להיות מספרים.';
    else {
      setting_set('cash_open_amount', (string)$cv, (string)$u['username']);
      if ($bv !== null) { setting_set('bank_open_amount', (string)$bv, (string)$u['username']); setting_set('bank_open_date', preg_match('/^\d{4}-\d{2}-\d{2}$/', $bd) ? $bd : '', (string)$u['username']); }
      audit('cash_open', 'cash', '', 'קופה ' . $cv . ($bv !== null ? ' · בנק ' . $bv . ' ליום ' . $bd : '')); $msg = 'יתרות הפתיחה נשמרו.';
    }
  }
}
[$from, $to] = $range ? [$range[0], $range[1]] : [null, null];
$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$inc = cash_income($from, $to); $exp = cash_expenses($from, $to);
if ($q !== '') {
  $inc = array_values(array_filter($inc, fn($r) => mb_strpos(mb_strtolower($r['who'] . ' ' . $r['source'] . ' ' . $r['note'] . ' ' . $r['amount'] . ' ' . $r['date']), $q) !== false));
  $exp = array_values(array_filter($exp, fn($r) => mb_strpos(mb_strtolower($r['party'] . ' ' . $r['category'] . ' ' . $r['note'] . ' ' . $r['amount'] . ' ' . $r['entry_date']), $q) !== false));
}
$sumIn = array_sum(array_column($inc, 'amount')); $sumOut = array_sum(array_map(fn($r) => (float)$r['amount'], $exp));
$bySrc = []; foreach ($inc as $r) { $k = explode(' · ', $r['source'])[0]; $bySrc[$k] = ($bySrc[$k] ?? 0) + $r['amount']; }
$cashNow = cash_balance(); $bank = bank_balance();
$fams = $pdo->query("SELECT f.id, f.name, (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') FROM students s WHERE s.family_id = f.id AND s.archived_at IS NULL) studs FROM families f ORDER BY f.name")->fetchAll();
$cats = budget_cats();
page_head(CASH_NAME);
?>
<h1><?= e(CASH_NAME) ?> <span class="mu">· הכנסות והוצאות במזומן</span></h1>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<?= cash_status_cards() ?>
<form method="get" class="bar auto card np"><?= budget_year_select($f) ?><label>חיפוש<input type="search" name="q" value="<?= e((string)($_GET['q'] ?? '')) ?>" placeholder="שם, מקור, סכום, תאריך…"></label><button>חיפוש</button></form>
<div class="tiles">
  <div class="tile"><span class="mu">הכנסות בתקופה</span><b class="ok"><?= e(budget_money0($sumIn)) ?></b></div>
  <div class="tile"><span class="mu">הוצאות בתקופה</span><b><?= e(budget_money0($sumOut)) ?></b></div>
  <div class="tile"><span class="mu">נטו בתקופה</span><b class="<?= $sumIn - $sumOut < 0 ? 'er' : 'ok' ?>"><?= e(budget_money0($sumIn - $sumOut)) ?></b></div>
  <div class="tile"><span class="mu">יתרה בקופה כעת</span><b class="<?= $cashNow < 0 ? 'er' : 'ok' ?>"><?= e(budget_money0($cashNow)) ?></b></div>
</div>
<?php if ($bySrc): ?><p class="mu">הכנסות לפי מקור: <?php foreach ($bySrc as $k => $v) echo '<span class="chip">' . e($k) . ' ' . e(budget_money0($v)) . '</span> '; ?></p><?php endif; ?>
<div class="cashgrid">
<section>
<h2>הכנסות (<?= count($inc) ?>)</h2>
<form method="post" class="card bar np cashf"><?= csrf_field() ?><input type="hidden" name="act" value="in">
  <label>תאריך<input type="date" name="date" value="<?= date('Y-m-d') ?>" required></label>
  <label>מקור ההכנסה<select name="source" id="cashsrc"><?php foreach (CASH_IN_SOURCES as $k => $l) echo '<option value="' . $k . '">' . e($l) . '</option>'; ?></select></label>
  <label class="cs-tuition">התיק ששילם<select name="family"><option value="">— בחרי תיק —</option><?php foreach ($fams as $x) echo '<option value="' . (int)$x['id'] . '">' . e($x['name'] . ($x['studs'] ? ' · ' . $x['studs'] : '')) . '</option>'; ?></select></label>
  <label class="cs-tuition">עבור חודש<select name="month"><option value="">ללא</option><?php foreach (SCHOOL_MONTHS as $m => $nm) echo '<option value="' . $m . '">' . e($nm) . '</option>'; ?></select></label>
  <label class="cs-other">מי שילם / מאת<input name="party" maxlength="150" placeholder="למשל: תורם, שם הארגון"></label>
  <label>סכום (₪)<input name="amount" inputmode="decimal" required size="8"></label>
  <label>הערה<input name="note" maxlength="250"></label>
  <button>הוספת הכנסה</button></form>
<div class="card sc stk"><table><tr><th>תאריך</th><th>מקור</th><th>ממי</th><th>סכום</th><th>נרשם ע"י</th><th></th></tr>
<?php foreach ($inc as $r): ?><tr><td class="n"><?= e(date('d/m/Y', strtotime($r['date']))) ?></td><td><?= e($r['source']) ?><?= $r['month'] ? ' · ' . e(SCHOOL_MONTHS[$r['month']] ?? '') : '' ?></td>
  <td><?= $r['family_id'] ? '<a href="family.php?id=' . (int)$r['family_id'] . '" title="לכרטיס הגבייה">' . e($r['who']) . '</a>' : e($r['who']) ?><?= $r['note'] !== '' ? ' <span class="mu">' . e($r['note']) . '</span>' : '' ?></td>
  <td class="n ok"><bdi dir="ltr">+<?= e(budget_money($r['amount'])) ?></bdi></td><td><?= e($r['by']) ?></td>
  <td class="np"><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="void"><input type="hidden" name="key" value="<?= e($r['key']) ?>"><input type="hidden" name="fid" value="<?= (int)$r['family_id'] ?>"><button class="dg" data-confirm="<?= $r['sync'] ? 'לבטל את התשלום? הוא יבוטל גם בכרטיס הגבייה.' : 'לבטל את הרישום?' ?>">ביטול</button></form></td></tr>
<?php endforeach; if (!$inc) echo '<tr><td colspan="6" class="mu">אין הכנסות בתקופה.</td></tr>'; ?></table></div>
<p class="mu">תשלומי שכר לימוד במזומן שנרשמים בכרטיס הגבייה מופיעים כאן אוטומטית, ושכר לימוד שנרשם כאן מופיע בכרטיס הגבייה.</p>
</section>
<section>
<h2>הוצאות (<?= count($exp) ?>)</h2>
<form method="post" class="card bar np cashf"><?= csrf_field() ?><input type="hidden" name="act" value="out">
  <label>תאריך<input type="date" name="date" value="<?= date('Y-m-d') ?>" required></label>
  <label>למי שולם<input name="party" maxlength="150" required></label>
  <label>קטגוריה<select name="cat"><option value="">— ללא —</option><?php foreach ($cats as $c) echo '<option>' . e($c) . '</option>'; ?></select></label>
  <label>סכום (₪)<input name="amount" inputmode="decimal" required size="8"></label>
  <label>הערה<input name="note" maxlength="250"></label>
  <label class="chk"><input type="checkbox" name="doc" value="1"> יש חשבונית / קבלה</label>
  <button>הוספת הוצאה</button></form>
<div class="card sc stk"><table><tr><th>תאריך</th><th>שולם ל</th><th>קטגוריה</th><th>סכום</th><th>מסמך</th><th>נרשם ע"י</th><th></th></tr>
<?php foreach ($exp as $r): ?><tr><td class="n"><?= e(date('d/m/Y', strtotime($r['entry_date']))) ?></td><td><?= e($r['party']) ?><?= $r['note'] !== '' ? ' <span class="mu">' . e($r['note']) . '</span>' : '' ?></td><td><?= e($r['category']) ?></td>
  <td class="n"><bdi dir="ltr">-<?= e(budget_money($r['amount'])) ?></bdi></td><td><?= $r['has_doc'] ? '✓' : '<span class="mu">חסר</span>' ?></td><td><?= e((string)$r['by_name']) ?></td>
  <td class="np"><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="void"><input type="hidden" name="key" value="c<?= (int)$r['id'] ?>"><button class="dg" data-confirm="לבטל את הרישום?">ביטול</button></form></td></tr>
<?php endforeach; if (!$exp) echo '<tr><td colspan="7" class="mu">אין הוצאות בתקופה.</td></tr>'; ?></table></div>
</section>
</div>
<details class="card"><summary>יתרות פתיחה</summary>
<p class="mu">כדי שמצב הקופה יהיה נכון, מזינים פעם אחת כמה היה בקופה וכמה היה בבנק בתאריך מסוים. מאותו יום המערכת מחשבת לבד לפי התנועות.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="open"><?php [$bo, $bd] = cash_bank_open(); ?>
  <label>יתרה בקופה (מזומן) בתחילת המעקב<input name="cash_open" inputmode="decimal" value="<?= e((string)cash_open_amount()) ?>"></label>
  <label>יתרה בבנק<input name="bank_open" inputmode="decimal" value="<?= setting_get('bank_open_amount', '') === '' ? '' : e((string)$bo) ?>"></label>
  <label>נכון לתאריך<input type="date" name="bank_date" value="<?= e($bd) ?>"></label>
  <button>שמירה</button></form></details>
<?php page_foot();
