<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$me = require_role(['admin']); $by = (string)($me['name'] ?: $me['username']); $pdo = db(); $self = 'budget_recon.php';
if (!bpay_ready() || !bplan_ready()) { page_head('תקציב – התאמת בנק'); echo '<h1>התאמת בנק</h1><p class="aptn">כדי להפעיל את הדף יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$flash = function (string $m, bool $ok = true) use ($self) { $_SESSION['rcmsg'] = [$ok, $m]; redirect($self); };
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? ''); $id = (int)($_POST['id'] ?? 0);
  if (($act === 'nal' || $act === 'unna' || $act === 'unrule') && !budget_nodoc_ready()) $flash('צריך להריץ "עדכון מסד נתונים" תחילה.', false);
  if ($act === 'nal') {   // לא נדרש מסמך, ולזכור: שם התנועה הופך לכלל שיסמן אוטומטית תנועות דומות בעתיד
    $q = $pdo->prepare('SELECT name FROM budget_tx WHERE id = ? AND is_income = 0'); $q->execute([$id]); $nm = (string)$q->fetchColumn();
    $pdo->prepare('UPDATE budget_tx SET doc_na = 1, updated_at = ? WHERE id = ? AND is_income = 0')->execute([now(), $id]);
    $new = $nm !== '' && budget_nodoc_learn($nm); $sw = $new ? budget_nodoc_sweep() : 0;
    audit('budget_recon_nal', 'budget', (string)$id, $new ? 'נלמד כלל: ' . $nm : ''); $flash($new ? 'סומן, והמערכת למדה: תנועות בשם "' . $nm . '" לא ידרשו חשבונית' . ($sw ? ' (סומנו עוד ' . $sw . ' תנועות קיימות).' : '.') : 'סומן שאין צורך במסמך.');
  }
  if ($act === 'unna') {   // החזרה: התנועה דורשת מסמך, ולא תסומן שוב אוטומטית
    $pdo->prepare('UPDATE budget_tx SET doc_na = 0, doc_auto = 0, doc_lock = 1, updated_at = ? WHERE id = ? AND is_income = 0')->execute([now(), $id]); audit('budget_recon_unna', 'budget', (string)$id, ''); $flash('התנועה חזרה לרשימת התנועות שדורשות מסמך.');
  }
  if ($act === 'unrule') {   // מחיקת כלל שנלמד, ושחרור התנועות שסומנו בגללו
    $q = $pdo->prepare('DELETE FROM budget_nodoc_rules WHERE id = ?'); $q->execute([$id]); $back = 0;
    foreach ($pdo->query('SELECT id, name, descr, category FROM budget_tx WHERE doc_auto = 1')->fetchAll() as $r) if (budget_nodoc_why((string)$r['name'], (string)$r['descr'], (string)$r['category'], true) === null) { $pdo->prepare('UPDATE budget_tx SET doc_na = 0, doc_auto = 0 WHERE id = ?')->execute([(int)$r['id']]); $back++; }
    audit('budget_nodoc_rule_del', 'budget', (string)$id, ''); $flash('הכלל נמחק' . ($back ? ' (' . $back . ' תנועות חזרו לרשימת החסרים).' : '.'));
  }
  if ($act === 'na' || $act === 'has') {
    $pdo->prepare($act === 'na' ? 'UPDATE budget_tx SET doc_na = 1, updated_at = ? WHERE id = ? AND is_income = 0' : 'UPDATE budget_tx SET has_invoice = 1, updated_at = ? WHERE id = ? AND is_income = 0')->execute([now(), $id]);
    audit('budget_recon_' . $act, 'budget', (string)$id, ''); $flash($act === 'na' ? 'סומן שאין צורך במסמך.' : 'סומן שהחשבונית קיימת.');
  }
  if ($act === 'up') {
    $q = $pdo->prepare('SELECT id FROM budget_tx WHERE id = ? AND is_income = 0'); $q->execute([$id]);
    if (!$q->fetch() || empty($_FILES['file'])) $flash('התנועה או הקובץ לא נמצאו.', false);
    [$did, $er] = bdoc_save($_FILES['file'], 'inv', $id, null, $by); if (!$did) $flash($er, false);
    $pdo->prepare('UPDATE budget_tx SET has_invoice = 1, updated_at = ? WHERE id = ?')->execute([now(), $id]); audit('budget_doc_up', 'budget', (string)$id, 'inv'); $flash('החשבונית צורפה לתנועה.');
  }
  if ($act === 'match') {
    $pid = (int)($_POST['pid'] ?? 0); $q = $pdo->prepare('SELECT * FROM budget_tx WHERE id = ? AND is_income = 0 AND payable_id IS NULL'); $q->execute([$id]); $tx = $q->fetch();
    $q = $pdo->prepare("SELECT * FROM budget_payables WHERE id = ? AND status = 'open'"); $q->execute([$pid]); $p = $q->fetch();
    if (!$tx || !$p) $flash('התנועה או החשבונית כבר לא זמינות להתאמה.', false);
    $rem = round((float)$p['total'] - (float)$p['paid_amount'], 2);
    [$m, $ok] = bpay_pay($pid, min((float)$tx['amount'], $rem), $by, (string)$tx['tx_date'], 'הותאם לתנועת בנק', $id); audit('budget_recon_match', 'budget', (string)$id, "payable $pid"); $flash($m, (bool)$ok);
  }
  if ($act === 'multi') {   // העברה אחת שמכסה כמה חשבוניות (בדרך כלל של אותו ספק)
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['pids'] ?? [])))));
    $q = $pdo->prepare('SELECT * FROM budget_tx WHERE id = ? AND is_income = 0 AND payable_id IS NULL'); $q->execute([$id]); $tx = $q->fetch();
    if (!$tx || count($ids) < 2) $flash('צריך לבחור תנועה פנויה ולפחות שתי חשבוניות.', false);
    $in = implode(',', array_fill(0, count($ids), '?')); $q = $pdo->prepare("SELECT * FROM budget_payables WHERE status = 'open' AND id IN ($in) ORDER BY COALESCE(inv_date, DATE(created_at)), id"); $q->execute($ids); $list = $q->fetchAll();
    if (count($list) !== count($ids)) $flash('חלק מהחשבוניות כבר לא פתוחות. רענני את הדף ונסי שוב.', false);
    $sum = 0.0; foreach ($list as $p) $sum += round((float)$p['total'] - (float)$p['paid_amount'], 2);
    $left = round((float)$tx['amount'], 2); $paidN = 0; $partial = 0;
    foreach ($list as $p) {   // ההעברה מחולקת לפי סדר תאריכי החשבוניות; אם היא קטנה מהסכום הכולל, האחרונה משולמת חלקית
      if ($left <= 0.004) break; $rem = round((float)$p['total'] - (float)$p['paid_amount'], 2); $pay = min($rem, $left);
      [$m, $ok] = bpay_pay((int)$p['id'], $pay, $by, (string)$tx['tx_date'], 'הותאם להעברה אחת על כמה חשבוניות', $id); $left = round($left - $pay, 2); $paidN++; if (!$ok) $partial++;
    }
    audit('budget_recon_multi', 'budget', (string)$id, 'חשבוניות: ' . implode(',', $ids));
    $flash('ההעברה הותאמה ל-' . $paidN . ' חשבוניות.' . ($partial ? ' ' . $partial . ' מהן שולמו חלקית.' : '') . (abs($sum - (float)$tx['amount']) > 0.01 ? ' שימי לב: סכום החשבוניות (' . budget_money($sum) . ') שונה מסכום ההעברה (' . budget_money((float)$tx['amount']) . ').' : ''));
  }
  redirect($self);
}
$msg = $_SESSION['rcmsg'] ?? null; unset($_SESSION['rcmsg']);
try { $sw = budget_nodoc_sweep(); if ($sw && !$msg) { $msg = [true, 'זוהו אוטומטית ' . $sw . ' תנועות שלא דורשות חשבונית (החזר מסב, עמלות בנק ועוד). אפשר לבדוק ולהחזיר במקטע "זוהו אוטומטית" למטה.']; audit('budget_nodoc_auto', 'budget', '', $sw . ' תנועות'); } } catch (Throwable $t) { error_log('[alma] nodoc sweep: ' . $t->getMessage()); }
$nd = budget_nodoc_ready(); $autoN = $nd ? (int)$pdo->query('SELECT COUNT(*) FROM budget_tx WHERE doc_auto = 1 AND doc_na = 1')->fetchColumn() : 0;
$autos = !$nd ? [] : $pdo->query('SELECT id, tx_date, name, descr, category, amount FROM budget_tx WHERE doc_auto = 1 AND doc_na = 1 ORDER BY tx_date DESC, id DESC LIMIT 60')->fetchAll();
$learned = !$nd ? [] : $pdo->query('SELECT id, kw FROM budget_nodoc_rules ORDER BY kw')->fetchAll();
$limit = 300;
$rm = (string)($_GET['m'] ?? ''); if (!preg_match('/^\d{4}-\d{2}$/', $rm)) $rm = '';
$missBase = "t.is_income = 0 AND t.doc_na = 0 AND t.has_invoice = 0 AND t.has_receipt = 0 AND t.payable_id IS NULL AND NOT EXISTS (SELECT 1 FROM budget_docs d WHERE d.tx_id = t.id)";
$byMonth = $pdo->query("SELECT DATE_FORMAT(t.tx_date,'%Y-%m') k, COUNT(*) n, SUM(t.amount) s FROM budget_tx t WHERE $missBase GROUP BY k ORDER BY k DESC")->fetchAll();
$miss = $pdo->prepare("SELECT t.* FROM budget_tx t WHERE $missBase" . ($rm !== '' ? " AND DATE_FORMAT(t.tx_date,'%Y-%m') = ?" : '') . " ORDER BY t.tx_date DESC, t.id DESC LIMIT $limit"); $miss->execute($rm !== '' ? [$rm] : []); $miss = $miss->fetchAll();
$missN = (int)$pdo->query("SELECT COUNT(*) FROM budget_tx t WHERE t.is_income = 0 AND t.doc_na = 0 AND t.has_invoice = 0 AND t.has_receipt = 0 AND t.payable_id IS NULL AND NOT EXISTS (SELECT 1 FROM budget_docs d WHERE d.tx_id = t.id)")->fetchColumn();
$missSum = (float)$pdo->query("SELECT COALESCE(SUM(t.amount),0) FROM budget_tx t WHERE t.is_income = 0 AND t.doc_na = 0 AND t.has_invoice = 0 AND t.has_receipt = 0 AND t.payable_id IS NULL AND NOT EXISTS (SELECT 1 FROM budget_docs d WHERE d.tx_id = t.id)")->fetchColumn();
$pays = $pdo->query("SELECT * FROM budget_payables WHERE status = 'open' ORDER BY COALESCE(inv_date, DATE(created_at)), id")->fetchAll();
$cand = $pdo->query("SELECT * FROM budget_tx WHERE is_income = 0 AND payable_id IS NULL AND tx_date >= DATE_SUB(CURDATE(), INTERVAL 18 MONTH)")->fetchAll();
$tok = function (string $s): array { $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s)); return array_values(array_filter(explode(' ', $s), fn($w) => mb_strlen($w) >= 3)); };
$match = []; $matchedN = 0;
foreach ($pays as $p) {
  $rem = round((float)$p['total'] - (float)$p['paid_amount'], 2); $base = $p['inv_date'] ?: substr((string)$p['created_at'], 0, 10); $pt = $tok((string)$p['supplier']); $c = [];
  foreach ($cand as $t) {
    $amt = (float)$t['amount']; if ($amt > $rem + 0.009 || $amt < 1) continue;
    $days = abs((strtotime((string)$t['tx_date']) - strtotime($base)) / 86400); if ($days > 120) continue;
    $sc = 0; if (abs($amt - $rem) < 0.01) $sc += 60; elseif ($amt >= $rem * 0.5) $sc += 15; else continue;
    $common = array_intersect($pt, $tok((string)$t['name'] . ' ' . (string)$t['descr'])); $sc += min(40, count($common) * 25); $sc += max(0, 20 - (int)($days / 6));
    if ($sc >= 55) $c[] = ['t' => $t, 'sc' => $sc];
  }
  usort($c, fn($a, $b) => $b['sc'] <=> $a['sc']); if ($c) { $match[(int)$p['id']] = array_slice($c, 0, 3); $matchedN++; }
}
// העברה אחת על כמה חשבוניות של אותו ספק: הצעות לפי סכום מדויק, וטופס ידני
$bySup = []; foreach ($pays as $p) $bySup[trim((string)$p['supplier'])][] = $p;
$multi = []; $multiSug = 0;
foreach ($bySup as $sup => $ps) {
  if (count($ps) < 2) continue; $pt = $tok($sup); $txs = [];
  foreach ($cand as $t) { if ((float)$t['amount'] < 1) continue; if (array_intersect($pt, $tok((string)$t['name'] . ' ' . (string)$t['descr']))) $txs[] = $t; }
  if (!$txs) continue;
  $ps = array_slice($ps, 0, 14); $n = count($ps); $rems = array_map(fn($p) => round((float)$p['total'] - (float)$p['paid_amount'], 2), $ps); $sug = [];
  foreach ($txs as $t) {
    for ($mask = 3; $mask < (1 << $n); $mask++) { if (($mask & ($mask - 1)) === 0) continue; $sm = 0.0; for ($i = 0; $i < $n; $i++) if ($mask >> $i & 1) $sm += $rems[$i]; if (abs($sm - (float)$t['amount']) < 0.01) { $sug[] = ['t' => $t, 'mask' => $mask]; $multiSug++; break; } }
  }
  $multi[$sup] = ['ps' => $ps, 'rems' => $rems, 'txs' => $txs, 'sug' => $sug];
}
page_head('תקציב – התאמת בנק');
?>
<h1>התאמת בנק</h1>
<?= bpay_banner() ?>
<?php if ($msg) echo '<p class="' . ($msg[0] ? 'ok' : 'er') . '">' . e($msg[1]) . '</p>'; ?>
<div class="tiles"><div class="tile"><span class="mu">הוצאות בלי חשבונית או קבלה</span><b class="<?= $missN ? 'er' : 'ok' ?>"><?= $missN ?></b><span class="mu"><?= e(budget_money0($missSum)) ?></span></div><div class="tile"><span class="mu">חשבוניות פתוחות</span><b><?= count($pays) ?></b></div><div class="tile"><span class="mu">חשבוניות עם תנועה מתאימה</span><b class="<?= $matchedN ? 'ok' : '' ?>"><?= $matchedN ?></b></div></div>

<div class="card"><h2>א. חשבוניות פתוחות שנראה שכבר שולמו</h2>
<p class="mu">הצעות התאמה בין חשבונית לתשלום לבין תנועת בנק או אשראי (לפי סכום, תאריך ושם הספק). לחיצה על "התאמה" תסמן את החשבונית כשולמה, תצמיד אותה לתנועה, ולא תיצור תנועה כפולה.</p>
<?php if (!$match): ?><p class="ok">אין כרגע הצעות התאמה.</p><?php else: ?>
<div class="sc stk"><table><tr><th>חשבונית</th><th>יתרה</th><th>תנועה מוצעת</th><th></th></tr>
<?php foreach ($pays as $p): if (empty($match[(int)$p['id']])) continue; $rem = round((float)$p['total'] - (float)$p['paid_amount'], 2); $first = true;
  foreach ($match[(int)$p['id']] as $m): $t = $m['t']; ?>
<tr><?php if ($first): ?><td rowspan="<?= count($match[(int)$p['id']]) ?>"><b><?= e($p['supplier']) ?></b><br><span class="mu"><?= $p['ref'] !== '' ? 'חשבונית ' . e($p['ref']) . ' · ' : '' ?><?= $p['inv_date'] ? e(date('d/m/Y', strtotime($p['inv_date']))) : '' ?></span></td><td class="n" rowspan="<?= count($match[(int)$p['id']]) ?>"><?= e(budget_money($rem)) ?></td><?php $first = false; endif; ?>
<td><?= e(date('d/m/Y', strtotime($t['tx_date']))) ?> · <?= e($t['name']) ?> · <b><?= e(budget_money((float)$t['amount'])) ?></b></td>
<td><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="match"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>"><button class="sec">התאמה</button></form></td></tr>
<?php endforeach; endforeach; ?></table></div><?php endif; ?></div>

<?php if ($multi): ?>
<div class="card"><h2>א2. העברה אחת על כמה חשבוניות של אותו ספק <span class="mu">(<?= (int)$multiSug ?> הצעות)</span></h2>
<p class="mu">כשביצעת העברה אחת שמכסה כמה חשבוניות של ספק: בחרי את ההעברה ואת החשבוניות שהיא מכסה, והמערכת תסמן את כולן כשולמו ותצמיד את כולן לאותה תנועה. הצעות אוטומטיות מופיעות כשסכום ההעברה שווה בדיוק לסכום חשבוניות.</p>
<?php foreach ($multi as $sup => $m): ?>
<details<?= $m['sug'] ? ' open' : '' ?>><summary><b><?= e($sup) ?></b> · <?= count($m['ps']) ?> חשבוניות פתוחות<?= $m['sug'] ? ' · <span class="ok">יש הצעת התאמה</span>' : '' ?></summary>
<?php foreach ($m['sug'] as $sg): $t = $sg['t']; ?>
<form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="multi"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
<p class="ok">הצעה: <?= e(date('d/m/Y', strtotime($t['tx_date']))) ?> · <?= e($t['name']) ?> · <b><?= e(budget_money((float)$t['amount'])) ?></b> שווה בדיוק ל:</p>
<?php foreach ($m['ps'] as $i => $p) if ($sg['mask'] >> $i & 1): ?><input type="hidden" name="pids[]" value="<?= (int)$p['id'] ?>"><span class="pill"><?= $p['ref'] !== '' ? 'חשבונית ' . e($p['ref']) : 'חשבונית' ?> · <?= e(budget_money($m['rems'][$i])) ?></span> <?php endif; ?>
<button class="sec">התאמה</button></form>
<?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="multi"><p class="mu">התאמה ידנית: בחרי העברה וסמני את החשבוניות שהיא מכסה.</p>
<label>העברה <select name="id" required><option value="">בחרי...</option><?php foreach ($m['txs'] as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e(date('d/m/Y', strtotime($t['tx_date']))) ?> · <?= e($t['name']) ?> · <?= e(budget_money((float)$t['amount'])) ?></option><?php endforeach; ?></select></label>
<?php foreach ($m['ps'] as $i => $p): ?><label class="rad"><input type="checkbox" name="pids[]" value="<?= (int)$p['id'] ?>"> <?= $p['ref'] !== '' ? 'חשבונית ' . e($p['ref']) : 'חשבונית' ?> · <?= $p['inv_date'] ? e(date('d/m/Y', strtotime($p['inv_date']))) : '' ?> · <?= e(budget_money($m['rems'][$i])) ?></label><?php endforeach; ?>
<button class="sec">התאמה</button></form></details>
<?php endforeach; ?></div>
<?php endif; ?>

<div class="card"><h2>ב. הוצאות בלי חשבונית או קבלה <span class="mu">(<?= $missN ?><?= $missN > $limit ? ', מוצגות ' . $limit . ' האחרונות' : '' ?>)</span></h2>
<p class="mu">אפשר לצרף חשבונית, לסמן שהיא קיימת (נשמרת במקום אחר), או לסמן שאין צורך במסמך (למשל עמלת בנק).</p>
<?php if ($byMonth): ?><p class="subnav np"><a class="btn<?= $rm === '' ? '' : ' sec' ?>" href="budget_recon.php">כל החודשים (<?= $missN ?>)</a> <?php foreach ($byMonth as $bm) echo '<a class="btn' . ($rm === $bm['k'] ? '' : ' sec') . '" href="budget_recon.php?m=' . e($bm['k']) . '">' . e(budget_month_label($bm['k'])) . ' (' . (int)$bm['n'] . ')</a> '; ?></p><?php endif; ?>
<?php if (!$miss): ?><p class="ok">לכל ההוצאות יש מסמך. כל הכבוד!</p><?php else: $lastMk = ''; ?>
<div class="sc stk"><table><tr><th>תאריך</th><th>שם</th><th>קטגוריה</th><th>סכום</th><th>פעולה</th></tr>
<?php foreach ($miss as $t): $mk = substr($t['tx_date'], 0, 7); if ($mk !== $lastMk): $lastMk = $mk; $bmm = null; foreach ($byMonth as $x) if ($x['k'] === $mk) $bmm = $x; ?>
<tr class="mhd"><td colspan="5"><b><?= e(budget_month_label($mk)) ?></b> · <?= (int)($bmm['n'] ?? 0) ?> תנועות · <?= e(budget_money0($bmm['s'] ?? 0)) ?></td></tr>
<?php endif; ?>
<tr><td><?= e(date('d/m/Y', strtotime($t['tx_date']))) ?></td><td><?= e($t['name']) ?></td><td><?= $t['category'] === '' ? '<span class="mu">לא משויך</span>' : e($t['category']) ?></td><td class="n"><?= e(budget_money((float)$t['amount'])) ?></td>
<td><form method="post" enctype="multipart/form-data" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="act" value="up"><input type="file" name="file" accept="application/pdf,image/*" required aria-label="קובץ חשבונית"><button class="sec">צירוף</button></form>
<form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="sec" name="act" value="has">החשבונית קיימת</button> <button class="sec" name="act" value="na">לא נדרש מסמך</button> <button class="sec" name="act" value="nal" title="ויסמן אוטומטית תנועות בשם הזה בעתיד">לא נדרש, זכור לעתיד</button></form></td></tr>
<?php endforeach; ?></table></div><?php endif; ?></div>
<?php if ($nd): ?><div class="card"><h2>ג. זוהו אוטומטית כלא דורשות חשבונית (<?= $autoN ?>)</h2>
<p class="mu">תנועות כמו החזר מסב, החזר גבייה, עמלות בנק, ריבית ומשיכות מזומן אין להן חשבונית, ולכן המערכת מסמנת אותן לבד ולא סופרת אותן כחסרות. אם סימנה משהו בטעות, "דורשת חשבונית" מחזיר אותו לרשימה ולא יסומן שוב. כשלוחצים "לא נדרש, זכור לעתיד" ברשימה שלמעלה, המערכת לומדת את השם ומסמנת אותו לבד מכאן והלאה.</p>
<?php if (!$autos): ?><p class="mu">עוד לא זוהו תנועות.</p><?php else: ?>
<div class="sc stk"><table><tr><th>תאריך</th><th>שם</th><th>סיבה</th><th>סכום</th><th></th></tr>
<?php foreach ($autos as $t): ?><tr><td><?= e(date('d/m/Y', strtotime($t['tx_date']))) ?></td><td><?= e($t['name']) ?></td><td><?= e((string)budget_nodoc_why((string)$t['name'], (string)$t['descr'], (string)$t['category'])) ?></td><td class="n"><bdi dir="ltr"><?= e(budget_money($t['amount'])) ?></bdi></td>
<td><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="unna"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="sec">דורשת חשבונית</button></form></td></tr><?php endforeach; ?></table></div>
<?php if ($autoN > count($autos)): ?><p class="mu">מוצגות 60 האחרונות מתוך <?= $autoN ?>.</p><?php endif; endif; ?>
<?php if ($learned): ?><h3>כללים שנלמדו</h3><p><?php foreach ($learned as $r): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="unrule"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><span class="chip"><?= e($r['kw']) ?> <button class="lnk" title="מחיקת הכלל">✕</button></span></form> <?php endforeach; ?></p><?php endif; ?>
</div><?php endif; ?>
<?php page_foot();
