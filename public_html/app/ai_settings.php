<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']);
$msg = ''; $err = ''; $who = (string)($u['name'] ?: $u['username']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'key') {
    $k = trim((string)($_POST['key'] ?? ''));
    if (!preg_match('/^sk-[A-Za-z0-9_\-]{20,300}$/', $k)) $err = 'המפתח לא נראה תקין. מפתח של Anthropic מתחיל ב-sk-.';
    else { setting_set('ai_key_enc', enc_text($k, 'ai:key'), $who); setting_set('ai_on', '1', $who); audit('ai_settings', 'settings', '', 'נשמר מפתח (מוצפן)'); $msg = 'המפתח נשמר מוצפן, והבינה המלאכותית הופעלה. אפשר לבדוק למטה.'; }
  } elseif ($act === 'remove') { setting_set('ai_key_enc', '', $who); audit('ai_settings', 'settings', '', 'המפתח הוסר'); $msg = 'המפתח הוסר. החיפוש והעוזר חוזרים לעבוד לפי כללים בלבד.'; }
  elseif ($act === 'opts') {
    $m = trim((string)($_POST['model'] ?? '')); if (!preg_match('/^[a-z0-9.\-]{3,60}$/', $m)) $m = AI_DEFAULT_MODEL;
    setting_set('ai_model', $m, $who); setting_set('ai_on', isset($_POST['on']) ? '1' : '0', $who); audit('ai_settings', 'settings', '', 'דגם ' . $m . ' · ' . (isset($_POST['on']) ? 'פעיל' : 'כבוי')); $msg = 'נשמר.';
  } elseif ($act === 'test') {
    if (!ai_key()) $err = 'עוד לא הוזן מפתח.';
    else { $r = ai_call('ענה במילה אחת בעברית.', 'כתוב: תקין', 20); if ($r !== null) $msg = 'החיבור תקין. תשובת המודל: ' . mb_substr(trim($r), 0, 40); else $err = 'החיבור נכשל (קוד ' . ($GLOBALS['ai_last_error'] ?? '?') . '). בדקו שהמפתח נכון ושיש בחשבון Anthropic אשראי, ושהשרת רשאי לפנות החוצה.'; }
  }
}
$hint = ai_key_hint();
page_head('בינה מלאכותית');
?>
<h1>בינה מלאכותית</h1>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<div class="card">
  <p><b>מה זה נותן:</b> חיפוש חכם במרכז הדוחות (כותבים בכל ניסוח "מי לא שילם באוקטובר" וזה מפיק את הדוח), ורובוט עזרה בכל עמוד שעונה "איפה עושים" ו"איך מבצעים", מוביל לדף הנכון ומחפש תלמידות ותיקים. בלי מפתח, שניהם ממשיכים לעבוד לפי כללים בסיסיים.</p>
  <p><b>מה נשלח החוצה:</b> רק נוסח השאלה (מספרים ארוכים כמו ת.ז. וטלפון מוסתרים) ותיאור המערכת. <b>לעולם לא נשלחים נתוני תלמידות, גבייה, בנק או מסמכים.</b> הדוח עצמו נבנה אצלנו, על השרת. כדאי לא לכתוב שמות תלמידות בשאלות לדוחות.</p>
  <p class="mu">פועל על Claude של Anthropic. מגבלות: 40 שאלות לשעה לכל משתמשת ו-600 ליום לכל המערכת, כדי לשלוט בעלות.</p>
</div>
<form method="post" class="card" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="act" value="key">
  <h2>מפתח API</h2>
  <p class="mu">את המפתח מקבלים בחשבון Anthropic (console.anthropic.com ← API Keys). מזינים אותו כאן בלבד, הוא נשמר מוצפן ואינו מוצג שוב. אין להדביק אותו בצ'אט או בהודעות.</p>
  <p><?= $hint !== '' ? '<span class="ok">✓ מפתח שמור (נגמר ב-<bdi dir="ltr">' . e($hint) . '</bdi>)</span>' : '<span class="er">לא הוזן מפתח.</span>' ?></p>
  <label>מפתח חדש<input type="password" name="key" dir="ltr" autocomplete="new-password" placeholder="sk-ant-…" required></label>
  <button><?= $hint !== '' ? 'החלפת מפתח' : 'שמירת מפתח' ?></button>
</form>
<?php if ($hint !== ''): ?>
<form method="post" class="card bar"><?= csrf_field() ?><input type="hidden" name="act" value="opts">
  <label class="chk"><input type="checkbox" name="on" value="1"<?= setting_get('ai_on', '1') === '1' ? ' checked' : '' ?>> בינה מלאכותית פעילה</label>
  <label>דגם<input name="model" dir="ltr" value="<?= e(ai_model()) ?>" size="24"></label><button class="sec">שמירה</button></form>
<div class="card bar">
  <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="test"><button>בדיקת חיבור</button></form>
  <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="remove"><button class="dg" data-confirm="להסיר את המפתח?">הסרת המפתח</button></form>
</div>
<?php endif; ?>
<?php page_foot();
