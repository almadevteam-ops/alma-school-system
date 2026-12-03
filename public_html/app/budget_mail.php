<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']); $who = (string)($u['name'] ?: $u['username']); $pdo = db();
if (!mail_ready() || !bpay_ready()) { page_head('חשבוניות ממייל'); echo '<h1>חשבוניות ממייל</h1><p class="aptn">כדי להפעיל את הדף יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
if (isset($_GET['f'])) {   // צפייה בקובץ שנשאב (לפני שיוך)
  $st = $pdo->prepare("SELECT * FROM mail_docs WHERE id = ? AND status = 'new'"); $st->execute([(int)$_GET['f']]); $d = $st->fetch(); $p = $d ? bdoc_dir() . '/' . basename((string)$d['stored']) : '';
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
      if (!$ok) $err = 'ההתחברות נכשלה. בדוק שהמייל וסיסמת האפליקציה נכונים (לא הסיסמה הרגילה), שיש אימות דו-שלבי ושה-IMAP מופעל ב-Gmail.';
      else { $pdo->prepare('INSERT INTO mail_accounts (label, email, pass_enc, folder, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE pass_enc = VALUES(pass_enc), folder = VALUES(folder), label = VALUES(label), active = 1, last_err = \'\'')->execute([$lb ?: $em, $em, enc_text($pw, 'mail:pass'), $fo, now()]); audit('mail_account', 'budget', '', 'חובר ' . $em . ' (סיסמה מוצפנת)'); redirect('budget_mail.php?msg=' . rawurlencode('התיבה חוברה. לוחצים "משיכה עכשיו" כדי לשאוב חשבוניות מ-30 הימים האחרונים.')); }
    }
  } elseif ($act === 'pull') { [$n, $e] = mail_sync($id); redirect('budget_mail.php?msg=' . rawurlencode($e !== '' ? '✗ ' . $e : 'נשאבו ' . $n . ' מסמכים חדשים.'));
  } elseif ($act === 'toggle') { $pdo->prepare('UPDATE mail_accounts SET active = 1 - active WHERE id = ?')->execute([$id]); audit('mail_account', 'budget', (string)$id, 'הופעלה/הושבתה'); redirect('budget_mail.php');
  } elseif ($act === 'del') { $pdo->prepare('DELETE FROM mail_accounts WHERE id = ?')->execute([$id]); audit('mail_account', 'budget', (string)$id, 'הוסרה תיבה'); redirect('budget_mail.php?msg=' . rawurlencode('התיבה הוסרה. מסמכים שנשאבו נשארו.'));
  } elseif ($act === 'assign') {
    $tx = (int)($_POST['tx'] ?? 0) ?: (int)($_POST['tx2'] ?? 0);
    $q = $pdo->prepare("SELECT * FROM mail_docs WHERE id = ? AND status = 'new'"); $q->execute([$id]); $d = $q->fetch();
    $t = $pdo->prepare('SELECT id, name FROM budget_tx WHERE id = ? AND is_income = 0'); $t->execute([$tx]); $tr = $t->fetch();
    if (!$d || !$tr) redirect('budget_mail.php?msg=' . rawurlencode('✗ המסמך או התנועה לא נמצאו (התנועה חייבת להיות הוצאה).'));
    $pdo->prepare("INSERT INTO budget_docs (tx_id, payable_id, kind, orig_name, stored, mime, size, created_by, created_at) VALUES (?,NULL,'inv',?,?,?,?,?,?)")->execute([$tx, $d['orig_name'], $d['stored'], $d['mime'], (int)$d['size'], mb_substr($who . ' (ממייל)', 0, 100), now()]);
    $pdo->prepare('UPDATE budget_tx SET has_invoice = 1, updated_at = ? WHERE id = ?')->execute([now(), $tx]);
    $pdo->prepare("UPDATE mail_docs SET status = 'assigned', tx_id = ?, handled_by = ?, handled_at = ? WHERE id = ?")->execute([$tx, $who, now(), $id]);
    try { bdrive_after(); } catch (Throwable $t2) {}
    audit('mail_assign', 'budget', (string)$tx, $d['orig_name'] . ' · ' . $d['from_name']); redirect('budget_mail.php?msg=' . rawurlencode('החשבונית שויכה לתנועה "' . $tr['name'] . '".'));
  } elseif ($act === 'ignore') {
    $q = $pdo->prepare("SELECT stored FROM mail_docs WHERE id = ? AND status = 'new'"); $q->execute([$id]); $d = $q->fetch();
    if ($d) { @unlink(bdoc_dir() . '/' . basename((string)$d['stored'])); $pdo->prepare("UPDATE mail_docs SET status = 'ignored', handled_by = ?, handled_at = ? WHERE id = ?")->execute([$who, now(), $id]); audit('mail_ignore', 'budget', (string)$id, ''); }
    redirect('budget_mail.php?msg=' . rawurlencode('המסמך הוסר מהרשימה והקובץ נמחק.'));
  }
}
$auto = 0; if ($_SERVER['REQUEST_METHOD'] !== 'POST') $auto = mail_sync_soon();
$accts = $pdo->query('SELECT * FROM mail_accounts ORDER BY id')->fetchAll();
$docs = $pdo->query("SELECT d.*, a.label acct FROM mail_docs d LEFT JOIN mail_accounts a ON a.id = d.account_id WHERE d.status = 'new' ORDER BY d.msg_date DESC, d.id DESC LIMIT 100")->fetchAll();
$sq = trim((string)($_GET['q'] ?? '')); $search = [];
if ($sq !== '') { $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $sq) . '%'; $s = $pdo->prepare("SELECT id, tx_date, name, descr, amount FROM budget_tx WHERE is_income = 0 AND has_invoice = 0 AND doc_na = 0 AND (name LIKE ? OR descr LIKE ? OR CAST(amount AS CHAR) LIKE ?) ORDER BY tx_date DESC LIMIT 30"); $s->execute([$like, $like, $like]); $search = $s->fetchAll(); }
page_head('חשבוניות ממייל');
?>
<h1>חשבוניות ממייל</h1>
<?php if ($msg) echo '<p class="' . (str_starts_with($msg, '✗') ? 'er' : 'ok') . ' card">' . e($msg) . '</p>'; if ($err) echo '<p class="er card">' . e($err) . '</p>'; if ($auto) echo '<p class="ok card">נשאבו ' . $auto . ' מסמכים חדשים מהמייל.</p>'; ?>
<p class="mu">המערכת מתחברת לתיבות Gmail לקריאה בלבד, שואבת קבצי חשבונית מצורפים (PDF ותמונות) ומציגה אותם כאן לשיוך לתנועת בנק. היא לא מוחקת הודעות ולא מסמנת אותן כנקראו. השאיבה האוטומטית רצה כשפותחים את הדף (אחת ל-30 דקות לכל היותר).</p>
<h2>ממתינות לשיוך (<?= count($docs) ?>)</h2>
<form method="get" class="bar"><label>חיפוש תנועה להצגה ברשימות (שם, פירוט או סכום)<input name="q" value="<?= e($sq) ?>"></label><button class="sec">חיפוש</button><?php if ($sq !== ''): ?> <a href="budget_mail.php">ניקוי</a><?php endif; ?></form>
<?php if (!$docs): ?><p class="card mu">אין מסמכים שממתינים לשיוך.</p><?php else: ?>
<table class="prt"><tr><th>מאת</th><th>נושא וקובץ</th><th>התקבל</th><th>קובץ</th><th>שיוך לתנועה</th></tr>
<?php foreach ($docs as $d): $cand = $sq !== '' ? $search : mail_suggest($d); ?>
  <tr><td data-l="מאת"><?= e($d['from_name'] ?: $d['from_email']) ?><br><span class="mu"><?= e($d['from_email']) ?> · <?= e($d['acct'] ?? '') ?></span></td><td data-l="נושא"><?= e($d['subject']) ?><br><span class="mu"><?= e($d['orig_name']) ?></span></td>
    <td data-l="התקבל"><?= e(date('d/m/Y', strtotime((string)$d['msg_date']))) ?></td><td><a class="btn sec" target="_blank" rel="noopener noreferrer" href="budget_mail.php?f=<?= (int)$d['id'] ?>">צפייה</a></td>
    <td><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <select name="tx" aria-label="תנועה"><option value="">— בחירת תנועה (<?= count($cand) ?> הצעות) —</option><?php foreach ($cand as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e(date('d/m/y', strtotime((string)$c['tx_date'])) . ' · ' . $c['name'] . ' · ' . budget_money($c['amount'])) ?></option><?php endforeach; ?></select>
      <input name="tx2" inputmode="numeric" size="6" placeholder="או מס׳ תנועה" aria-label="מספר תנועה">
      <button name="act" value="assign">שיוך</button> <button name="act" value="ignore" class="sec" data-confirm="להסיר מהרשימה ולמחוק את הקובץ?">לא רלוונטי</button></form></td></tr>
<?php endforeach; ?></table><?php endif; ?>
<h2>תיבות מחוברות</h2>
<?php if ($accts): ?><table class="prt"><tr><th>תיבה</th><th>תיקייה</th><th>שאיבה אחרונה</th><th>מצב</th><th></th></tr>
<?php foreach ($accts as $a): ?><tr><td data-l="תיבה"><?= e($a['label']) ?><br><span class="mu"><?= e($a['email']) ?></span></td><td data-l="תיקייה"><?= e($a['folder']) ?></td><td data-l="אחרונה"><?= $a['last_run'] ? e(date('d/m H:i', strtotime((string)$a['last_run']))) : '—' ?></td>
  <td data-l="מצב"><?= $a['last_err'] !== '' ? '<span class="er">' . e($a['last_err']) . '</span>' : ($a['active'] ? '<span class="ok">פעילה</span>' : '<span class="mu">מושבתת</span>') ?></td>
  <td><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="act" value="pull">משיכה עכשיו</button> <button name="act" value="toggle" class="sec"><?= $a['active'] ? 'השבתה' : 'הפעלה' ?></button> <button name="act" value="del" class="dg" data-confirm="להסיר את התיבה? הסיסמה תימחק מהמערכת.">הסרה</button></form></td></tr>
<?php endforeach; ?></table><?php endif; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="add"><h3>חיבור תיבת Gmail</h3>
  <p class="mu">נדרשת סיסמת אפליקציה (לא הסיסמה הרגילה): בחשבון גוגל ← אבטחה ← אימות דו-שלבי ← סיסמאות לאפליקציות, ובנוסף להפעיל IMAP ב-Gmail (הגדרות ← העברה ו-POP/IMAP). את הסיסמה מקלידים <b>רק כאן</b>, היא נשמרת מוצפנת ולא מוצגת שוב. כדי לבטל גישה אפשר למחוק את סיסמת האפליקציה בחשבון גוגל או להסיר את התיבה כאן.</p>
  <label>שם לתיבה (למשל "קובי" או "מזכירות")<input name="label" maxlength="80"></label>
  <label>כתובת Gmail<input name="email" type="email" dir="ltr" required autocomplete="off"></label>
  <label>סיסמת אפליקציה<input name="pass" type="password" dir="ltr" required autocomplete="new-password" placeholder="xxxx xxxx xxxx xxxx"></label>
  <label>תיקייה<input name="folder" value="INBOX" dir="ltr"></label>
  <button>בדיקת חיבור ושמירה</button></form>
<?php page_foot(); ?>
