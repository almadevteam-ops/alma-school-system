<?php
// משתמשות הדפסה: חשבונות שרואים רק את מסך ההדפסה. המנהלת, או מזכירה שהמנהלת הסמיכה (למשל שרה), מוסיפה ומנהלת אותם.
// לא נוגעים בשום משתמשת אחרת (רק תפקיד "משתמשת הדפסה"), וכל חשבון חייב אימות דו-שלבי.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_can_add_users($u)) redirect('print.php');
$msg = ''; $err = ''; $errf = '';
if (!print_ready()) { page_head('משתמשות הדפסה'); echo '<h1>משתמשות הדפסה</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$roleOk = (function () { try { $c = db()->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(); return $c && str_contains((string)$c['Type'], 'printer'); } catch (Throwable $t) { return false; } })();
$mine = fn(int $id): ?array => (function () use ($id) { $q = db()->prepare("SELECT * FROM users WHERE id = ? AND role = 'printer'"); $q->execute([$id]); return $q->fetch() ?: null; })();
$allowedIds = array_map(fn($x) => (int)$x['id'], $u['role'] === 'admin' ? print_stations() : print_allowed_stations((int)$u['id']));
$setStations = function (int $uid, array $want) use ($allowedIds): void {
  $want = array_values(array_intersect(array_map('intval', $want), $allowedIds));   // אפשר לתת רק תחנות שהמנהלת/ת עצמה רשאית אליהן
  db()->prepare('DELETE FROM print_station_users WHERE user_id = ? AND station_id IN (' . ($allowedIds ? implode(',', $allowedIds) : '0') . ')')->execute([$uid]);
  foreach ($want as $sid) db()->prepare('INSERT IGNORE INTO print_station_users (user_id, station_id) VALUES (?,?)')->execute([$uid, $sid]);
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? ''); $uid = (int)($_POST['uid'] ?? 0);
  if (!$roleOk) $err = 'צריך להריץ "עדכון מסד נתונים" תחילה.';
  elseif ($act === 'create') {
    $un = trim((string)($_POST['username'] ?? '')); $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100); $pw = (string)($_POST['pw'] ?? '');
    $byMail = ($_POST['method'] ?? '') === 'email'; $mail = $byMail ? mb_substr(trim((string)($_POST['mail'] ?? '')), 0, 150) : '';
    if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $un)) { $err = 'שם משתמש: 3–60 תווים באנגלית, ספרות או . _ @ -'; $errf = 'username'; }
    elseif ($nm === '') { $err = 'נא למלא שם תצוגה.'; $errf = 'name'; }
    elseif ($e = pw_ok($pw)) { $err = $e; $errf = 'pw'; }
    elseif ($byMail && !filter_var($mail, FILTER_VALIDATE_EMAIL)) { $err = 'לאימות במייל נדרשת כתובת מייל תקינה.'; $errf = 'mail'; }
    else {
      try {
        db()->prepare("INSERT INTO users (username, display_name, pass_hash, role, created_at, mfa_method, mfa_email, totp_enabled) VALUES (?,?,?,'printer',?,?,?,?)")->execute([$un, $nm, hash_pw($pw), now(), $byMail ? 'email' : 'app', $mail, $byMail ? 1 : 0]);
        $nid = (int)db()->lastInsertId(); $setStations($nid, (array)($_POST['st'] ?? []));
        audit('user_create', 'user', $un, 'משתמשת הדפסה · אימות: ' . ($byMail ? 'מייל' : 'אפליקציה') . ' · ע"י ' . $u['username']); $msg = 'משתמשת ההדפסה נוצרה.' . ($byMail ? ' בכניסה היא תקבל קוד במייל.' : ' בכניסה הראשונה היא תגדיר אפליקציית אימות.');
      } catch (PDOException $x) { $err = 'שם המשתמש כבר קיים.'; $errf = 'username'; }
    }
  } elseif (!($x = $mine($uid))) { $err = 'המשתמשת לא נמצאה (אפשר לנהל כאן רק משתמשות הדפסה).'; }
  elseif ($act === 'toggle') { db()->prepare('UPDATE users SET active = 1 - active, pw_ver = pw_ver + 1 WHERE id = ?')->execute([$uid]); audit('user_toggle', 'user', (string)$uid, 'משתמשת הדפסה'); $msg = 'עודכן.'; }
  elseif ($act === 'reset') {
    $pw = (string)($_POST['pw'] ?? '');
    if ($e = pw_ok($pw)) $err = $e;
    else { db()->prepare('UPDATE users SET pass_hash = ?, pw_ver = pw_ver + 1 WHERE id = ?')->execute([hash_pw($pw), $uid]); audit('user_pw_reset', 'user', (string)$uid, 'משתמשת הדפסה'); $msg = 'הסיסמה אופסה, והמשתמשת נותקה מכל המכשירים.'; }
  } elseif ($act === 'reset2fa') {
    db()->prepare("UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_step = 0, mfa_method = 'app', mfa_code_hash = NULL, pw_ver = pw_ver + 1 WHERE id = ?")->execute([$uid]);
    db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$uid]); audit('2fa_reset', 'user', (string)$uid, 'משתמשת הדפסה'); $msg = 'האימות הדו-שלבי אופס. בכניסה הבאה היא תגדיר אותו מחדש.';
  } elseif ($act === 'stations') { $setStations($uid, (array)($_POST['st'] ?? [])); audit('print_user_stations', 'user', (string)$uid, 'עודכנו תחנות'); $msg = 'התחנות נשמרו.'; }
}
$stations = $u['role'] === 'admin' ? print_stations() : print_allowed_stations((int)$u['id']);
$list = db()->query("SELECT * FROM users WHERE role = 'printer' ORDER BY display_name")->fetchAll();
$link = []; try { foreach (db()->query('SELECT user_id, station_id FROM print_station_users')->fetchAll() as $r) $link[(int)$r['user_id']][(int)$r['station_id']] = true; } catch (Throwable $t) { }
$kp = ($err !== '' && ($_POST['act'] ?? '') === 'create') ? $_POST : [];
$bad = fn(string $k) => $errf === $k ? ' class="bad" aria-invalid="true"' : '';
page_head('משתמשות הדפסה');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_users.php'); ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<p class="mu">משתמשת הדפסה רואה רק את מסך ההדפסה: שליחת PDF למדפסת בתחנות שהוגדרו לה, בתוך מכסת העמודים. היא מתחברת בשם משתמש וסיסמה ובאימות דו-שלבי, ואין לה גישה לתלמידות, לגבייה או לכל חלק אחר במערכת.</p>
<h2>משתמשות הדפסה (<?= count($list) ?>)</h2>
<?php if (!$list): ?><p class="mu">עוד לא נוספו משתמשות הדפסה.</p><?php endif; ?>
<?php foreach ($list as $x): $uid = (int)$x['id'];
  $hid = fn(string $a) => csrf_field() . '<input type="hidden" name="act" value="' . $a . '"><input type="hidden" name="uid" value="' . $uid . '">'; ?>
<div class="card<?= $x['active'] ? '' : ' off' ?>">
  <p><b><?= e($x['display_name']) ?></b> · <bdi dir="ltr"><?= e($x['username']) ?></bdi> · <?= $x['active'] ? '<span class="st on">פעילה</span>' : '<span class="st off">מושבתת</span>' ?> · אימות: <?= $x['totp_enabled'] ? '<span class="ok">✓ ' . ($x['mfa_method'] === 'email' ? 'קוד במייל' : 'אפליקציה') . '</span>' : '<span class="er">יוגדר בכניסה הראשונה</span>' ?><?= $x['last_login'] ? ' · כניסה אחרונה <bdi dir="ltr">' . e(date('d/m/Y H:i', strtotime((string)$x['last_login']))) . '</bdi>' : '' ?></p>
  <?php if ($stations): ?><form method="post" class="bar"><?= $hid('stations') ?><span>תחנות מותרות:</span>
    <?php foreach ($stations as $st): ?><label class="chk"><input type="checkbox" name="st[]" value="<?= (int)$st['id'] ?>"<?= isset($link[$uid][(int)$st['id']]) ? ' checked' : '' ?>> <?= e($st['name']) ?></label><?php endforeach; ?>
    <button class="sec">שמירת תחנות</button></form><?php endif; ?>
  <form method="post" class="bar"><?= $hid('reset') ?><label>סיסמה חדשה<input type="password" name="pw" autocomplete="new-password" placeholder="10+ תווים, אותיות וספרות"></label><button class="sec">איפוס סיסמה</button></form>
  <div class="bar">
    <?php if ($x['totp_enabled']): ?><form method="post" class="inl"><?= $hid('reset2fa') ?><button class="sec" data-confirm="לאפס את האימות הדו-שלבי?">איפוס אימות דו-שלבי</button></form><?php endif; ?>
    <form method="post" class="inl"><?= $hid('toggle') ?><button class="<?= $x['active'] ? 'dg' : '' ?>"><?= $x['active'] ? 'השבתה' : 'הפעלה' ?></button></form>
  </div>
</div>
<?php endforeach; ?>
<form method="post" class="card" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="act" value="create">
  <h2>הוספת משתמשת הדפסה</h2>
  <div class="fg">
    <label>שם תצוגה<input name="name" required value="<?= e((string)($kp['name'] ?? '')) ?>"<?= $bad('name') ?>></label>
    <label>שם משתמש (אנגלית)<input name="username" required dir="ltr" value="<?= e((string)($kp['username'] ?? '')) ?>"<?= $bad('username') ?>></label>
    <label>סיסמה (10+ תווים, אותיות וספרות)<input name="pw" type="password" required autocomplete="new-password"<?= $bad('pw') ?>></label>
    <label>אימות דו-שלבי<select name="method"><option value="app">אפליקציית אימות בטלפון</option><option value="email"<?= ($kp['method'] ?? '') === 'email' ? ' selected' : '' ?>>קוד שנשלח למייל</option></select></label>
    <label>כתובת מייל (רק לאימות במייל)<input type="email" name="mail" dir="ltr" value="<?= e((string)($kp['mail'] ?? '')) ?>"<?= $bad('mail') ?>></label>
  </div>
  <?php if ($stations): ?><p>תחנות מותרות: <?php foreach ($stations as $st): ?><label class="chk"><input type="checkbox" name="st[]" value="<?= (int)$st['id'] ?>"> <?= e($st['name']) ?></label> <?php endforeach; ?></p><?php endif; ?>
  <p><button>הוספה</button></p>
</form>
<?php page_foot();
