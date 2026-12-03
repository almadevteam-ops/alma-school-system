<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_ready()) { page_head('הדפסות'); echo '<h1>הדפסות</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$tid = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$t = db()->prepare("SELECT id, display_name FROM users WHERE id = ? AND role = 'teacher' AND active = 1"); $t->execute([$tid]); $t = $t->fetch();
if (!$t) redirect('print_teachers.php');
$ym = print_month_arg((string)($_GET['m'] ?? '')); $msg = (string)($_GET['msg'] ?? ''); $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'send') {
    if (!once_take('print')) redirect('print_teacher.php?id=' . $tid . '&msg=' . rawurlencode('ההדפסה כבר נשלחה.'));
    [$jid, $e] = print_submit($_FILES['pdf'] ?? [], $tid, (int)($_POST['copies'] ?? 1), isset($_POST['duplex']), (string)($_POST['paper'] ?? 'A4'), (int)$u['id'], (int)($_POST['station'] ?? 0) ?: null);
    if ($jid) {
      $j = db()->prepare('SELECT pages, copies, orig_name FROM print_jobs WHERE id = ?'); $j->execute([$jid]); $j = $j->fetch();
      audit('print_submit', 'print', (string)$jid, $j['orig_name'] . ' · ' . $j['pages'] . ' עמ׳ × ' . $j['copies'] . ' · בשם ' . $t['display_name']);
      redirect('print_teacher.php?id=' . $tid . '&msg=' . rawurlencode('נשלח להדפסה בשם ' . $t['display_name'] . ' (' . $j['pages'] . ' עמודים). המכונה בבית הספר תדפיס בדקות הקרובות.'));
    }
    $err = $e;
  } elseif ($act === 'quota') {
    $v = trim((string)($_POST['quota'] ?? ''));
    db()->prepare('UPDATE users SET print_quota = ? WHERE id = ?')->execute([$v === '' ? null : max(0, min(100000, (int)$v)), $tid]);
    audit('print_quota', 'print', (string)$tid, $t['display_name'] . ': ' . ($v === '' ? 'ברירת מחדל' : (int)$v)); $msg = $v === '' ? 'המכסה חזרה לברירת המחדל.' : 'המכסה נשמרה.';
  } elseif ($act === 'approval' && print_can_manage($u) && print_has_approval()) {
    $on = isset($_POST['on']) ? 1 : 0; db()->prepare('UPDATE users SET print_approval = ? WHERE id = ?')->execute([$on, $tid]);
    audit('print_approval', 'print', (string)$tid, $t['display_name'] . ': ' . ($on ? 'ההדפסות עוברות לאישור מזכירה' : 'הדפסה אוטומטית')); $msg = $on ? 'מעכשיו ההדפסות של ' . $t['display_name'] . ' ימתינו לאישור מזכירה.' : 'מעכשיו ההדפסות של ' . $t['display_name'] . ' יודפסו אוטומטית.';
  } elseif ($act === 'cancel') {
    if (print_cancel((int)($_POST['id'] ?? 0), $tid)) { audit('print_cancel', 'print', (string)(int)$_POST['id'], 'מכרטיס ' . $t['display_name']); $msg = 'ההדפסה בוטלה.'; } else $err = 'אי אפשר לבטל: ההדפסה כבר התחילה או הסתיימה.';
  }
}
$quota = print_quota_of($tid); $used = print_used($tid); $left = max(0, $quota - $used); $pc = $quota > 0 ? min(100, (int)round($used / $quota * 100)) : 100;
$allowed = print_allowed_stations((int)$u['id']); $stn = print_station_for($tid, (int)$u['id']);
$from = $ym . '-01 00:00:00'; $to = date('Y-m-d H:i:s', strtotime($from . ' +1 month'));
$q = db()->prepare('SELECT j.*, b.display_name by_name FROM print_jobs j LEFT JOIN users b ON b.id = j.by_user_id WHERE j.user_id = ? AND j.created_at >= ? AND j.created_at < ? ORDER BY j.id DESC LIMIT 100'); $q->execute([$tid, $from, $to]); $jobs = $q->fetchAll();
page_head('כרטיס מורה: ' . $t['display_name']);
?>
<h1>הדפסות</h1>
<?php print_tabs('print_teachers.php'); ?>
<p><a href="print_teachers.php">→ כל המורות</a></p>
<h2>כרטיס מורה: <?= e($t['display_name']) ?></h2>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<?php print_station_note($stn); ?>
<div class="card prq">
  <div class="prh"><b>מכסת עמודים החודש</b><span class="mu">נוצלו <?= $used ?> מתוך <?= $quota ?> · נשארו <b><?= $left ?></b></span></div>
  <svg class="pbar<?= $pc >= 90 ? ' hot' : '' ?>" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect class="bg" width="100" height="8"/><rect class="fg" width="<?= $pc ?>" height="8"/></svg>
  <form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="quota"><input type="hidden" name="id" value="<?= $tid ?>">
    <label>מכסה חודשית אישית (עמודים)<input type="number" name="quota" min="0" max="100000" value="<?= db()->query('SELECT print_quota FROM users WHERE id = ' . $tid)->fetchColumn() ?? '' ?>" placeholder="<?= print_default_quota() ?>"></label>
    <button class="sec">שמירת מכסה</button> <span class="mu">ריק = ברירת המחדל (<?= print_default_quota() ?>). המורה עצמה לא יכולה לשנות את המכסה.</span></form>
</div>
<?php if (print_has_approval() && print_can_manage($u)): ?><form method="post" class="card bar"><?= csrf_field() ?><input type="hidden" name="act" value="approval"><input type="hidden" name="id" value="<?= $tid ?>">
  <label class="chk"><input type="checkbox" name="on" value="1"<?= print_needs_approval($tid) ? ' checked' : '' ?>> ההדפסות של <?= e($t['display_name']) ?> עוברות לאישור מזכירה לפני שהן מודפסות</label> <button class="sec">שמירה</button> <span class="mu">לא מסומן = מודפס אוטומטית. הדפסה ששולחת מזכירה בשם המורה מאושרת מראש.</span></form><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card prf"><?= csrf_field() ?><?= once_field('print') ?><input type="hidden" name="act" value="send"><input type="hidden" name="id" value="<?= $tid ?>">
  <h3 class="wide">הדפסה בשם <?= e($t['display_name']) ?></h3>
  <label class="wide">קובץ PDF להדפסה (עד 20MB)<input type="file" name="pdf" required accept="application/pdf,.pdf"></label>
  <?php if (count($allowed) > 1): ?><label>תחנת הדפסה<select name="station"><?php foreach ($allowed as $st): ?><option value="<?= (int)$st['id'] ?>"<?= $stn && (int)$stn['id'] === (int)$st['id'] ? ' selected' : '' ?>><?= e($st['name']) ?><?= print_station_ok($st) ? '' : ' (לא מחוברת)' ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label>מספר עותקים<input type="number" name="copies" value="1" min="1" max="<?= PRINT_MAX_COPIES ?>" required></label>
  <label>גודל נייר<select name="paper"><option value="A4">A4</option><option value="A3">A3</option></select></label>
  <label class="chk"><input type="checkbox" name="duplex" value="1" checked> הדפסה דו־צדדית</label>
  <div class="wide"><button>שליחה להדפסה</button> <span class="mu">ההדפסה תירשם על שם המורה ותיספר במכסה שלה.</span></div>
</form>
<h2>דשבורד חודשי</h2>
<?php print_month_chips($ym, 'print_teacher.php', '&amp;id=' . $tid); print_dash_panel($t, $ym, false); ?>
<h2>ההדפסות של <?= e($t['display_name']) ?> ב<?= e(print_month_label($ym)) ?></h2>
<?php print_jobs_table($jobs); ?>
<?php page_foot(); ?>
