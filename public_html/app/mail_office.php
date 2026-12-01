<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']); $who = (string)($u['name'] ?: $u['username']);
$msg = ''; $err = '';
$cur = json_decode(setting_get('office_mail', ''), true); if (!is_array($cur)) $cur = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'save') {
    $from = strtolower(trim((string)($_POST['from'] ?? ''))); $host = trim((string)($_POST['host'] ?? '')); $user = trim((string)($_POST['user'] ?? '')); $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60);
    $sec = in_array((string)($_POST['secure'] ?? ''), ['ssl', 'tls'], true) ? (string)$_POST['secure'] : ''; $port = (int)preg_replace('/\D/', '', (string)($_POST['port'] ?? ''));
    if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) $err = 'כתובת המייל של המזכירות לא תקינה.';
    elseif ($host !== '' && !preg_match('/^[A-Za-z0-9.\-]{3,100}$/', $host)) $err = 'כתובת שרת הדואר לא תקינה (למשל smtp.gmail.com).';
    elseif (preg_match('/[\r\n]/', $name . $user)) $err = 'ערך לא תקין.';
    else {
      $pass = (string)($cur['pass'] ?? '');
      if (!empty($_POST['clear_pass'])) $pass = '';
      elseif (trim((string)($_POST['pass'] ?? '')) !== '') $pass = enc_text(preg_replace('/\s+/', '', (string)$_POST['pass']), 'office.mail');
      $cur = ['from' => $from, 'name' => $name, 'host' => $host, 'user' => $user, 'secure' => $sec, 'port' => $port ?: 0, 'pass' => $pass];
      setting_set('office_mail', json_encode($cur, JSON_UNESCAPED_UNICODE), $who);
      audit('office_mail', 'settings', '', $from === '' ? 'כתובת מזכירות נוקתה' : 'כתובת המזכירות להודעות להורים: ' . $from . ($pass !== '' ? ' (עם סיסמת אפליקציה)' : ' (ללא סיסמה: תשובות בלבד)')); $msg = 'נשמר.';
    }
  } elseif ($act === 'test') {
    $to = trim((string)($_POST['to'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $err = 'נא להזין כתובת מייל תקינה לבדיקה.';
    elseif (send_mail($to, 'בדיקת מייל ממזכירות עלמא', "זהו מייל בדיקה.\nאם הגעת לכאן, שליחת הודעות להורים מכתובת המזכירות עובדת.\nאפשר ללחוץ על \"השב\" ולוודא שהתשובה מגיעה לכתובת המזכירות.", [], 'office')) { audit('office_mail_test', 'settings', '', mfa_mask($to)); $msg = 'מייל בדיקה נשלח אל ' . $to . '.'; }
    else $err = 'השליחה נכשלה: ' . (mail_last_error() ?: 'שגיאה לא ידועה');
  }
}
$pf = mail_profile('office'); $sys = mail_profile('system');
page_head('כתובת השולח של בית הספר');
?>
<h1>כתובת השולח של בית הספר</h1>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<p class="mu">זו לא מערכת דיוור חדשה: הדיוור נשאר בדף "דיוור". כאן מגדירים רק <b>מאיזו כתובת יוצאים</b> המסמכים, הקבלות והדיוור להורים. קודי הכניסה וההתראות והתזכורות של המערכת ממשיכים לצאת מהחשבון הטכני <bdi dir="ltr"><?= e($sys['from']) ?></bdi> כמו תמיד.</p>
<div class="card"><b>מצב נוכחי:</b>
<?php if ($pf['own']): ?> המסמכים, הקבלות והדיוור להורים יוצאים מ-<bdi dir="ltr"><?= e($pf['from']) ?></bdi> ("<?= e($pf['name']) ?>"), והתשובות חוזרות לאותה כתובת.
<?php elseif ($pf['reply'] !== ''): ?> ההודעות יוצאות מהחשבון הטכני <bdi dir="ltr"><?= e($pf['from']) ?></bdi> אבל <b>התשובות של ההורים חוזרות ל-<bdi dir="ltr"><?= e($pf['reply']) ?></bdi></b>. כדי שגם השולח עצמו יהיה המזכירות, צריך להזין סיסמת אפליקציה (ראו למטה).
<?php else: ?> עוד לא הוגדרה כתובת מזכירות. ההודעות יוצאות מהחשבון הטכני <bdi dir="ltr"><?= e($pf['from']) ?></bdi>.
<?php endif; ?></div>
<form method="post" class="card bar docf"><?= csrf_field() ?><input type="hidden" name="act" value="save">
  <label>כתובת המייל של המזכירות<input type="email" name="from" dir="ltr" maxlength="150" value="<?= e((string)($cur['from'] ?? '')) ?>" placeholder="office@alma-school.co.il"></label>
  <label>שם השולח שההורים יראו<input name="name" maxlength="60" value="<?= e((string)($cur['name'] ?? '')) ?>" placeholder="מזכירות עלמא"></label>
  <label>סיסמת אפליקציה של תיבת המזכירות<input type="password" name="pass" autocomplete="new-password" dir="ltr" placeholder="<?= !empty($cur['pass']) ? '•••••••• (שמורה. להחלפה, להקליד חדשה)' : 'לא הוגדרה' ?>"></label>
  <?php if (!empty($cur['pass'])): ?><label class="chk"><input type="checkbox" name="clear_pass" value="1"> מחיקת הסיסמה השמורה</label><?php endif; ?>
  <details class="wide"><summary>הגדרות מתקדמות (בדרך כלל לא צריך)</summary>
    <label>שרת דואר יוצא (SMTP)<input name="host" dir="ltr" maxlength="100" value="<?= e((string)($cur['host'] ?? '')) ?>" placeholder="ברירת מחדל: <?= e($sys['host'] !== '' ? $sys['host'] : 'smtp.gmail.com') ?>"></label>
    <label>הצפנה<select name="secure"><option value="">ברירת מחדל</option><option value="ssl"<?= ($cur['secure'] ?? '') === 'ssl' ? ' selected' : '' ?>>SSL (פורט 465)</option><option value="tls"<?= ($cur['secure'] ?? '') === 'tls' ? ' selected' : '' ?>>TLS (פורט 587)</option></select></label>
    <label>פורט<input name="port" inputmode="numeric" dir="ltr" maxlength="5" value="<?= !empty($cur['port']) ? (int)$cur['port'] : '' ?>"></label>
    <label>שם משתמש (ברירת מחדל: כתובת המזכירות)<input name="user" dir="ltr" maxlength="150" value="<?= e((string)($cur['user'] ?? '')) ?>"></label></details>
  <button>שמירה</button></form>
<form method="post" class="card bar"><?= csrf_field() ?><input type="hidden" name="act" value="test">
  <label>שליחת מייל בדיקה אל<input type="email" name="to" dir="ltr" required maxlength="150" value="<?= e((string)($u['email'] ?? '')) ?>"></label><button class="sec">שליחת בדיקה</button></form>
<details class="card"><summary><b>איך מכינים סיסמת אפליקציה (Gmail / Google Workspace)</b></summary>
  <ol><li>נכנסים לחשבון של המזכירות ב-Google ← "אבטחה" ← מפעילים אימות דו-שלבי (אם עוד לא).</li>
  <li>בחיפוש בהגדרות החשבון כותבים "סיסמאות לאפליקציות" ויוצרים סיסמה בשם "מערכת עלמא".</li>
  <li>מעתיקים את 16 התווים ומדביקים אותם בשדה למעלה, כאן באתר בלבד, ושומרים.</li>
  <li>לוחצים "שליחת בדיקה" ובודקים שהמייל הגיע ושהתשובה חוזרת לכתובת המזכירות.</li></ol>
  <p class="mu">אם תיבת המזכירות היא של האחסון (כתובת בדומיין alma-school.co.il), מזינים בהגדרות המתקדמות את שרת הדואר שהאחסון נותן (בדרך כלל mail.alma-school.co.il), ואת סיסמת התיבה עצמה.</p></details>
<?php page_foot(); ?>
