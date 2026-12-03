<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
require_role(['admin']);
// יומן פעולות: מי עשה מה ומתי, בכל האתר. סינון לפי משתמשת, פעולה, פריט, תאריך וטקסט חופשי.
$g = fn(string $k) => trim((string)($_GET[$k] ?? ''));
$fu = $g('u'); $fa = $g('a'); $fq = mb_substr($g('q'), 0, 100); $fd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $g('from')) ? $g('from') : ''; $ft = preg_match('/^\d{4}-\d{2}-\d{2}$/', $g('to')) ? $g('to') : '';
$fe = $g('e'); $fi = mb_substr($g('i'), 0, 60);
$w = ["action <> 'view'"]; $a = [];
if ($fu !== '') { $w[] = 'username = ?'; $a[] = $fu; }
if ($fa !== '') { $w[] = 'action = ?'; $a[] = $fa; }
if ($fe !== '') { $w[] = 'entity = ?'; $a[] = $fe; }
if ($fi !== '') { $w[] = 'entity_id = ?'; $a[] = $fi; }
if ($fd !== '') { $w[] = 'created_at >= ?'; $a[] = $fd . ' 00:00:00'; }
if ($ft !== '') { $w[] = 'created_at <= ?'; $a[] = $ft . ' 23:59:59'; }
if ($fq !== '') { $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $fq) . '%'; $w[] = '(detail LIKE ? OR entity_id LIKE ? OR action LIKE ?)'; array_push($a, $like, $like, $like); }
$wh = 'WHERE ' . implode(' AND ', $w);
$cnt = db()->prepare("SELECT COUNT(*) FROM audit_log $wh"); $cnt->execute($a); $total = (int)$cnt->fetchColumn();
$per = 100; $pages = max(1, (int)ceil($total / $per)); $p = max(1, min($pages, (int)($_GET['p'] ?? 1)));
if (($_GET['csv'] ?? '') === '1') {
  $q = db()->prepare("SELECT created_at, username, action, entity, entity_id, detail, ip FROM audit_log $wh ORDER BY id DESC LIMIT 20000"); $q->execute($a);
  audit('report_export', 'system', 'audit', $total . ' שורות');
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="audit-' . date('Y-m-d') . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['זמן', 'משתמשת', 'פעולה', 'פריט', 'מזהה', 'פירוט', 'IP'], ',', '"', '');
  foreach ($q->fetchAll() as $r) { $r['action'] = audit_label((string)$r['action']); fputcsv($o, array_map(fn($v) => csv_safe(bidi_fix((string)$v)), array_values($r)), ',', '"', ''); } exit;
}
$q = db()->prepare("SELECT * FROM audit_log $wh ORDER BY id DESC LIMIT $per OFFSET " . (($p - 1) * $per)); $q->execute($a); $rows = $q->fetchAll();
$users = db()->query('SELECT DISTINCT username FROM audit_log WHERE username <> \'\' ORDER BY username')->fetchAll(PDO::FETCH_COLUMN);
$acts = db()->query("SELECT DISTINCT action FROM audit_log WHERE action <> 'view' ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
$qs = fn(array $o = []) => 'audit.php?' . http_build_query(array_filter(['u' => $fu, 'a' => $fa, 'q' => $fq, 'from' => $fd, 'to' => $ft, 'e' => $fe, 'i' => $fi, 'p' => $p] + [], fn($v) => $v !== '' && $v !== null) + $o);
$pg = fn(int $n) => 'audit.php?' . http_build_query(array_filter(['u' => $fu, 'a' => $fa, 'q' => $fq, 'from' => $fd, 'to' => $ft, 'e' => $fe, 'i' => $fi, 'p' => $n], fn($v) => $v !== ''));
page_head('יומן פעולות');
?>
<h1>יומן פעולות <span class="mu">· מי עשה מה ומתי</span></h1>
<form method="get" class="bar card np">
  <label>משתמשת<select name="u"><option value="">הכול</option><?php foreach ($users as $x) echo '<option' . ($fu === $x ? ' selected' : '') . '>' . e($x) . '</option>'; ?></select></label>
  <label>פעולה<select name="a"><option value="">הכול</option><?php foreach ($acts as $x) echo '<option value="' . e($x) . '"' . ($fa === $x ? ' selected' : '') . '>' . e(audit_label($x)) . '</option>'; ?></select></label>
  <label>מתאריך<input type="date" name="from" value="<?= e($fd) ?>"></label><label>עד תאריך<input type="date" name="to" value="<?= e($ft) ?>"></label>
  <label>חיפוש בפירוט<input type="search" name="q" value="<?= e($fq) ?>" placeholder="שם, סכום, מספר תיק…"></label>
  <?php if ($fe !== '' || $fi !== ''): ?><input type="hidden" name="e" value="<?= e($fe) ?>"><input type="hidden" name="i" value="<?= e($fi) ?>"><span class="chip">פריט: <?= e($fe . ' ' . $fi) ?></span><?php endif; ?>
  <button>סינון</button> <a class="btn sec" href="audit.php">ניקוי</a> <a class="btn sec" href="<?= e($pg($p) . '&csv=1') ?>">ייצוא Excel/CSV</a>
</form>
<p><b><?= $total ?></b> פעולות<?= $pages > 1 ? ' · עמוד ' . $p . ' מתוך ' . $pages : '' ?>. כל תנועה, תשלום ושינוי באתר נרשמים כאן עם שם המבצעת, השעה וכתובת ה-IP.</p>
<div class="card sc stk"><table>
<tr><th>זמן</th><th>משתמשת</th><th>פעולה</th><th>פריט</th><th>פירוט</th><th>IP</th></tr>
<?php foreach ($rows as $r): ?>
<tr><td class="n"><bdi dir="ltr"><?= e(date('d/m/Y H:i', strtotime((string)$r['created_at']))) ?></bdi></td><td><a href="<?= e('audit.php?u=' . rawurlencode((string)$r['username'])) ?>"><?= e($r['username']) ?></a></td><td><?= e(audit_label((string)$r['action'])) ?></td>
<td><?php if ($r['entity'] !== '' && $r['entity_id'] !== ''): ?><a href="<?= e('audit.php?e=' . rawurlencode((string)$r['entity']) . '&i=' . rawurlencode((string)$r['entity_id'])) ?>" title="כל הפעולות על הפריט הזה"><?= e($r['entity'] . ' ' . $r['entity_id']) ?></a><?php else: ?><?= e($r['entity'] . ' ' . $r['entity_id']) ?><?php endif; ?></td>
<td><?= e($r['detail']) ?></td><td><bdi dir="ltr"><?= e($r['ip']) ?></bdi></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="mu">אין פעולות שמתאימות לסינון.</td></tr><?php endif; ?>
</table></div>
<?php if ($pages > 1): ?><p class="np"><?php if ($p > 1) echo '<a class="btn sec" href="' . e($pg($p - 1)) . '">הקודם</a> '; if ($p < $pages) echo '<a class="btn sec" href="' . e($pg($p + 1)) . '">הבא</a>'; ?></p><?php endif; ?>
<?php page_foot();
