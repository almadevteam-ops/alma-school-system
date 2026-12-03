<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']);
$who = (string)($u['name'] ?: $u['username']);
$err = ''; $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'save') {
    $e = nedarim_save((string)($_POST['mosad'] ?? ''), (string)($_POST['key'] ?? ''), $who);
    if ($e) $err = $e; else { audit('settings', 'settings', '', 'הגדרות נדרים פלוס עודכנו'); $msg = 'נשמר. אפשר ללחוץ "בדיקת חיבור".'; }
  } elseif ($act === 'savecard') {
    $av = trim((string)($_POST['apivalid'] ?? '')); $hk = trim((string)($_POST['hmac'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9+\/=_\-]{4,100}$/', $av)) $err = 'סיסמת האימות (ApiValid) לא תקינה. היא מופיעה במסך מפתחות ה-API בנדרים פלוס.';
    elseif ($hk !== '' && !preg_match('/^[A-Za-z0-9+\/=_\-]{16,200}$/', $hk)) $err = 'סוד החתימה צריך להכיל 16 תווים לפחות (אותיות, ספרות וסימנים רגילים).';
    else { setting_set('nedarim_apivalid', $av, $who); if ($hk !== '') setting_set('nedarim_hmac', enc_text($hk, 'nedarim.hmac'), $who); audit('settings', 'settings', '', 'הגדרות הקמת אשראי בנדרים פלוס עודכנו'); $msg = 'נשמר.'; }
  } elseif ($act === 'rcpt') {
    $t = (string)($_POST['rtype'] ?? ''); if (!isset(NEDARIM_RCPT_TYPES[$t])) $err = 'סוג קבלה לא תקין.'; else { setting_set('ned_receipt_type', $t, $who); audit('settings', 'settings', '', 'סוג קבלה לצ׳קים: ' . NEDARIM_RCPT_TYPES[$t]); $msg = 'נשמר.'; }
  } elseif ($act === 'test') {
    [$ok, $j, $m] = nedarim_call('GetHistoryJson', ['MaxId' => '1']);
    if ($ok) $msg = 'החיבור תקין ✓ (קריאה בלבד, לא בוצע שום שינוי בנדרים פלוס).'; else $err = 'החיבור נכשל: ' . $m;
  } elseif ($act === 'newbank') {
    $fid = (int)($_POST['fid'] ?? 0); $pays = $fid ? nedarim_payers($fid) : []; $pk = (string)($_POST['payer'] ?? '');
    $d = ['name' => (string)($_POST['name'] ?? ''), 'zeout' => (string)($_POST['zeout'] ?? ''), 'phone' => (string)($_POST['phone'] ?? ''), 'mail' => (string)($_POST['mail'] ?? '')];
    if (isset($pays[$pk])) foreach (['name' => 'name', 'zeout' => 'id', 'phone' => 'phone', 'mail' => 'mail'] as $a => $b) if (trim($d[$a]) === '') $d[$a] = $pays[$pk][$b];
    foreach (['bank', 'agency', 'account', 'day', 'amount', 'tashlumim', 'status'] as $k) $d[$k] = (string)($_POST[$k] ?? '');
    $d['sign'] = ''; $up = $_FILES['sign'] ?? null;
    if ($up && ($up['error'] ?? 4) === UPLOAD_ERR_OK) { $info = @getimagesize($up['tmp_name']); if ($info && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) && $up['size'] <= 500000) $d['sign'] = (string)file_get_contents($up['tmp_name']); }
    if (!$fid || !db()->query('SELECT 1 FROM families WHERE id = ' . $fid)->fetchColumn()) { $err = 'התיק לא נמצא.'; }
    else {
      [$ok, $m] = nedarim_create_bank($fid, $d, $who);
      audit('nedarim_newbank', 'nedarim', (string)$fid, $ok ? 'הוקמה הוראת קבע בנקאית' : 'הקמת הוראה בנקאית נכשלה');   // לא נרשמים פרטי בנק
      redirect('family.php?id=' . $fid . '&nmsg=' . rawurlencode(($ok ? '✓ ' : '✗ ') . $m));
    }
  }
}
$ready = nedarim_ready();
try { $tbl = (bool)db()->query("SHOW TABLES LIKE 'nedarim_tx'")->fetch(); } catch (Throwable $t) { $tbl = false; }
page_head('נדרים פלוס');
?>
<h1>נדרים פלוס</h1>
<?php if ($msg): ?><p class="ok card"><?= e($msg) ?></p><?php endif; if ($err): ?><p class="er card"><?= e($err) ?></p><?php endif; ?>
<?php if (!$tbl): ?><p class="er card">יש להריץ "עדכון מסד נתונים" (ניהול › עדכון מסד נתונים) לפני השימוש.</p><?php endif; ?>
<div class="card"><h2>חיבור</h2>
<p class="mu">המערכת קוראת מנדרים פלוס את היסטוריית העסקאות וההוראות, והדברים היחידים שהיא שולחת הם: עדכון סכום של הוראת קבע, הקמת הוראה חדשה, ושליחת תשלום בצ׳ק להפקת קבלה, כולם רק בלחיצה של משתמשת מורשית. אין חיובים, מחיקות או הקפאות. מפתח ה-API נשמר מוצפן ואינו מוצג שוב.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="save">
<label>מספר מוסד<input name="mosad" value="<?= e(nedarim_mosad()) ?>" inputmode="numeric" autocomplete="off" required></label>
<label>מפתח API (npk_…)<input name="key" type="password" autocomplete="new-password" placeholder="<?= $ready ? 'שמור. להחלפה יש להקליד מפתח חדש' : 'npk_…' ?>"></label>
<button>שמירה</button></form>
<?php if ($ready): ?><form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="test"><button class="sec">בדיקת חיבור</button></form><?php endif; ?></div>
<?php if ($ready): ?><p class="card">רשימת הוראות הקבע (אשראי ובנקאיות), השיוך לתיקים, עדכון הסכומים והיסטוריית העסקאות נמצאים עכשיו תחת <b>גבייה ← נדרים פלוס</b>: <a href="nedarim_orders.php">מעבר לדף</a>.</p><?php endif; ?>
<?php if ($ready): ?><div class="card"><h2>קבלות לצ׳קים</h2>
<p class="mu">בתשלום בצ׳ק בכרטיס הגבייה אפשר לשלוח את הצ׳ק לנדרים פלוס (הכנסה חיצונית מסוג צ׳ק), והקבלה מופקת שם דרך איזיקאונט. אפשר להפיק רק סוג קבלה שמותר לעוסק שמוגדר באיזיקאונט. אם נדרים פלוס דוחה את הסוג, תופיע הודעת שגיאה בכרטיס הגבייה. תשלום במזומן לא נשלח.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="rcpt"><label>סוג הקבלה<select name="rtype"><?php foreach (NEDARIM_RCPT_TYPES as $k => $v) echo '<option value="' . $k . '"' . (nedarim_rcpt_type() === (string)$k ? ' selected' : '') . '>' . e($v . ' (' . $k . ')') . '</option>'; ?></select></label><button>שמירה</button></form></div>
<div class="card"><h2>הקמת הוראת קבע באשראי</h2>
<p class="mu">חלון כרטיס האשראי הוא של נדרים פלוס (אייפרם), ופרטי הכרטיס לא עוברים דרך המערכת שלנו. נדרים פלוס מאשרים לשרת שלנו שההוראה הוקמה בכתובת (Callback) שנשלחת איתה בכל בקשה. סיסמת האימות (ApiValid) אינה סודית והיא מופיעה במסך מפתחות ה-API שלהם. אם הוגדר סוד חתימה (HMAC) בנדרים פלוס, יש להזינו גם כאן, ואז האישור נבדק לפי החתימה במקום לפי כתובת IP.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="savecard">
<label>סיסמת אימות (ApiValid)<input name="apivalid" value="<?= e(nedarim_apivalid()) ?>" autocomplete="off" required></label>
<label>סוד חתימה (HMAC, לא חובה)<input name="hmac" type="password" autocomplete="new-password" placeholder="<?= nedarim_hmac_key() !== '' ? 'שמור. להחלפה יש להקליד חדש' : 'ריק = אימות לפי IP' ?>"></label>
<button>שמירה</button></form>
<p class="mu">כתובת האישור בכל בקשה נוצרת אוטומטית, בצורה: <code><?= e(nedarim_cb_url('TOKEN')) ?></code></p></div><?php endif; ?>
<?php page_foot();
