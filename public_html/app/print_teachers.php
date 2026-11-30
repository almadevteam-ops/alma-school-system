<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_ready()) { page_head('הדפסות'); echo '<h1>הדפסות</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$ts = print_teacher_list();
page_head('כרטיסי מורות');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_teachers.php'); ?>
<p class="mu">כרטיס לכל מורה. כשמורה מבקשת שתדפיסי בשבילה, נכנסים לכרטיס שלה ושולחים להדפסה משם: ההדפסה נרשמת על שמה ונספרת במכסה שלה.</p>
<?php if (!$ts): ?><p class="mu">עוד אין משתמשות עם תפקיד "מורה". אפשר להוסיף בדף המשתמשות.</p><?php else: ?>
<div class="pgrid">
<?php foreach ($ts as $t): $id = (int)$t['id']; $quota = print_quota_of($id); $used = print_used($id); $pc = $quota > 0 ? min(100, (int)round($used / $quota * 100)) : 100;
  $q = db()->prepare("SELECT COUNT(*) FROM print_jobs WHERE user_id = ? AND status = 'queued'"); $q->execute([$id]); $wait = (int)$q->fetchColumn(); ?>
  <a class="card pcard" href="print_teacher.php?id=<?= $id ?>">
    <b><?= e($t['display_name']) ?></b>
    <span class="mu">נוצלו <?= $used ?> מתוך <?= $quota ?><?= $wait ? ' · ' . $wait . ' ממתינות' : '' ?></span>
    <svg class="pbar<?= $pc >= 90 ? ' hot' : '' ?>" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect class="bg" width="100" height="8"/><rect class="fg" width="<?= $pc ?>" height="8"/></svg>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_foot(); ?>
