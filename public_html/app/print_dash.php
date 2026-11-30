<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!print_ready()) { page_head('הדפסות'); echo '<h1>הדפסות</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$ym = print_month_arg((string)($_GET['m'] ?? '')); $ts = print_teacher_list();
if (isset($_GET['csv'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="print-' . $ym . '.csv"');
  echo "\xEF\xBB\xBF"; $o = fopen('php://output', 'w'); fputcsv($o, ['מורה', 'חודש', 'עמודים שהודפסו', 'עבודות', 'ממתינים', 'נכשלו', 'מכסה'], ',', '"', '');
  foreach ($ts as $t) { $s = print_month_stats((int)$t['id'], $ym); fputcsv($o, [$t['display_name'], $ym, $s['done'], $s['jobs'], $s['queued'], $s['failed'], print_quota_of((int)$t['id'])], ',', '"', ''); }
  exit;
}
$tot = ['done' => 0, 'jobs' => 0, 'failed' => 0, 'queued' => 0]; $rows = [];
foreach ($ts as $t) { $s = print_month_stats((int)$t['id'], $ym); foreach ($tot as $k => $_) $tot[$k] += $s[$k]; $rows[] = [$t, $s]; }
usort($rows, fn($a, $b) => $b[1]['done'] <=> $a[1]['done']);
page_head('דשבורדים חודשיים');
?>
<h1>הדפסות</h1>
<?php print_tabs('print_dash.php'); print_month_chips($ym, 'print_dash.php'); ?>
<h2>סיכום <?= e(print_month_label($ym)) ?></h2>
<div class="card"><div class="pkpi"><div><b><?= $tot['done'] ?></b><span>עמודים שהודפסו</span></div><div><b><?= $tot['jobs'] ?></b><span>עבודות</span></div><div><b><?= $tot['queued'] ?></b><span>ממתינים</span></div><div><b><?= $tot['failed'] ?></b><span>נכשלו</span></div></div>
  <a class="btn sec" href="print_dash.php?m=<?= e($ym) ?>&amp;csv=1&amp;fmt=xlsx">ייצוא Excel</a></div>
<h2>דשבורד לכל מורה</h2>
<?php if (!$rows): ?><p class="mu">אין משתמשות עם תפקיד "מורה".</p><?php else: ?>
<div class="pgrid"><?php foreach ($rows as [$t, $s]) print_dash_panel($t, $ym); ?></div>
<?php endif; ?>
<?php page_foot(); ?>
