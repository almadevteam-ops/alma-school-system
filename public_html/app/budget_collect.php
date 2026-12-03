<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']);
$msg = ''; $err = '';
$ys = budget_years(); $yr = (string)($_GET['y'] ?? ''); $s = ctype_digit($yr) && in_array((int)$yr, $ys, true) ? (int)$yr : budget_year_current();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  if ((string)($_POST['act'] ?? '') === 'set') {
    $t = str_replace(',', '.', trim((string)($_POST['tol'] ?? ''))); $who = (string)($u['name'] ?: $u['username']);
    if (!is_numeric($t) || (float)$t < 0 || (float)$t > 500) $err = 'הסבילות צריכה להיות מספר בין 0 ל-500.';
    else {
      setting_set('cr_tol', (string)(float)$t, $who);
      foreach (CR_METHODS as $m => $_) setting_set('cr_kw_' . $m, mb_substr(trim((string)($_POST['kw'][$m] ?? '')), 0, 400), $who);
      audit('cr_settings', 'budget', '', 'סבילות ' . (float)$t . ' ומילות זיהוי עודכנו'); $msg = 'ההגדרות נשמרו.';
    }
  }
}
$R = cr_build($s); $kw = cr_kw();
$dm = (string)($_GET['d'] ?? ''); $dk = (string)($_GET['k'] ?? ''); $det = preg_match('/^\d{4}-\d{2}$/', $dm) && isset(CR_METHODS[$dk]) ? cr_detail($s, $dm, $dk) : null;
$diffTot = round($R['tot']['bank'] - $R['tot']['col'], 2);
page_head('גבייה מול בנק');
?>
<h1>גבייה מול בנק</h1>
<?php if ($msg) echo '<p class="ok card">' . e($msg) . '</p>'; if ($err) echo '<p class="er card">' . e($err) . '</p>'; ?>
<p class="mu">משווה לכל חודש וכל אמצעי גבייה בין מה שנרשם כנגבה בכרטיסי הגבייה לבין הכנסות שנכנסו בפועל לבנק (מתנועות הבנק שיובאו). הפרש של כמה שקלים בודדים לשורה (עמלות אשראי) נחשב תקין, והפרש שנובע ממועדי זיכוי שונים מתאזן במצטבר. זיהוי שורות הבנק נעשה לפי מילות זיהוי שאפשר לערוך למטה. במזומן אין בדיקה, כי הוא לא עובר בבנק.</p>
<nav class="bar" aria-label="שנת לימודים"><?php foreach ($ys as $y): ?><a class="btn<?= $y === $s ? '' : ' sec' ?>" href="budget_collect.php?y=<?= $y ?>"><?= e(budget_year_label($y)) ?></a> <?php endforeach; ?></nav>
<div class="tiles">
  <div class="tile"><span class="mu">נגבה (אשראי, צ׳קים, הו״ק, העברות)</span><b><?= e(budget_money0($R['tot']['col'])) ?></b></div>
  <div class="tile"><span class="mu">נכנס לבנק</span><b><?= e(budget_money0($R['tot']['bank'])) ?></b></div>
  <div class="tile"><span class="mu">הפרש (בנק פחות גבייה)</span><b class="<?= abs($diffTot) <= cr_tol() * 5 ? 'ok' : ($diffTot < 0 ? 'er' : 'wr') ?>"><?= e(budget_money($diffTot)) ?></b></div>
  <div class="tile"><span class="mu">חודשים עם חוסר בבנק</span><b class="<?= $R['tot']['bad'] ? 'er' : 'ok' ?>"><?= (int)$R['tot']['bad'] ?></b></div>
</div>
<?php foreach ($R['methods'] as $m => $M): ?>
<div class="card"><h2><?= e($M['label']) ?></h2>
  <div class="sc"><table class="prt"><tr><th>חודש</th><th>נגבה</th><th>בבנק</th><th>הפרש</th><th>מצטבר</th><th>מצב</th><th></th></tr>
  <?php foreach ($M['rows'] as $ym => $r): if ($r['txt'] === '') continue; ?>
    <tr><td data-l="חודש"><?= e(budget_month_label($ym)) ?></td><td class="n" data-l="נגבה"><?= e(budget_money($r['col'])) ?> <span class="mu">(<?= (int)$r['colN'] ?>)</span></td><td class="n" data-l="בבנק"><?= e(budget_money($r['bank'])) ?> <span class="mu">(<?= (int)$r['bankN'] ?>)</span></td>
      <td class="n" data-l="הפרש"><?= e(budget_money($r['diff'])) ?></td><td class="n" data-l="מצטבר"><?= e(budget_money($r['cum'])) ?></td><td data-l="מצב"><span class="<?= e($r['cls']) ?>"><?= e($r['txt']) ?></span></td>
      <td><a href="budget_collect.php?y=<?= $s ?>&amp;d=<?= e($ym) ?>&amp;k=<?= e($m) ?>#detail">פירוט</a></td></tr>
  <?php endforeach; ?></table></div>
  <?php $none = true; foreach ($M['rows'] as $r) if ($r['txt'] !== '') $none = false; if ($none) echo '<p class="mu">אין נתונים בשנה הזו.</p>'; ?>
</div>
<?php endforeach; ?>
<?php if ($det): [$pay, $bk] = $det; ?>
<div class="card" id="detail"><h2>פירוט: <?= e(CR_METHODS[$dk]) ?> · <?= e(budget_month_label($dm)) ?></h2>
  <div class="grid2"><div><h3>נגבה בכרטיסי הגבייה (<?= count($pay) ?>)</h3>
    <?php if (!$pay): ?><p class="mu">אין.</p><?php else: ?><div class="sc"><table class="prt"><tr><th>תאריך</th><th>משפחה</th><th>אסמכתא</th><th>סכום</th></tr>
    <?php foreach ($pay as $p): ?><tr><td><?= e(date_out($p['paid_on'])) ?></td><td><a href="family.php?id=<?= (int)$p['fid'] ?>"><?= e($p['fam']) ?></a></td><td><?= e($p['ref']) ?></td><td class="n"><?= e(budget_money($p['amount'])) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?></div>
  <div><h3>נכנס לבנק (<?= count($bk) ?>)</h3>
    <?php if (!$bk): ?><p class="mu">אין שורות בבנק שזוהו לאמצעי הזה בחודש הזה.</p><?php else: ?><div class="sc"><table class="prt"><tr><th>תאריך</th><th>שם</th><th>פירוט</th><th>סכום</th></tr>
    <?php foreach ($bk as $b): ?><tr><td><?= e(date_out($b['tx_date'])) ?></td><td><?= e($b['name']) ?></td><td><?= e($b['descr']) ?></td><td class="n"><?= e(budget_money($b['amount'])) ?></td></tr><?php endforeach; ?></table></div><?php endif; ?></div></div>
</div>
<?php endif; ?>
<?php if ($R['unclass']): $ut = array_sum(array_map(fn($r) => (float)$r['amount'], $R['unclass'])); ?>
<div class="card"><h2>הכנסות בבנק שלא זוהו לאמצעי גבייה (<?= count($R['unclass']) ?> · <?= e(budget_money($ut)) ?>)</h2>
  <p class="mu">אלה הכנסות שאין בשם שלהן אף מילת זיהוי (למשל תרומות, החזרים). אם חלק מהן הן גבייה, יש להוסיף מילה מתאימה בהגדרות למטה.</p>
  <div class="sc"><table class="prt"><tr><th>תאריך</th><th>שם</th><th>פירוט</th><th>סכום</th></tr>
  <?php foreach (array_slice($R['unclass'], 0, 60) as $b): ?><tr><td><?= e(date_out($b['tx_date'])) ?></td><td><?= e($b['name']) ?></td><td><?= e($b['descr']) ?></td><td class="n"><?= e(budget_money($b['amount'])) ?></td></tr><?php endforeach; ?></table></div>
  <?php if (count($R['unclass']) > 60) echo '<p class="mu">מוצגות 60 הראשונות.</p>'; ?>
</div>
<?php endif; ?>
<?php if ($R['other']): ?><p class="mu card">גבייה שלא נבדקת מול הבנק: <?php $p = []; foreach ($R['other'] as $mm => $v) $p[] = e(method_label((string)$mm)) . ' ' . e(budget_money0($v)); echo implode(' · ', $p); ?>.</p><?php endif; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="set"><h2>הגדרות</h2>
  <label>סבילות לעמלה (₪ לכל שורה בבנק)<input name="tol" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format(cr_tol(), 2, '.', ''), '0'), '.')) ?>" size="5"></label>
  <p class="mu">מילות זיהוי לשורות הכנסה בבנק, מופרדות בפסיק. שורה מסווגת לפי המילה הראשונה שנמצאה בשם או בפירוט שלה, בסדר: הוראת קבע בנקאית, צ׳קים, אשראי, העברות.</p>
  <?php foreach (CR_METHODS as $m => $lab): ?><label class="wide"><?= e($lab) ?><input name="kw[<?= e($m) ?>]" value="<?= e($kw[$m]) ?>" maxlength="400"></label><?php endforeach; ?>
  <button>שמירה</button></form>
<?php page_foot(); ?>
