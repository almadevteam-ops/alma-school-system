<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']); $who = (string)($u['name'] ?: $u['username']); $pdo = db();
if (!mail_ready() || !bpay_ready()) { page_head('חשבוניות ממייל'); echo '<h1>חשבוניות ממייל</h1><p class="aptn">כדי להפעיל את הדף יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
if (isset($_GET['f'])) {   // צפייה בקובץ שנשאב (לפני שיוך)
  $st = $pdo->prepare("SELECT * FROM mail_docs WHERE id = ? AND status IN ('new','check')"); $st->execute([(int)$_GET['f']]); $d = $st->fetch(); $p = $d ? bdoc_dir() . '/' . basename((string)$d['stored']) : '';
  if (!$d || !is_file($p)) { http_response_code(404); exit('לא נמצא'); }
  header('Content-Type: ' . $d['mime']); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox"); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string)$d['orig_name'])); header('Content-Length: ' . filesize($p)); readfile($p); exit;
}
$msg = (string)($_GET['msg'] ?? ''); $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? ''); $id = (int)($_POST['id'] ?? 0);
  if ($act === 'add') {
    $em = mb_strtolower(trim((string)($_POST['email'] ?? ''))); $pw = preg_replace('/\s+/', '', (string)($_POST['pass'] ?? '')) ?? ''; $lb = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 80); $fo = mb_substr(trim((string)($_POST['folder'] ?? 'INBOX')) ?: 'INBOX', 0, 100);
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $err = 'כתובת המייל לא תקינה.';
    elseif (strlen($pw) < 8) $err = 'חסרה סיסמת אפליקציה (16 תווים שגוגל יוצרת).';
    else {
      try { [$h, $pt, $tl] = mail_host(); $im = new MiniImap($h, $pt, $tl); $ok = $im->login($em, $pw) && $im->select($fo); $im->close(); } catch (Throwable $t) { $ok = false; }
      if (!$ok) $err = 'ההתחברות נכשלה. בדוק שהמייל וסיסמת האפליקציה נכונים (לא הסיסמה הרגילה) ושיש אימות דו-שלבי בחשבון גוגל.';
      else { $pdo->prepare('INSERT INTO mail_accounts (label, email, pass_enc, folder, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE pass_enc = VALUES(pass_enc), folder = VALUES(folder), label = VALUES(label), active = 1, last_err = \'\'')->execute([$lb ?: $em, $em, enc_text($pw, 'mail:pass'), $fo, now()]); audit('mail_account', 'budget', '', 'חובר ' . $em . ' (סיסמה מוצפנת)'); redirect('budget_mail.php?msg=' . rawurlencode('התיבה חוברה. לוחצים "משיכה עכשיו" כדי לשאוב חשבוניות מהתאריך שהוגדר בכללי הסינון.') . '#accts'); }
    }
  } elseif ($act === 'pull') { [$n, $e, $more] = mail_sync($id); redirect('budget_mail.php?msg=' . rawurlencode($e !== '' ? '✗ ' . $e : 'נשאבו ' . $n . ' מסמכים חדשים.' . ($more ? ' יש עוד הודעות: לוחצים שוב "משיכה עכשיו".' : '')));
  } elseif ($act === 'rescan') { $pdo->prepare('UPDATE mail_accounts SET last_uid = 0, skip_excl = 0, skip_other = 0, auto_n = 0 WHERE id = ?')->execute([$id]); audit('mail_account', 'budget', (string)$id, 'סריקה מחדש'); redirect('budget_mail.php?msg=' . rawurlencode('הסריקה תתחיל מחדש מהתאריך שהוגדר. לוחצים "משיכה עכשיו". מסמכים שכבר טופלו לא יוכפלו.'));
  } elseif ($act === 'rules') {
    $dt = (string)($_POST['since'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) || !strtotime($dt)) $dt = '2026-09-01';
    foreach (['mail_kw_doc' => 'kw', 'mail_names_ours' => 'ours', 'mail_names_excl' => 'excl', 'mail_names_review' => 'review'] as $k => $f) setting_set($k, mb_substr(trim((string)($_POST[$f] ?? '')), 0, 500), $who);
    setting_set('mail_since', $dt, $who); audit('mail_rules', 'budget', '', 'עודכנו כללי סינון'); redirect('budget_mail.php?msg=' . rawurlencode('הכללים נשמרו. הם חלים על שאיבות חדשות; לסריקה מחדש של מה שכבר נשאב לוחצים "סריקה מחדש".') . '#rules');  } elseif ($act === 'toggle') { $pdo->prepare('UPDATE mail_accounts SET active = 1 - active WHERE id = ?')->execute([$id]); audit('mail_account', 'budget', (string)$id, 'הופעלה/הושבתה'); redirect('budget_mail.php');
  } elseif ($act === 'del') { $pdo->prepare('DELETE FROM mail_accounts WHERE id = ?')->execute([$id]); audit('mail_account', 'budget', (string)$id, 'הוסרה תיבה'); redirect('budget_mail.php?msg=' . rawurlencode('התיבה הוסרה. מסמכים שנשאבו נשארו.'));
  } elseif ($act === 'assign') {
    $tx = (int)($_POST['tx'] ?? 0) ?: (int)($_POST['tx2'] ?? 0);
    $q = $pdo->prepare("SELECT * FROM mail_docs WHERE id = ? AND status IN ('new','check')"); $q->execute([$id]); $d = $q->fetch();
    $t = $pdo->prepare('SELECT id, name FROM budget_tx WHERE id = ? AND is_income = 0'); $t->execute([$tx]); $tr = $t->fetch();
    if (!$d || !$tr) redirect('budget_mail.php?msg=' . rawurlencode('✗ המסמך או התנועה לא נמצאו (התנועה חייבת להיות הוצאה).'));
    if ((string)$d['stored'] === '') redirect('budget_mail.php?msg=' . rawurlencode('✗ אין קובץ מצורף למסמך הזה (רק קישור). יש לפתוח את הקישור, להוריד ולהעלות ידנית בתנועה, ואז למחוק מכאן.'));
    mail_attach($d, $tx, $who . ' (ממייל)');
    audit('mail_assign', 'budget', (string)$tx, $d['orig_name'] . ' · ' . $d['from_name']); redirect('budget_mail.php?msg=' . rawurlencode('החשבונית שויכה לתנועה "' . $tr['name'] . '".'));
  } elseif ($act === 'paid' || $act === 'unpaid') {   // שולם: עובר להוצאות. לא שולם: עובר לחלונית "לתשלום"
    $q = $pdo->prepare("SELECT * FROM mail_docs WHERE id = ? AND status IN ('new','check')"); $q->execute([$id]); $d = $q->fetch();
    $sup = mb_substr(trim((string)($_POST['supplier'] ?? '')), 0, 150); $am = budget_amount((string)($_POST['total'] ?? '')); $am = $am === null ? 0.0 : abs($am); $cat = (string)($_POST['category'] ?? ''); $dt = budget_date((string)($_POST['inv_date'] ?? ''));
    if (!$d || (string)$d['stored'] === '') redirect('budget_mail.php?msg=' . rawurlencode('✗ אין קובץ מצורף למסמך הזה (רק קישור). יש לפתוח את הקישור, להוריד ולהוסיף ידנית בדף "לתשלום", ואז למחוק מכאן.'));
    if ($sup === '' || $am <= 0) redirect('budget_mail.php?msg=' . rawurlencode('✗ יש למלא שם ספק וסכום.') . '#d' . $id);
    if (!in_array($cat, budget_cats(), true)) redirect('budget_mail.php?msg=' . rawurlencode('✗ יש לבחור קטגוריה.') . '#d' . $id);
    $pid = bpay_add(['supplier' => $sup, 'biz_id' => '', 'bank' => '', 'branch' => '', 'account' => '', 'ref' => '', 'inv_date' => $dt ?: substr((string)$d['msg_date'], 0, 10), 'due_date' => '', 'descr' => mb_substr((string)$d['subject'], 0, 300), 'category' => $cat, 'unit' => '', 'total' => $am], $who);
    $pdo->prepare("INSERT INTO budget_docs (tx_id, payable_id, kind, orig_name, stored, mime, size, created_by, created_at) VALUES (NULL,?,'inv',?,?,?,?,?,?)")->execute([$pid, $d['orig_name'], $d['stored'], $d['mime'], (int)$d['size'], mb_substr($who . ' (ממייל)', 0, 100), now()]);
    $pdo->prepare("UPDATE mail_docs SET status = 'assigned', handled_by = ?, handled_at = ? WHERE id = ?")->execute([$who, now(), $id]);
    audit('budget_pay_add', 'budget', (string)$pid, $sup . ' ' . $am . ' (ממייל)'); $m2 = 'החשבונית נוספה לחלונית "לתשלום".';
    if ($act === 'paid') { [$mm, $moved] = bpay_pay($pid, $am, $who); $m2 = $moved ? 'נרשמה כשולמה והועברה לרשימת ההוצאות (תנועות).' : $mm; }
    try { bdrive_after(); } catch (Throwable $t2) {}
    redirect('budget_mail.php?msg=' . rawurlencode($m2));
  } elseif ($act === 'delete') {
    $q = $pdo->prepare("SELECT stored FROM mail_docs WHERE id = ? AND status IN ('new','check')"); $q->execute([$id]); $d = $q->fetch();
    if ($d) { if ((string)$d['stored'] !== '') @unlink(bdoc_dir() . '/' . basename((string)$d['stored'])); $pdo->prepare("UPDATE mail_docs SET status = 'ignored', stored = '', handled_by = ?, handled_at = ? WHERE id = ?")->execute([$who, now(), $id]); audit('mail_ignore', 'budget', (string)$id, 'נמחק'); }
    redirect('budget_mail.php?msg=' . rawurlencode('המסמך נמחק והקובץ הוסר.'));
  }
}
$auto = 0; if ($_SERVER['REQUEST_METHOD'] !== 'POST') $auto = mail_sync_soon();
$accts = $pdo->query('SELECT * FROM mail_accounts ORDER BY id')->fetchAll();
$sq = trim((string)($_GET['q'] ?? '')); $search = [];
if ($sq !== '') { $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $sq) . '%'; $s = $pdo->prepare("SELECT id, tx_date, name, descr, amount FROM budget_tx WHERE is_income = 0 AND has_invoice = 0 AND doc_na = 0 AND (name LIKE ? OR descr LIKE ? OR CAST(amount AS CHAR) LIKE ?) ORDER BY tx_date DESC LIMIT 30"); $s->execute([$like, $like, $like]); $search = $s->fetchAll(); }
$all = $pdo->query("SELECT d.*, a.label acct FROM mail_docs d LEFT JOIN mail_accounts a ON a.id = d.account_id WHERE d.status IN ('new','check') ORDER BY d.msg_date DESC, d.id DESC LIMIT 200")->fetchAll();
$docs = array_values(array_filter($all, fn($x) => $x['status'] === 'new')); $chk = array_values(array_filter($all, fn($x) => $x['status'] === 'check')); $rl = mail_rules();
$tot = ['x' => array_sum(array_column($accts, 'skip_excl')), 'o' => array_sum(array_column($accts, 'skip_other')), 'a' => array_sum(array_column($accts, 'auto_n'))];
$cats = budget_cats();
$card = function (array $d) use ($sq, $search, $cats): void { $cand = $sq !== '' ? $search : mail_suggest($d); ?>
  <div class="card mdoc" id="m<?= (int)$d['id'] ?>"><div class="mh"><b><?= e($d['from_name'] ?: $d['from_email']) ?></b> <span class="mu"><?= e(date('d/m/Y', strtotime((string)$d['msg_date']))) ?> · <?= e($d['acct'] ?? '') ?></span></div>
    <div><?= e($d['subject']) ?></div>
    <div class="mu"><?= e($d['orig_name']) ?><?= $d['amount'] !== null ? ' · סכום שזוהה: ' . e(budget_money($d['amount'])) : '' ?></div>
    <?php if ($d['reason'] !== ''): ?><div><span class="pill pending"><?= e($d['reason']) ?></span></div><?php endif; ?>
    <div class="mdb"><?php if ((string)$d['stored'] !== ''): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="budget_mail.php?f=<?= (int)$d['id'] ?>">צפייה בקובץ</a><?php endif; ?>
      <?php if ($d['src_url'] !== '' && preg_match('~^https?://~i', (string)$d['src_url'])): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="<?= e($d['src_url']) ?>">פתיחת הקישור</a><?php endif; ?></div>
    <?php if ((string)$d['stored'] !== ''): $sup0 = $d['from_name'] ?: explode('@', (string)$d['from_email'])[0]; $cat0 = (string)(bpay_fill(['supplier' => $sup0])['category'] ?? ''); ?>
    <form method="post" class="mf" id="d<?= (int)$d['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <label>ספק<input name="supplier" value="<?= e($sup0) ?>" maxlength="150"></label>
      <label>סכום<input name="total" inputmode="decimal" dir="ltr" value="<?= $d['amount'] !== null ? e(number_format((float)$d['amount'], 2, '.', '')) : '' ?>" placeholder="0.00"></label>
      <label>קטגוריה<select name="category"><option value="">— בחירת קטגוריה —</option><?php foreach ($cats as $c): ?><option<?= $c === $cat0 ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
      <label>תאריך החשבונית<input name="inv_date" type="date" value="<?= e(substr((string)$d['msg_date'], 0, 10)) ?>"></label>
      <div class="mdb"><button name="act" value="paid">שולם</button><button name="act" value="unpaid" class="sec">לא שולם: לתשלום</button></div>
      <details><summary class="mu">או שיוך לתנועת בנק קיימת</summary>
        <select name="tx" aria-label="תנועה"><option value="">— בחירת תנועה (<?= count($cand) ?> הצעות) —</option><?php foreach ($cand as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e(date('d/m/y', strtotime((string)$c['tx_date'])) . ' · ' . $c['name'] . ' · ' . budget_money($c['amount'])) ?></option><?php endforeach; ?></select>
        <input name="tx2" inputmode="numeric" placeholder="או מספר תנועה" aria-label="מספר תנועה"><div class="mdb"><button name="act" value="assign" class="sec">שיוך לתנועה</button></div></details>
      <div class="mdb"><button name="act" value="delete" class="dg" data-confirm="למחוק את המסמך והקובץ?">מחיקה</button></div></form>
    <?php else: ?><form method="post" class="mf"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><div class="mdb"><button name="act" value="delete" class="dg" data-confirm="למחוק את המסמך?">מחיקה</button></div></form>
    <?php endif; ?></div>
<?php };
page_head('חשבוניות ממייל');
?>
<h1>חשבוניות ממייל</h1>
<?php if ($msg) echo '<p class="' . (str_starts_with($msg, '✗') ? 'er' : 'ok') . ' card">' . e($msg) . '</p>'; if ($auto) echo '<p class="ok card">נשאבו ' . $auto . ' מסמכים חדשים מהמייל.</p>'; ?>
<p class="mu">המערכת מתחברת לתיבות Gmail לקריאה בלבד, שואבת רק הודעות של חשבונית או קבלה (קובץ מצורף, או קישור שהיא נכנסת אליו ומורידה ממנו את הטופס), בודקת על שם מי המסמך, ומשייכת לתנועת בנק. היא לא מוחקת הודעות ולא מסמנת אותן כנקראו. השאיבה האוטומטית רצה כשפותחים את הדף (אחת ל-30 דקות לכל היותר).</p>
<?php if ($tot['a'] || $tot['x'] || $tot['o']): ?><p class="mu card">מאז תחילת הסריקה: <?= (int)$tot['a'] ?> חשבוניות שויכו אוטומטית · <?= (int)$tot['x'] ?> לא נלקחו (על שם בעלי הבית) · <?= (int)$tot['o'] ?> הודעות או קבצים שאינם חשבונית/קבלה דולגו.</p><?php endif; ?>
<h2 id="chk">לבירור שם ושיוך (<?= count($chk) ?>)</h2>
<?php if (!$chk): ?><p class="card mu">אין מסמכים לבירור.</p><?php endif; foreach ($chk as $d) $card($d); ?>
<h2>ממתינות לשיוך (<?= count($docs) ?>)</h2>
<form method="get" class="bar"><label>חיפוש תנועה להצגה ברשימות (שם, פירוט או סכום)<input name="q" value="<?= e($sq) ?>"></label><button class="sec">חיפוש</button><?php if ($sq !== ''): ?> <a href="budget_mail.php">ניקוי</a><?php endif; ?></form>
<?php if (!$docs): ?><p class="card mu">אין מסמכים שממתינים לשיוך.</p><?php endif; foreach ($docs as $d) $card($d); ?>
<h2 id="accts">תיבות מחוברות</h2>
<?php if ($accts): ?>
<?php foreach ($accts as $a): ?>
  <div class="card mdoc" id="m<?= (int)$d['id'] ?>"><div class="mh"><b><?= e($a['label']) ?></b> <span class="mu"><?= e($a['email']) ?></span></div>
    <div class="mu">תיקייה: <?= e($a['folder']) ?> · שאיבה אחרונה: <?= $a['last_run'] ? e(date('d/m H:i', strtotime((string)$a['last_run']))) : '—' ?></div>
    <div><?= $a['last_err'] !== '' ? '<span class="er">' . e($a['last_err']) . '</span>' : ($a['active'] ? '<span class="ok">פעילה</span>' : '<span class="mu">מושבתת</span>') ?></div>
    <form method="post" class="mf"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><div class="mdb"><button name="act" value="pull">משיכה עכשיו</button><button name="act" value="rescan" class="sec" data-confirm="לסרוק מחדש מהתאריך שהוגדר?">סריקה מחדש</button><button name="act" value="toggle" class="sec"><?= $a['active'] ? 'השבתה' : 'הפעלה' ?></button><button name="act" value="del" class="dg" data-confirm="להסיר את התיבה? הסיסמה תימחק מהמערכת.">הסרה</button></div></form></div>
<?php endforeach; endif; ?>
<form method="post" action="budget_mail.php#rules" id="rules" class="card notef"><?= csrf_field() ?><input type="hidden" name="act" value="rules"><h3>כללי סינון ושמות</h3>
  <p class="mu">שמות מופרדים בפסיק. שם של כמה מילים נמצא גם בסדר הפוך וגם עם אות שימוש (לשבילי יחד).</p>
  <label>שאיבה מתאריך<input name="since" type="date" value="<?= e($rl['since']) ?>"></label>
  <label>מילים שמזהות חשבונית או קבלה<input name="kw" value="<?= e(implode(', ', $rl['kw'])) ?>"></label>
  <label>על שם שלנו: משויך ישר (או נשאר לשיוך)<input name="ours" value="<?= e(implode(', ', $rl['ours'])) ?>"></label>
  <label>לא נלקח בכלל<input name="excl" value="<?= e(implode(', ', $rl['excl'])) ?>"></label>
  <label>עובר לרשימת בירור<input name="review" value="<?= e(implode(', ', $rl['review'])) ?>"></label>
  <button>שמירת כללים</button></form>
<form method="post" action="budget_mail.php#add" class="card notef"><?= csrf_field() ?><input type="hidden" name="act" value="add"><h3>חיבור תיבת Gmail</h3>
  <?php if ($err): ?><p class="er" role="alert" tabindex="-1">✗ <?= e($err) ?></p><?php endif; ?>
  <p class="mu">נדרשת סיסמת אפליקציה (לא הסיסמה הרגילה): בחשבון גוגל ← אבטחה ← אימות דו-שלבי ← סיסמאות לאפליקציות. את הסיסמה מקלידים <b>רק כאן</b>, היא נשמרת מוצפנת ולא מוצגת שוב. כדי לבטל גישה אפשר למחוק את סיסמת האפליקציה בחשבון גוגל או להסיר את התיבה כאן.</p>
  <label>שם לתיבה (למשל "קובי" או "מזכירות")<input name="label" maxlength="80" value="<?= e((string)($_POST['label'] ?? '')) ?>" autocomplete="off"></label>
  <label>כתובת Gmail<input name="email" type="email" dir="ltr" required autocomplete="off" value="<?= e((string)($_POST['email'] ?? '')) ?>"></label>
  <label>סיסמת אפליקציה<input name="pass" type="password" dir="ltr" required autocomplete="new-password" placeholder="xxxx xxxx xxxx xxxx"></label>
  <label>תיקייה<input name="folder" value="INBOX" dir="ltr"></label>
  <button>בדיקת חיבור ושמירה</button></form>
<?php page_foot(); ?>
