<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_ready()) { page_head('הדפסות'); echo '<h1>הדפסות</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$msg = (string)($_GET['msg'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if ((string)($_POST['act'] ?? '') === 'cancel') { $id = (int)($_POST['id'] ?? 0); if (print_cancel($id, null)) { audit('print_cancel', 'print', (string)$id, 'מהיומן'); $msg = 'ההדפסה בוטלה.'; } else $msg = 'אי אפשר לבטל: ההדפסה כבר התחילה או הסתיימה.'; }
}
print_housekeeping();
$ym = print_month_arg((string)($_GET['m'] ?? '')); $who = (int)($_GET['u'] ?? 0);
$users = db()->query("SELECT id, display_name, role FROM users WHERE active = 1 AND role IN ('teacher','printer','secretary','admin') ORDER BY FIELD(role,'teacher','printer','secretary','admin'), display_name")->fetchAll();
$from = $ym . '-01 00:00:00'; $to = date('Y-m-d H:i:s', strtotime($from . ' +1 month'));
$sql = 'SELECT j.*, w.display_name who, b.display_name by_name, st.name station FROM print_jobs j LEFT JOIN users w ON w.id = j.user_id LEFT JOIN users b ON b.id = j.by_user_id LEFT JOIN print_stations st ON st.id = j.station_id WHERE j.created_at >= ? AND j.created_at < ?';
$par = [$from, $to]; if ($who) { $sql .= ' AND j.user_id = ?'; $par[] = $who; }
$q = db()->prepare($sql . ' ORDER BY j.id DESC LIMIT 300'); $q->execute($par); $jobs = $q->fetchAll();
page_head('כל ההדפסות');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_log.php'); ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; ?>
<p class="mu">כל ההדפסות של כל המורות והמזכירות, בכל התחנות.</p>
<?php print_month_chips($ym, 'print_log.php', $who ? '&amp;u=' . $who : ''); ?>
<form method="get" class="bar"><input type="hidden" name="m" value="<?= e($ym) ?>">
  <label>משתמשת<select name="u"><option value="">כולן</option><?php foreach ($users as $x): ?><option value="<?= (int)$x['id'] ?>"<?= $who === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['display_name']) ?> (<?= e(ROLES[$x['role']] ?? $x['role']) ?>)</option><?php endforeach; ?></select></label>
  <button class="sec">סינון</button></form>
<?php if (!$jobs): ?><p class="mu">אין הדפסות בחודש זה.</p><?php else: ?>
<table class="prt"><tr><th>#</th><th>של מי</th><th>קובץ</th><th>עמ׳ × עותקים</th><th>תחנה</th><th>נשלח</th><th>מצב</th><th></th></tr>
<?php foreach ($jobs as $j): ?>
  <tr><td data-l="#"><?= (int)$j['id'] ?></td><td data-l="של מי"><?= e($j['who'] ?? '-') ?><?= $j['by_name'] ? ' <span class="mu">(נשלח ע"י ' . e($j['by_name']) . ')</span>' : '' ?></td><td data-l="קובץ"><?= e($j['orig_name']) ?></td>
    <td data-l="עמודים"><?= (int)$j['pages'] ?> × <?= (int)$j['copies'] ?> · <?= e($j['paper']) ?><?= $j['duplex'] ? ' · דו־צדדי' : '' ?></td><td data-l="תחנה"><?= e($j['station'] ?? '-') ?></td>
    <td data-l="נשלח"><?= e(date('d/m H:i', strtotime($j['created_at']))) ?></td>
    <td data-l="מצב"><span class="pill pj-<?= e($j['status']) ?>"><?= e(PRINT_STATUS[$j['status']] ?? $j['status']) ?></span><?php if ($j['error'] !== ''): ?> <span class="er"><?= e($j['error']) ?></span><?php endif; if (($j['reject_note'] ?? '') !== ''): ?> <span class="er"><?= e($j['reject_note']) ?></span><?php endif; ?></td>
    <td><?php if (print_job_has_file($j)): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="print_view.php?id=<?= (int)$j['id'] ?>">צפייה</a> <?php endif; if (in_array($j['status'], ['done', 'failed'], true) && print_job_has_file($j)) echo print_reprint_form((int)$j['id']); ?><?php if (in_array($j['status'], ['queued', 'pending'], true)): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="sec">ביטול</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
<?php page_foot(); ?>
