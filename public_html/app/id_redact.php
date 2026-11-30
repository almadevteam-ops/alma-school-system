<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
if (!sf_has_red()) { page_head('טשטוש תעודות זהות'); echo '<h1>טשטוש תעודות זהות</h1><p class="aptn">כדי להפעיל את הכלי יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$sid = (int)($_GET['student'] ?? 0);
$q = db()->prepare("SELECT f.id, f.kind, f.orig_name, f.mime, f.student_id, s.name sname FROM student_files f LEFT JOIN students s ON s.id = f.student_id WHERE f.redacted = 0 AND f.kind IN ('id','parent_id','spach')" . ($sid ? ' AND f.student_id = ?' : '') . ' ORDER BY f.id'); $q->execute($sid ? [$sid] : []);
$rows = $q->fetchAll();
$all = redact_pending_count();
page_head('טשטוש תעודות זהות');
?>
<h1>טשטוש תאריך הנפקה בסריקות זהות <span class="mu">(<?= count($rows) ?> ממתינות)</span></h1>
<p class="mu">הכלי עובר קובץ אחרי קובץ: מזהה בדפדפן את שורת "תאריך הנפקה", ממלא אותה בצבע אחיד, ומציג לאישור (אפשר לסמן ידנית). אחרי האישור הקובץ המקורי נמחק לצמיתות מהשרת ומוחלף בגרסה המטושטשת. גיבויים שנוצרו בעבר עשויים עדיין להכיל את המקור.</p>
<?php if ($sid): ?><p><a href="id_redact.php">הצגת כל הקבצים הממתינים (<?= $all ?>)</a></p><?php endif; ?>
<?php if (!$rows): ?><p class="ok">אין סריקות זהות שממתינות לטשטוש.</p><?php else: ?>
<p><button type="button" id="idr-start">התחלת טשטוש</button> <span class="mu" id="idr-stat" aria-live="polite"></span></p>
<table class="idrt"><tr><th>תלמידה</th><th>סוג</th><th>קובץ</th><th>מצב</th></tr>
<?php foreach ($rows as $r): ?>
  <tr data-fid="<?= (int)$r['id'] ?>" data-name="<?= e($r['orig_name']) ?>"><td data-l="תלמידה"><a href="student.php?id=<?= (int)$r['student_id'] ?>&amp;open=docs"><?= e($r['sname'] ?? '-') ?></a></td><td data-l="סוג"><?= e(FILE_KINDS[$r['kind']] ?? $r['kind']) ?></td><td data-l="קובץ"><?= e($r['orig_name']) ?></td><td data-l="מצב" class="idr-s">ממתין</td></tr>
<?php endforeach; ?></table>
<form id="idr-form" hidden><?= csrf_field() ?></form>
<?php endif; ?>
<?php page_foot(); ?>
