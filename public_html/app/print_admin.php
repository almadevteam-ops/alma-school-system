<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_can_manage($u)) redirect('print.php');
$msg = (string)($_GET['msg'] ?? ''); $err = ''; $newKey = ''; $newSid = 0; $newName = '';
if (!print_ready()) { page_head('ניהול הדפסה'); echo '<h1>ניהול הדפסה</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  $sid = (int)($_POST['sid'] ?? 0); $stn = $sid ? print_station_get($sid) : null;
  if ($stn && $u['role'] !== 'admin' && !in_array($sid, array_map(fn($x) => (int)$x['id'], print_allowed_stations((int)$u['id'])), true)) { $stn = null; $err = 'אין לך הרשאה לתחנה הזו.'; }
  if ($act === 'secflag' && $u['role'] === 'admin') {
    setting_set('print_sec_admin', isset($_POST['on']) ? '1' : '0', (string)$u['username']); audit('print_sec_admin', 'print', '', isset($_POST['on']) ? 'הופעלה הרשאת ניהול הדפסות למזכירות' : 'כובתה הרשאת ניהול הדפסות למזכירות');
    $msg = isset($_POST['on']) ? 'המזכירות יכולות לנהל תחנות, מדפסות ומכסות.' : 'ההרשאה למזכירות כובתה. הן ימשיכו לראות כרטיסים, דשבורדים ויומן.';
  } elseif ($act === 'st_add') {
    $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80); $own = (int)($_POST['owner'] ?? 0) ?: null;
    if ($nm === '') $err = 'צריך לתת שם לתחנה (למשל שם המזכירה).';
    else {
      $newKey = bin2hex(random_bytes(20)); $first = !print_stations();
      db()->prepare('INSERT INTO print_stations (name, owner_id, is_default, key_hash, printers, created_at) VALUES (?,?,?,?,?,?)')->execute([$nm, $own, $first ? 1 : 0, hash('sha256', $newKey), '[]', now()]);
      $newSid = (int)db()->lastInsertId(); print_station_key_store($newSid, $newKey); $newName = $nm; audit('print_station', 'print', (string)$newSid, 'נוספה תחנה: ' . $nm); $msg = 'התחנה נוספה. עכשיו מורידים את קובץ ההתקנה ומריצים אותו במחשב של התחנה.';
    }
  } elseif ($act === 'st_newkey' && $stn) {
    $newKey = bin2hex(random_bytes(20)); db()->prepare('UPDATE print_stations SET key_hash = ?, seen_at = 0 WHERE id = ?')->execute([hash('sha256', $newKey), $sid]);
    print_station_key_store($sid, $newKey); $newSid = $sid; $newName = $stn['name']; audit('print_station_key', 'print', (string)$sid, 'מפתח חדש לתחנה: ' . $stn['name']); $msg = 'נוצר מפתח חדש לתחנה "' . $stn['name'] . '". הוא מוצג פעם אחת בלבד, והמפתח הקודם של התחנה הזו כבר לא תקף.';
  } elseif ($act === 'st_keep' && $stn) {   // הורדת קובץ התקנה בלי ליצור מפתח חדש (המחשב המחובר ממשיך לעבוד)
    $k = print_station_key($stn);
    if ($k === null) { $newKey = bin2hex(random_bytes(20)); db()->prepare('UPDATE print_stations SET key_hash = ?, seen_at = 0 WHERE id = ?')->execute([hash('sha256', $newKey), $sid]); print_station_key_store($sid, $newKey); $msg = 'נוצר מפתח קבוע לתחנה. מעכשיו אפשר להוריד את קובץ ההתקנה שוב בלי ליצור מפתח חדש.'; audit('print_station_key', 'print', (string)$sid, 'מפתח קבוע לתחנה: ' . $stn['name']); }
    else { $newKey = $k; $msg = 'קובץ ההתקנה מוכן. הוא משתמש באותו מפתח, כך שהמחשבים שכבר מחוברים ממשיכים לעבוד.'; }
    $newSid = $sid; $newName = $stn['name'];
  } elseif ($act === 'st_save' && $stn) {
    $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80); $own = (int)($_POST['owner'] ?? 0) ?: null;
    if ($nm === '') $err = 'צריך שם לתחנה.';
    else { db()->prepare('UPDATE print_stations SET name = ?, owner_id = ? WHERE id = ?')->execute([$nm, $own, $sid]); audit('print_station', 'print', (string)$sid, 'עודכנה תחנה: ' . $nm); $msg = 'התחנה נשמרה.'; }
  } elseif ($act === 'st_default' && $stn) {
    db()->exec('UPDATE print_stations SET is_default = 0'); db()->prepare('UPDATE print_stations SET is_default = 1 WHERE id = ?')->execute([$sid]); $msg = 'התחנה "' . $stn['name'] . '" היא עכשיו תחנת ברירת המחדל (למורות ולמי שאין לה תחנה).';
  } elseif ($act === 'st_del' && $stn) {
    if ((int)$stn['is_default'] === 1 && count(print_stations()) > 1) $err = 'זו תחנת ברירת המחדל. קודם בחרי תחנה אחרת כברירת מחדל.';
    else { db()->prepare('UPDATE print_jobs SET station_id = NULL WHERE station_id = ? AND status = \'queued\'')->execute([$sid]); db()->prepare('DELETE FROM print_stations WHERE id = ?')->execute([$sid]); audit('print_station', 'print', (string)$sid, 'נמחקה תחנה: ' . $stn['name']); $msg = 'התחנה נמחקה.'; }
  } elseif ($act === 'printer' && $stn) {
    $pn = trim((string)($_POST['printer'] ?? ''));
    if ($pn !== '' && !in_array($pn, print_station_printers($stn), true)) $err = 'המדפסת שנבחרה לא ברשימת המדפסות שהתחנה דיווחה עליהן.';
    else { db()->prepare('UPDATE print_stations SET printer = ? WHERE id = ?')->execute([$pn, $sid]); audit('print_printer', 'print', (string)$sid, ($pn === '' ? 'ברירת מחדל' : 'נבחרה מדפסת') . ' · ' . $stn['name']); $msg = $pn === '' ? 'ההדפסה בתחנה תתבצע במדפסת ברירת המחדל של המחשב.' : 'המדפסת נשמרה. ההדפסה הבאה בתחנה הזו תצא ממנה.'; }
  } elseif ($act === 'quota') {
    $d = max(0, min(100000, (int)($_POST['def'] ?? 0))); setting_set('print_quota_default', (string)$d, $u['username']);
    foreach ((array)($_POST['q'] ?? []) as $id => $v) {
      $v = trim((string)$v); $id = (int)$id;
      db()->prepare('UPDATE users SET print_quota = ? WHERE id = ?')->execute([$v === '' ? null : max(0, min(100000, (int)$v)), $id]);
    }
    if (print_has_approval()) foreach ((array)($_POST['apr'] ?? []) as $id => $_) { $id = (int)$id; db()->prepare("UPDATE users SET print_approval = ? WHERE id = ? AND role = 'teacher'")->execute([isset($_POST['ap'][$id]) ? 1 : 0, $id]); }
    setting_set('print_keep_days', (string)max(0, min(365, (int)($_POST['keep'] ?? 30))), $u['username']);
    audit('print_quota', 'print', '', 'ברירת מחדל ' . $d . ' · שמירת קבצים ' . max(0, min(365, (int)($_POST['keep'] ?? 30))) . ' ימים · אישור מזכירה עודכן'); $msg = 'ההגדרות נשמרו.';
  } elseif ($act === 'cancel') {
    $msg = print_cancel((int)($_POST['id'] ?? 0), null) ? 'ההדפסה בוטלה.' : 'אי אפשר לבטל: ההדפסה כבר התחילה או הסתיימה.';
  }
}
print_housekeeping();
$def = print_default_quota(); $stations = $u['role'] === 'admin' ? print_stations() : print_allowed_stations((int)$u['id']); $owners = db()->query("SELECT id, display_name FROM users WHERE active = 1 AND role IN ('secretary','admin') ORDER BY display_name")->fetchAll();
$teachers = db()->query("SELECT id, display_name, username, role, print_quota" . (print_has_approval() ? ', print_approval' : '') . " FROM users WHERE active = 1 AND role IN ('teacher','printer','secretary','admin') ORDER BY FIELD(role,'teacher','printer','secretary','admin'), display_name")->fetchAll();
$used = []; foreach ($teachers as $t) $used[(int)$t['id']] = print_used((int)$t['id']);
$cur = (int)($_GET['st'] ?? 0); $curSt = null; foreach ($stations as $x) if ((int)$x['id'] === $cur) $curSt = $x;
if ($cur && !$curSt) $cur = 0;
if (($act ?? '') === 'st_del') $cur = 0;
$jq = db()->prepare('SELECT j.*, u.display_name who FROM print_jobs j LEFT JOIN users u ON u.id = j.user_id ' . ($cur ? 'WHERE j.station_id = ? ' : '') . 'ORDER BY j.id DESC LIMIT 60'); $jq->execute($cur ? [$cur] : []); $jobs = $jq->fetchAll();
$base = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . '/app/print_agent.php';
page_head('הדפסות');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_admin.php'); ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<?php if ($u['role'] === 'admin'): ?>
<form method="post" class="card bar"><?= csrf_field() ?><input type="hidden" name="act" value="secflag">
  <label class="chk"><input type="checkbox" name="on" value="1"<?= setting_get('print_sec_admin', '1') === '1' ? ' checked' : '' ?>> המזכירות יכולות לנהל תחנות, מדפסות ומכסות (רק את זה רואה המנהלת)</label><button class="sec">שמירה</button></form>
<?php endif; ?>
<h2>תחנות הדפסה</h2>
<p class="mu">תחנה היא מחשב בבית הספר שמחובר למדפסת. לכל מזכירה אפשר להגדיר תחנה משלה: ההדפסות שהיא שולחת (גם מכרטיס מורה) יוצאות רק במחשב שלה. הדפסות של מורות ושל מי שאין לה תחנה יוצאות בתחנת ברירת המחדל.</p>
<?php if ($newKey !== ''): ?>
<div class="card"><p class="ok"><b>המפתח של "<?= e($newName) ?>" נוצר.</b> הורידי את קובץ ההתקנה והריצי אותו במחשב של התחנה (לחיצה כפולה). הוא מוריד ומתקין הכול לבד, כולל המפתח.</p>
  <form method="post" action="print_installer.php" class="inl"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($newKey) ?>"><button>הורדת קובץ התקנה (install-alma-print.bat)</button></form>
  <p class="mu">אם Windows שואל "להפעיל בכל זאת?" מאשרים. אחרי ההתקנה אפשר למחוק את הקובץ.</p>
  <details><summary>התקנה ידנית (לא נדרש)</summary><p>המפתח (מוצג פעם אחת): <code class="key" dir="ltr"><?= e($newKey) ?></code></p><p>כתובת השרת לסוכן: <code dir="ltr"><?= e($base) ?></code></p></details></div>
<?php endif; ?>
<?php if (!$cur): ?>
<div class="stgrid">
<?php foreach ($stations as $st): $sa = print_station_age($st); $pc = count(print_station_printers($st)); $on = $sa !== null && $sa < 300; ?>
  <a class="card tile stt <?= $on ? 'on' : 'off' ?>" href="print_admin.php?st=<?= (int)$st['id'] ?>">
    <span class="mu">תחנה<?= (int)$st['is_default'] ? ' · ברירת מחדל' : '' ?></span>
    <b class="stn"><?= e($st['name']) ?></b>
    <span><?= $on ? '<span class="ok">● מחוברת</span>' : '<span class="er">● לא מחוברת</span>' ?></span>
    <span class="mu"><?= $pc ?> מדפסות · לחצו לכניסה</span>
  </a>
<?php endforeach; ?>
</div>
<?php if (!$stations): ?><p class="mu">עוד לא הוגדרה תחנה. אפשר להוסיף למטה.</p><?php endif; ?>
<?php else: ?>
<p class="np"><a class="btn sec" href="print_admin.php">‹ כל התחנות</a></p>
<?php endif; ?>
<?php foreach ($cur ? [$curSt] : [] as $st): $sid = (int)$st['id']; $sa = print_station_age($st); $pls = print_station_printers($st); $chosen = (string)$st['printer']; ?>
<div class="card pst">
  <form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="st_save"><input type="hidden" name="sid" value="<?= $sid ?>">
    <label>שם התחנה<input name="name" value="<?= e($st['name']) ?>" maxlength="80" required></label>
    <label>מזכירה שמדפיסה בה<select name="owner"><option value="">— אף אחת (ברירת מחדל) —</option><?php foreach ($owners as $o): ?><option value="<?= (int)$o['id'] ?>"<?= (int)$st['owner_id'] === (int)$o['id'] ? ' selected' : '' ?>><?= e($o['display_name']) ?></option><?php endforeach; ?></select></label>
    <button class="sec">שמירה</button></form>
  <p><?= $sa === null ? '<span class="er">עדיין לא התחברה.</span>' : ($sa < 300 ? '<span class="ok">מחוברת (פנתה לפני ' . (int)$sa . ' שניות)</span>' : '<span class="er">לא מחוברת: הפנייה האחרונה לפני ' . (int)round($sa / 60) . ' דקות.</span>') ?><?= (int)$st['is_default'] ? ' · <b>תחנת ברירת מחדל</b>' : '' ?></p>
  <?php if (!$pls): ?><p class="mu">התחנה עוד לא דיווחה על מדפסות. אחרי שהסוכן יופעל במחשב שלה, רשימת המדפסות תופיע כאן אוטומטית (תוך כדקה) ותוכלי לבחור.</p>
  <?php else: ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="printer"><input type="hidden" name="sid" value="<?= $sid ?>">
    <p class="mu">המדפסות שהמחשב מזהה. סמני באיזו מהן להדפיס:</p>
    <?php foreach ($pls as $pn): ?><label class="rad"><input type="radio" name="printer" value="<?= e($pn) ?>"<?= $pn === $chosen ? ' checked' : '' ?>> <?= e($pn) ?></label><?php endforeach; ?>
    <label class="rad"><input type="radio" name="printer" value=""<?= $chosen === '' ? ' checked' : '' ?>> ברירת המחדל של המחשב</label>
    <?php if ($chosen !== '' && !in_array($chosen, $pls, true)): ?><p class="er">המדפסת שנבחרה (<?= e($chosen) ?>) כבר לא מופיעה ברשימה.</p><?php endif; ?>
    <button>שמירת בחירה</button></form>
  <?php endif; ?>
  <div class="bar">
    <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="st_keep"><input type="hidden" name="sid" value="<?= $sid ?>"><button class="sec"><?= print_station_key($st) !== null ? 'הורדת קובץ התקנה (בלי לנתק)' : 'יצירת מפתח קבוע וקובץ התקנה' ?></button></form>
    <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="st_newkey"><input type="hidden" name="sid" value="<?= $sid ?>"><button class="sec" data-confirm="מפתח חדש מנתק את המחשב שמחובר כרגע לתחנה הזו עד שיתקינו בו מחדש. להמשיך?">מפתח חדש (מנתק את המחשב הנוכחי)</button></form>
    <?php if (!(int)$st['is_default']): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="st_default"><input type="hidden" name="sid" value="<?= $sid ?>"><button class="sec">הפיכה לברירת מחדל</button></form><?php endif; ?>
    <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="st_del"><input type="hidden" name="sid" value="<?= $sid ?>"><button class="dg" data-confirm="למחוק את התחנה &quot;<?= e($st['name']) ?>&quot;?">מחיקה</button></form>
  </div>
</div>
<?php endforeach; ?>
<?php if (!$cur): ?>
<form method="post" class="card bar"><?= csrf_field() ?><input type="hidden" name="act" value="st_add">
  <label>תחנה חדשה: שם<input name="name" maxlength="80" placeholder="למשל: מזכירה רחל" required></label>
  <label>מזכירה שמדפיסה בה<select name="owner"><option value="">— אף אחת —</option><?php foreach ($owners as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['display_name']) ?></option><?php endforeach; ?></select></label>
  <button>הוספת תחנה</button>
</form>
<p class="mu">התקנה במחשב: לוחצים "הורדת קובץ התקנה" בתחנה המתאימה ומריצים אותו באותו מחשב, פעם אחת בלבד. המפתח נשמר באתר, ולכן אין צורך ליצור מפתח חדש או להתקין שוב. המדפסות של המחשב מתעדכנות באתר מעצמן.</p>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="quota">
  <h2>מכסת עמודים חודשית</h2>
  <p class="mu">עמודים כפול עותקים. עבודות שבוטלו או נכשלו לא נספרות. אפשר להשאיר שדה ריק כדי להשתמש בברירת המחדל.</p>
  <label>ברירת מחדל לכל משתמשת (עמודים בחודש)<input type="number" name="def" value="<?= $def ?>" min="0" max="100000"></label>
  <label>כמה ימים לשמור קובץ שהודפס, להדפסה חוזרת (0 = למחוק מיד אחרי ההדפסה)<input type="number" name="keep" value="<?= print_keep_days() ?>" min="0" max="365"></label>
  <p class="mu">הקבצים נשמרים מוצפנים, ורק מורה (על שלה), מזכירה ומנהלת יכולות לצפות בהם או להדפיס אותם שוב.</p>
  <table class="prt"><tr><th>משתמשת</th><th>תפקיד</th><th>נוצל החודש</th><th>מכסה אישית</th><?php if (print_has_approval()): ?><th>אישור מזכירה לפני הדפסה</th><?php endif; ?></tr>
  <?php foreach ($teachers as $t): ?>
    <tr><td data-l="משתמשת"><?= e($t['display_name']) ?></td><td data-l="תפקיד"><?= e(ROLES[$t['role']] ?? $t['role']) ?></td><td data-l="נוצל"><?= $used[(int)$t['id']] ?></td>
      <td data-l="מכסה"><input type="number" name="q[<?= (int)$t['id'] ?>]" value="<?= $t['print_quota'] === null ? '' : (int)$t['print_quota'] ?>" placeholder="<?= $def ?>" min="0" max="100000"></td>
      <?php if (print_has_approval()): ?><td data-l="אישור מזכירה"><?php if ($t['role'] === 'teacher'): ?><input type="hidden" name="apr[<?= (int)$t['id'] ?>]" value="1"><label class="chk"><input type="checkbox" name="ap[<?= (int)$t['id'] ?>]" value="1"<?= (int)($t['print_approval'] ?? 0) === 1 ? ' checked' : '' ?>> דורש אישור</label><?php else: ?><span class="mu">—</span><?php endif; ?></td><?php endif; ?></tr>
  <?php endforeach; ?></table>
  <button>שמירת הגדרות</button>
</form>
<?php endif; ?>
<h2><?= $cur ? 'ההדפסות בתחנה "' . e($curSt['name']) . '"' : 'כל ההדפסות' ?> (60 אחרונות)</h2>
<?php if (!$jobs): ?><p class="mu">אין הדפסות.</p><?php else: ?>
<table class="prt"><tr><th>#</th><th>מי</th><th>קובץ</th><th>עמ׳ × עותקים</th><th>נשלח</th><th>מצב</th><th></th></tr>
<?php foreach ($jobs as $j): ?>
  <tr><td data-l="#"><?= (int)$j['id'] ?></td><td data-l="מי"><?= e($j['who'] ?? '-') ?></td><td data-l="קובץ"><?= e($j['orig_name']) ?></td><td data-l="עמודים"><?= (int)$j['pages'] ?> × <?= (int)$j['copies'] ?> · <?= e($j['paper']) ?><?= $j['duplex'] ? ' · דו־צדדי' : '' ?></td>
    <td data-l="נשלח"><?= e(date('d/m H:i', strtotime($j['created_at']))) ?></td>
    <td data-l="מצב"><span class="pill pj-<?= e($j['status']) ?>"><?= e(PRINT_STATUS[$j['status']] ?? $j['status']) ?></span><?php if ($j['error'] !== ''): ?> <span class="er"><?= e($j['error']) ?></span><?php endif; ?></td>
    <td><?php if (print_job_has_file($j)): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="print_view.php?id=<?= (int)$j['id'] ?>">צפייה</a> <?php endif; if (in_array($j['status'], ['done', 'failed'], true) && print_job_has_file($j)) echo print_reprint_form((int)$j['id']); ?><?php if (in_array($j['status'], ['queued', 'pending'], true)): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="sec">ביטול</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
<?php page_foot(); ?>
