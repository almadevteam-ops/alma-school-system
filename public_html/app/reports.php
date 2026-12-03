<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary', 'finance']);
$allowed = reports_allowed($u['role']); $cat = reports_catalog();
$q = trim((string)($_GET['q'] ?? '')); $r = (string)($_GET['r'] ?? ''); $why = ''; $nomatch = false;

// בקשה בטקסט חופשי: מתרגמים לדוח ופרמטרים ומעבירים לדף הדוח (המשתמשת יכולה לתקן בטופס)
$aiMsg = ''; $usedAi = false;
if ($q !== '' && $r === '') {
  $hit = null;
  if (ai_enabled() && ai_rate_ok((int)$u['id'])) {   // בינה מלאכותית: מבינה כל ניסוח. נשלח רק נוסח הבקשה (בלי נתונים)
    $plan = ai_report_plan(mb_substr($q, 0, 300), $allowed); $usedAi = true;
    if ($plan && isset($plan['clarify'])) $aiMsg = $plan['clarify']; elseif ($plan) $hit = $plan;
    audit('ai_ask', 'report', '', $plan ? ($plan['id'] ?? 'clarify') : 'fallback');
  }
  if (!$hit && $aiMsg === '') $hit = reports_interpret(mb_substr($q, 0, 300), $allowed);   // גיבוי: כללים בעברית על השרת
  if ($hit) { $qs = ['r' => $hit['id'], 'why' => $hit['why'], 'q' => $q]; foreach ($hit['params'] as $k => $v) $qs['p_' . $k] = $v; redirect('reports.php?' . http_build_query($qs)); }
  $nomatch = true;
}
$params = []; $head = []; $rows = []; $note = '';
if ($r !== '') {
  if (!isset($allowed[$r])) fail_page(404, 'הדוח לא נמצא או שאין לך הרשאה אליו.');
  $in = []; foreach ($cat[$r]['params'] as $d) { $k = 'p_' . $d['k']; if (isset($_GET[$k])) $in[$d['k']] = $_GET[$k]; }
  $params = reports_clean($r, $in); $why = mb_substr((string)($_GET['why'] ?? ''), 0, 200);
  try { [$head, $rows, $note] = reports_run($r, $params, $u); } catch (Throwable $e) { error_log('[alma] report ' . $r . ': ' . $e->getMessage()); fail_page(500, 'הפקת הדוח נכשלה.'); }
  $fname = preg_replace('/[^\p{L}\p{N}\-]+/u', '-', $cat[$r]['title']) . '-' . date('Y-m-d');
  if (($_GET['f'] ?? '') === 'csv') {
    audit('report_export', 'system', $r, count($rows) . ' שורות · ' . reports_filter_text($r, $params));
    $cell = function ($v): string { $v = bidi_fix((string)$v); return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false && !is_numeric($v)) ? "'" . $v : $v; };
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $fname . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, array_map($cell, $head), ',', '"', '');
    foreach ($rows as $row) fputcsv($o, array_map($cell, $row), ',', '"', ''); exit;
  }
}
$self = fn(array $o = []) => 'reports.php?' . http_build_query(array_filter(array_merge($r !== '' ? ['r' => $r, 'why' => $why, 'q' => $q] + array_combine(array_map(fn($k) => 'p_' . $k, array_keys($params)), array_map(fn($v) => is_bool($v) ? ($v ? '1' : '') : $v, $params)) : [], $o), fn($v) => $v !== '' && $v !== [] && $v !== null));
page_head($r !== '' ? $cat[$r]['title'] : 'מרכז דוחות');
$examples = ['מי לא שילם', 'מי בפיגור מעל 1000', 'מי שילם הכול בספטמבר עד נובמבר', 'לא שילמו כלל באוקטובר', 'תלמידות בכיתה ח עם טלפון הורים', 'הוצאות בלי חשבונית', 'חשבוניות פתוחות לתשלום', 'הנחות שממתינות לאישור'];
?>
<h1>מרכז דוחות<?= $r !== '' ? ' <span class="mu">· ' . e($cat[$r]['title']) . '</span>' : '' ?></h1>
<form method="get" action="reports.php" class="rptq np">
  <label class="sr" for="rq">בקשה לדוח</label>
  <input id="rq" name="q" value="<?= e($q) ?>" maxlength="300" placeholder="כתבו מה אתם רוצים, למשל: מי לא שילם באוקטובר עד דצמבר" autocomplete="off">
  <button>הפקת דוח</button>
</form>
<?php if ($nomatch): ?><p class="er"><?= $aiMsg !== '' ? e($aiMsg) : 'לא הצלחתי להבין את הבקשה. אפשר לנסות ניסוח אחר, או לבחור דוח מהרשימה למטה.' ?></p><?php endif; ?>
<?php if ($r === ''): ?>
  <p class="mu np"><?= ai_enabled() ? 'החיפוש החכם מבין כל ניסוח בעברית ובונה את הדוח. נשלח אליו רק נוסח הבקשה, בלי נתוני תלמידות, גבייה או בנק.' : 'החיפוש מבין בקשות נפוצות בעברית (מי שילם, מי בפיגור, חודשים, סכומים, כיתות, ספקים וחשבוניות) ופועל על השרת בלבד.' ?> דוגמאות:</p>
  <p class="np chips"><?php foreach ($examples as $x) echo '<a class="chip" href="reports.php?q=' . e(urlencode($x)) . '">' . e($x) . '</a> '; ?></p>
  <?php $groups = []; foreach ($allowed as $id => $d) $groups[$d['group']][$id] = $d; foreach ($groups as $g => $items): ?>
    <h2><?= e($g) ?></h2>
    <div class="cards">
      <?php foreach ($items as $id => $d): ?><a class="card rcard" href="reports.php?r=<?= e($id) ?>"><b><?= e($d['title']) ?></b><span class="mu"><?= e($d['desc']) ?></span></a><?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <p class="mu np">דוחות נוספים: <a href="exports.php">ייצוא נתונים (רשימת תלמידות מלאה, גבייה לפי חודשים)</a><?php if ($u['role'] === 'admin'): ?> · <a href="print_dash.php">דשבורדי הדפסות</a> · <a href="audit.php">יומן פעולות</a><?php endif; ?></p>
<?php else: ?>
  <?php if ($why !== ''): ?><p class="filt np">הבנתי: <b><?= e($why) ?></b>. אפשר לשנות את הסינון בטופס שלמטה.</p><?php endif; ?>
  <form method="get" action="reports.php" class="bar np rptf"><input type="hidden" name="r" value="<?= e($r) ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
    <?php foreach ($cat[$r]['params'] as $d): $k = 'p_' . $d['k']; $v = $params[$d['k']]; ?>
      <?php if ($d['type'] === 'sel'): ?><label><?= e($d['label']) ?><select name="<?= e($k) ?>"><?php foreach ($d['opts'] as $ov => $ol) echo '<option value="' . e((string)$ov) . '"' . ((string)$ov === (string)$v ? ' selected' : '') . '>' . e($ol) . '</option>'; ?></select></label>
      <?php elseif ($d['type'] === 'num'): ?><label><?= e($d['label']) ?><input name="<?= e($k) ?>" inputmode="numeric" value="<?= $v ? e((string)$v) : '' ?>" size="7"></label>
      <?php elseif ($d['type'] === 'text'): ?><label><?= e($d['label']) ?><input name="<?= e($k) ?>" value="<?= e((string)$v) ?>" maxlength="80"></label>
      <?php elseif ($d['type'] === 'date'): ?><label><?= e($d['label']) ?><input type="date" name="<?= e($k) ?>" value="<?= e((string)$v) ?>"></label>
      <?php elseif ($d['type'] === 'bool'): ?><label class="chk"><input type="checkbox" name="<?= e($k) ?>" value="1"<?= $v ? ' checked' : '' ?>> <?= e($d['label']) ?></label>
      <?php elseif ($d['type'] === 'months'): ?><fieldset class="mfs"><legend><?= e($d['label']) ?></legend><?php foreach (SCHOOL_MONTHS as $m => $nm) echo '<label class="chk"><input type="checkbox" name="' . e($k) . '[]" value="' . $m . '"' . (in_array($m, $v, true) ? ' checked' : '') . '> ' . e($nm) . '</label> '; ?></fieldset>
      <?php endif; ?>
    <?php endforeach; ?>
    <button>עדכון הדוח</button> <a class="btn sec" href="reports.php">כל הדוחות</a>
  </form>
  <?php $ft = reports_filter_text($r, $params); ?>
  <p><b><?= count($rows) ?></b> שורות<?= $note !== '' ? ' · ' . e($note) : '' ?><?= $ft !== '' ? '<br><span class="mu">' . e($ft) . '</span>' : '' ?></p>
  <p class="bar np"><a class="btn" href="<?= e($self(['f' => 'csv', 'fmt' => 'xlsx'])) ?>">הורדת Excel</a> <a class="btn sec" href="<?= e($self(['f' => 'csv'])) ?>">CSV</a> <button type="button" class="sec" data-print="1">🖨 הדפסה / PDF</button></p>
  <?php if (!$rows): ?><p class="mu emp">אין שורות שמתאימות לסינון.</p><?php else: $cap = 2000; ?>
    <div class="sc stk"><table><tr><?php foreach ($head as $h) echo '<th>' . e($h) . '</th>'; ?></tr>
    <?php foreach (array_slice($rows, 0, $cap) as $row) { echo '<tr>'; foreach ($row as $c) echo '<td' . (is_numeric($c) ? ' class="n"' : '') . '>' . e(is_float($c) ? number_format($c, fmod($c, 1) == 0.0 ? 0 : 2) : (string)$c) . '</td>'; echo '</tr>'; } ?>
    </table></div>
    <?php if (count($rows) > $cap) echo '<p class="mu">מוצגות ' . $cap . ' השורות הראשונות. ההורדה ל-Excel כוללת את כל השורות.</p>'; ?>
  <?php endif; ?>
<?php endif; ?>
<?php page_foot();
