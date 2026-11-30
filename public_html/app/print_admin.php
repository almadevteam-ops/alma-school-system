<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']);
$msg = ''; $err = ''; $newKey = '';
if (!print_ready()) { page_head('ניהול הדפסה'); echo '<h1>ניהול הדפסה</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'newkey') {
    $newKey = bin2hex(random_bytes(20)); setting_set('print_agent_hash', hash('sha256', $newKey), $u['username']); setting_set('print_agent_seen', '0', $u['username']);
    audit('print_agent_key', 'print', '', 'נוצר מפתח חדש לסוכן ההדפסה'); $msg = 'נוצר מפתח חדש. הוא מוצג פעם אחת בלבד, והמפתח הקודם כבר לא תקף.';
  } elseif ($act === 'printer') {
    $pn = trim((string)($_POST['printer'] ?? ''));
    if ($pn !== '' && !in_array($pn, print_printers(), true)) $err = 'המדפסת שנבחרה לא ברשימת המדפסות שהתחנה דיווחה עליהן.';
    else { setting_set('print_printer', $pn, $u['username']); audit('print_printer', 'print', '', $pn === '' ? 'מדפסת ברירת מחדל של התחנה' : 'נבחרה מדפסת'); $msg = $pn === '' ? 'ההדפסה תתבצע במדפסת ברירת המחדל של המחשב בבית הספר.' : 'המדפסת נשמרה. ההדפסה הבאה תצא ממנה.'; }
  } elseif ($act === 'quota') {
    $d = max(0, min(100000, (int)($_POST['def'] ?? 0))); setting_set('print_quota_default', (string)$d, $u['username']);
    foreach ((array)($_POST['q'] ?? []) as $id => $v) {
      $v = trim((string)$v); $id = (int)$id;
      db()->prepare('UPDATE users SET print_quota = ? WHERE id = ?')->execute([$v === '' ? null : max(0, min(100000, (int)$v)), $id]);
    }
    audit('print_quota', 'print', '', 'ברירת מחדל ' . $d); $msg = 'המכסות נשמרו.';
  } elseif ($act === 'cancel') {
    $msg = print_cancel((int)($_POST['id'] ?? 0), null) ? 'ההדפסה בוטלה.' : 'אי אפשר לבטל: ההדפסה כבר התחילה או הסתיימה.';
  }
}
print_housekeeping();
$def = print_default_quota(); $age = print_agent_age();
$teachers = db()->query("SELECT id, display_name, username, role, print_quota FROM users WHERE active = 1 AND role IN ('teacher','secretary','admin') ORDER BY FIELD(role,'teacher','secretary','admin'), display_name")->fetchAll();
$used = []; foreach ($teachers as $t) $used[(int)$t['id']] = print_used((int)$t['id']);
$jobs = db()->query('SELECT j.*, u.display_name who FROM print_jobs j LEFT JOIN users u ON u.id = j.user_id ORDER BY j.id DESC LIMIT 60')->fetchAll();
$base = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . '/app/print_agent.php';
page_head('הדפסות');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_admin.php'); ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="printer">
  <h2>המדפסת</h2>
  <?php $pls = print_printers(); $chosen = print_printer_chosen(); ?>
  <?php if (!$pls): ?><p class="mu">התחנה עוד לא דיווחה על מדפסות. אחרי שהסוכן יופעל במחשב (ראי למטה), רשימת המדפסות המותקנות בו תופיע כאן אוטומטית ותוכלי לבחור.</p>
  <?php else: ?>
    <p class="mu">אלה המדפסות שהמחשב בבית הספר מזהה. סמני באיזו מהן להדפיס.</p>
    <?php foreach ($pls as $pn): ?><label class="rad"><input type="radio" name="printer" value="<?= e($pn) ?>"<?= $pn === $chosen ? ' checked' : '' ?>> <?= e($pn) ?></label><?php endforeach; ?>
    <label class="rad"><input type="radio" name="printer" value=""<?= $chosen === '' ? ' checked' : '' ?>> ברירת המחדל של המחשב</label>
    <?php if ($chosen !== '' && !in_array($chosen, $pls, true)): ?><p class="er">המדפסת שנבחרה (<?= e($chosen) ?>) כבר לא מופיעה ברשימה.</p><?php endif; ?>
    <button>שמירת בחירה</button>
  <?php endif; ?>
</form>
<div class="card">
  <h2>תחנת ההדפסה (המחשב בבית הספר)</h2>
  <p><?= $age === null ? '<span class="er">עדיין לא התחברה.</span>' : ($age < 300 ? '<span class="ok">מחוברת (פנתה לפני ' . (int)$age . ' שניות)</span>' : '<span class="er">לא מחוברת: הפנייה האחרונה לפני ' . (int)round($age / 60) . ' דקות.</span>') ?></p>
  <?php if ($newKey !== ''): ?>
    <p class="ok"><b>המפתח נוצר.</b> הדרך הקלה: הורידי את קובץ ההתקנה והריצי אותו במחשב שהמדפסת מחוברת אליו (לחיצה כפולה). הוא מוריד ומתקין הכול לבד, כולל המפתח.</p>
    <form method="post" action="print_installer.php" class="inl"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($newKey) ?>"><button>הורדת קובץ התקנה (install-alma-print.bat)</button></form>
    <p class="mu">אם Windows שואל "להפעיל בכל זאת?" מאשרים. אחרי ההתקנה אפשר למחוק את הקובץ.</p>
    <details><summary>התקנה ידנית (לא נדרש)</summary><p>המפתח (מוצג פעם אחת): <code class="key" dir="ltr"><?= e($newKey) ?></code></p><p>כתובת השרת לסוכן: <code dir="ltr"><?= e($base) ?></code></p></details>
  <?php endif; ?>
  <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="newkey"><button class="sec">התקנה / חיבור מחדש של התחנה</button></form>
  <p class="mu">ההתקנה במחשב בבית הספר: לוחצים על הכפתור, מורידים את קובץ ההתקנה ומריצים אותו. אותו דבר עושים כשצריך לחבר את התחנה מחדש (אחרי תקלה או החלפת מחשב). יצירת מפתח חדש מנתקת את הסוכן הקודם עד שמעדכנים בו את המפתח.</p>
</div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="quota">
  <h2>מכסת עמודים חודשית</h2>
  <p class="mu">עמודים כפול עותקים. עבודות שבוטלו או נכשלו לא נספרות. אפשר להשאיר שדה ריק כדי להשתמש בברירת המחדל.</p>
  <label>ברירת מחדל לכל משתמשת (עמודים בחודש)<input type="number" name="def" value="<?= $def ?>" min="0" max="100000"></label>
  <table class="prt"><tr><th>משתמשת</th><th>תפקיד</th><th>נוצל החודש</th><th>מכסה אישית</th></tr>
  <?php foreach ($teachers as $t): ?>
    <tr><td data-l="משתמשת"><?= e($t['display_name']) ?></td><td data-l="תפקיד"><?= e(ROLES[$t['role']] ?? $t['role']) ?></td><td data-l="נוצל"><?= $used[(int)$t['id']] ?></td>
      <td data-l="מכסה"><input type="number" name="q[<?= (int)$t['id'] ?>]" value="<?= $t['print_quota'] === null ? '' : (int)$t['print_quota'] ?>" placeholder="<?= $def ?>" min="0" max="100000"></td></tr>
  <?php endforeach; ?></table>
  <button>שמירת מכסות</button>
</form>
<h2>כל ההדפסות (60 אחרונות)</h2>
<?php if (!$jobs): ?><p class="mu">אין הדפסות.</p><?php else: ?>
<table class="prt"><tr><th>#</th><th>מי</th><th>קובץ</th><th>עמ׳ × עותקים</th><th>נשלח</th><th>מצב</th><th></th></tr>
<?php foreach ($jobs as $j): ?>
  <tr><td data-l="#"><?= (int)$j['id'] ?></td><td data-l="מי"><?= e($j['who'] ?? '-') ?></td><td data-l="קובץ"><?= e($j['orig_name']) ?></td><td data-l="עמודים"><?= (int)$j['pages'] ?> × <?= (int)$j['copies'] ?> · <?= e($j['paper']) ?><?= $j['duplex'] ? ' · דו־צדדי' : '' ?></td>
    <td data-l="נשלח"><?= e(date('d/m H:i', strtotime($j['created_at']))) ?></td>
    <td data-l="מצב"><span class="pill pj-<?= e($j['status']) ?>"><?= e(PRINT_STATUS[$j['status']] ?? $j['status']) ?></span><?php if ($j['error'] !== ''): ?> <span class="er"><?= e($j['error']) ?></span><?php endif; ?></td>
    <td><?php if ($j['status'] === 'queued'): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="sec">ביטול</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
<?php page_foot(); ?>
