<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_ready()) { page_head('הדפסות'); echo '<h1>הדפסות</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$msg = (string)($_GET['msg'] ?? '');
print_housekeeping();
$pend = []; $done = [];
if (print_has_approval()) {
  $pend = db()->query("SELECT j.*, w.display_name who, st.name station FROM print_jobs j LEFT JOIN users w ON w.id = j.user_id LEFT JOIN print_stations st ON st.id = j.station_id WHERE j.status = 'pending' ORDER BY j.id")->fetchAll();
  $done = db()->query("SELECT j.*, w.display_name who, a.display_name appr FROM print_jobs j LEFT JOIN users w ON w.id = j.user_id LEFT JOIN users a ON a.id = j.approved_by WHERE j.approved_by IS NOT NULL OR j.status = 'rejected' ORDER BY j.id DESC LIMIT 15")->fetchAll();
}
page_head('אישור הדפסות');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_approve.php'); ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; ?>
<?php if (!print_has_approval()): ?><p class="er card">יש להריץ "עדכון מסד נתונים" כדי להפעיל אישור הדפסות.</p><?php else: ?>
<p class="mu">כאן מופיעות הדפסות של מורות שהוגדר להן "אישור מזכירה". לוחצים "צפייה" כדי לראות את הקובץ, ואז מאשרים או דוחים כל הדפסה בנפרד. הדפסה שלא טופלה 7 ימים נסגרת. את ההגדרה לכל מורה קובעים בכרטיס המורה או בדף "מדפסת, מכסות ויומן".</p>
<h2>ממתינות לאישור (<?= count($pend) ?>)</h2>
<?php if (!$pend): ?><p class="card mu">אין הדפסות שממתינות לאישור.</p><?php else: ?>
<table class="prt"><tr><th>מורה</th><th>קובץ</th><th>עמ׳ × עותקים</th><th>תחנה</th><th>נשלח</th><th>קובץ</th><th>החלטה</th></tr>
<?php foreach ($pend as $j): ?>
  <tr><td data-l="מורה"><?= e($j['who'] ?? '-') ?></td><td data-l="קובץ"><?= e($j['orig_name']) ?></td>
    <td data-l="עמודים"><?= (int)$j['pages'] ?> × <?= (int)$j['copies'] ?> = <?= (int)$j['pages'] * (int)$j['copies'] ?> · <?= e($j['paper']) ?><?= $j['duplex'] ? ' · דו־צדדי' : '' ?></td><td data-l="תחנה"><?= e($j['station'] ?? '-') ?></td>
    <td data-l="נשלח"><?= e(date('d/m H:i', strtotime($j['created_at']))) ?></td>
    <td><?php if (print_job_has_file($j)): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="print_view.php?id=<?= (int)$j['id'] ?>">צפייה</a><?php else: ?><span class="er">אין קובץ</span><?php endif; ?></td>
    <td><form method="post" action="print_job.php" class="inl"><?= csrf_field() ?><input type="hidden" name="back" value="print_approve.php"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
      <button name="act" value="approve">אישור</button> <input name="note" maxlength="200" placeholder="סיבת דחייה (לא חובה)" aria-label="סיבת דחייה"> <button name="act" value="reject" class="dg" data-confirm="לדחות את ההדפסה ולמחוק את הקובץ?">דחייה</button></form></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
<?php if ($done): ?><h2>טופלו לאחרונה</h2>
<table class="prt"><tr><th>מורה</th><th>קובץ</th><th>החלטה</th><th>על ידי</th><th>מצב</th></tr>
<?php foreach ($done as $j): ?>
  <tr><td data-l="מורה"><?= e($j['who'] ?? '-') ?></td><td data-l="קובץ"><?= e($j['orig_name']) ?></td><td data-l="החלטה"><?= $j['status'] === 'rejected' ? 'נדחתה' . ($j['reject_note'] !== '' ? ': ' . e($j['reject_note']) : '') : 'אושרה ' . e(date('d/m H:i', strtotime((string)$j['approved_at']))) ?></td><td data-l="על ידי"><?= e($j['appr'] ?? 'אוטומטי') ?></td>
    <td data-l="מצב"><span class="pill pj-<?= e($j['status']) ?>"><?= e(PRINT_STATUS[$j['status']] ?? $j['status']) ?></span></td></tr>
<?php endforeach; ?></table><?php endif; ?>
<?php endif; ?>
<?php page_foot(); ?>
