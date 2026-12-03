<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(PRINT_ROLES);
$msg = ''; $err = '';
if (!print_ready()) { page_head('הדפסות'); echo '<h1>הדפסות</h1><p class="aptn">כדי להפעיל הדפסה יש להריץ "עדכון מסד נתונים" (תחזוקה).</p>'; page_foot(); exit; }
$uid = (int)$u['id'];
if (isset($_GET['m'])) $msg = (string)$_GET['m'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'send') {
    if (!once_take('print')) redirect('print.php?m=' . rawurlencode('ההדפסה כבר נשלחה.'));
    [$jid, $e] = print_submit($_FILES['pdf'] ?? [], $uid, (int)($_POST['copies'] ?? 1), isset($_POST['duplex']), (string)($_POST['paper'] ?? 'A4'), null, (int)($_POST['station'] ?? 0) ?: null);
    if ($jid) {
      $j = db()->prepare('SELECT pages, copies, orig_name FROM print_jobs WHERE id = ?'); $j->execute([$jid]); $j = $j->fetch();
      audit('print_submit', 'print', (string)$jid, $j['orig_name'] . ' · ' . $j['pages'] . ' עמ׳ × ' . $j['copies']);
      $pend = print_needs_approval($uid);
      redirect('print.php?m=' . rawurlencode(($pend ? 'נשלח לאישור המזכירה (' : 'נשלח להדפסה (') . $j['pages'] . ' עמודים' . ((int)$j['copies'] > 1 ? ' × ' . $j['copies'] . ' עותקים' : '') . ').' . ($pend ? ' ההדפסה תתחיל אחרי שהמזכירה תאשר אותה.' : ' המכונה בבית הספר תדפיס בדקות הקרובות.')));
    }
    $err = $e;
  } elseif ($act === 'cancel') {
    if (print_cancel((int)($_POST['id'] ?? 0), $uid)) { audit('print_cancel', 'print', (string)(int)$_POST['id']); $msg = 'ההדפסה בוטלה.'; } else $err = 'אי אפשר לבטל: ההדפסה כבר התחילה או הסתיימה.';
  }
}
$quota = print_quota_of($uid); $used = print_used($uid); $left = max(0, $quota - $used); $pc = $quota > 0 ? min(100, (int)round($used / $quota * 100)) : 100;
$allowed = print_allowed_stations($uid); $stn = print_station_for($uid);
$q = db()->prepare('SELECT * FROM print_jobs WHERE user_id = ? ORDER BY id DESC LIMIT 60'); $q->execute([$uid]); $jobs = $q->fetchAll();
page_head('הדפסות');
?>
<h1>הדפסות</h1>
<?php print_tabs('print.php'); ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<?php print_station_note($stn); ?>
<?php if (count($allowed) > 1): ?><p class="mu">אפשר להדפיס ב-<?= count($allowed) ?> תחנות. בוחרים בטופס למטה.</p><?php endif; ?>
<div class="card prq">
  <div class="prh"><b>מכסת עמודים החודש</b><span class="mu">נוצלו <?= $used ?> מתוך <?= $quota ?> · נשארו <b><?= $left ?></b></span></div>
  <svg class="pbar<?= $pc >= 90 ? ' hot' : '' ?>" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect class="bg" width="100" height="8"/><rect class="fg" width="<?= $pc ?>" height="8"/></svg>
</div>
<form method="post" enctype="multipart/form-data" class="card prf"><?= csrf_field() ?><?= once_field('print') ?><input type="hidden" name="act" value="send">
  <label class="wide">קובץ PDF להדפסה (עד 20MB)<input type="file" name="pdf" required accept="application/pdf,.pdf"></label>
  <?php if (count($allowed) > 1): ?><label>תחנת הדפסה<select name="station"><?php foreach ($allowed as $st): ?><option value="<?= (int)$st['id'] ?>"<?= $stn && (int)$stn['id'] === (int)$st['id'] ? ' selected' : '' ?>><?= e($st['name']) ?><?= print_station_ok($st) ? '' : ' (לא מחוברת)' ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <label>מספר עותקים<input type="number" name="copies" value="1" min="1" max="<?= PRINT_MAX_COPIES ?>" required></label>
  <label>גודל נייר<select name="paper"><option value="A4">A4</option><option value="A3">A3</option></select></label>
  <label class="chk"><input type="checkbox" name="duplex" value="1" checked> הדפסה דו־צדדית</label>
  <div class="wide"><button>שליחה להדפסה</button> <span class="mu"><?= print_keep_days() > 0 ? 'הקובץ נשמר מוצפן ' . print_keep_days() . ' ימים כדי שאפשר יהיה להדפיס אותו שוב, ואז נמחק.' : 'הקובץ נמחק מהשרת מיד אחרי ההדפסה.' ?> מסמך Word אפשר לשמור כ-PDF (שמירה בשם ← PDF).</span></div>
</form>
<?php if (print_needs_approval($uid)): ?><p class="mu">ההדפסות שלך עוברות לאישור המזכירה לפני שהן מודפסות.</p><?php endif; ?>
<h2>ההדפסות האחרונות שלי</h2>
<?php if (!$jobs): ?><p class="mu">עוד לא שלחת הדפסות.</p><?php else: ?>
<table class="prt"><tr><th>קובץ</th><th>עמודים</th><th>עותקים</th><th>נשלח</th><th>מצב</th><th></th></tr>
<?php foreach ($jobs as $j): ?>
  <tr><td data-l="קובץ"><?= e($j['orig_name']) ?></td><td data-l="עמודים"><?= (int)$j['pages'] ?></td><td data-l="עותקים"><?= (int)$j['copies'] ?><?= $j['duplex'] ? ' · דו־צדדי' : '' ?> · <?= e($j['paper']) ?></td>
    <td data-l="נשלח"><?= e(date('d/m H:i', strtotime($j['created_at']))) ?></td>
    <td data-l="מצב"><span class="pill pj-<?= e($j['status']) ?>"><?= e(PRINT_STATUS[$j['status']] ?? $j['status']) ?></span><?php if ($j['error'] !== ''): ?> <span class="er"><?= e($j['error']) ?></span><?php endif; if (($j['reject_note'] ?? '') !== ''): ?> <span class="er"><?= e($j['reject_note']) ?></span><?php endif; ?></td>
    <td><?php if (print_job_has_file($j)): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="print_view.php?id=<?= (int)$j['id'] ?>">צפייה</a> <?php endif; if (in_array($j['status'], ['done', 'failed'], true) && print_job_has_file($j)) echo print_reprint_form((int)$j['id']); ?><?php if (in_array($j['status'], ['queued', 'pending'], true)): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="sec">ביטול</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
<?php page_foot(); ?>
