<?php
// קבלה מנדרים פלוס (איזיקאונט) מכרטיס הגבייה: תצוגה מקדימה, הורדה, שליחה במייל ובוואטסאפ. קריאה בלבד: לא מפיקים ולא משנים קבלות.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
$k = (string)($_GET['k'] ?? '') === 'bank' ? 'bank' : 'card'; $id = (int)($_GET['id'] ?? 0); $fid = (int)($_GET['f'] ?? 0);
$self = 'nedarim_receipt.php?k=' . $k . '&id=' . $id . '&f=' . $fid;
$back = $fid ? 'family.php?id=' . $fid . '#receipts' : 'collection.php';
[$link, $err] = $id > 0 && nedarim_ready() ? nedarim_receipt_link($k, $id) : [null, 'הבקשה לא תקינה.'];
if (!$link) { page_head('קבלה'); echo '<h1>קבלה</h1><p class="er card">' . e($err ?: 'לא נמצאה קבלה.') . '</p><p><a class="btn sec" href="' . e($back) . '">חזרה לכרטיס</a></p>'; page_foot(); exit; }
$names = $fid ? implode(', ', array_column(family_students($fid), 'name')) : '';
$fname = 'קבלה-' . $k . '-' . $id . '.pdf';
if (isset($_GET['dl'])) { audit('nedarim_receipt', 'nedarim', (string)$id, 'הורדה ' . ($k === 'bank' ? 'מס"ב' : 'אשראי') . ($fid ? " תיק $fid" : '')); header('Referrer-Policy: no-referrer'); redirect($link); }
if (isset($_GET['pdf'])) {   // תצוגה מקדימה: הקובץ עובר דרך השרת כדי שיוצג בתוך הדף
  [$pdf, $pe] = nedarim_receipt_pdf($link);
  if ($pdf === null) { http_response_code(502); header('Content-Type: text/plain; charset=utf-8'); echo $pe; exit; }
  header_remove('Content-Security-Policy'); header('X-Frame-Options: SAMEORIGIN'); header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="receipt.pdf"'); header('Content-Length: ' . strlen($pdf)); echo $pdf; exit;
}
$msg = ''; $merr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $to = trim((string)($_POST['to'] ?? ''));
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $merr = 'כתובת המייל לא תקינה.';
  else {
    [$pdf, $pe] = nedarim_receipt_pdf($link);
    if ($pdf === null) $merr = $pe;
    elseif (send_mail($to, 'קבלה על שכר לימוד – עלמא', "שלום,\nמצורפת הקבלה על התשלום" . ($names !== '' ? ' עבור שכר הלימוד של ' . $names : '') . ".\nתודה,\nמזכירות עלמא", [['name' => $fname, 'type' => 'application/pdf', 'data' => $pdf]], 'office')) {
      audit('nedarim_receipt_mail', 'nedarim', (string)$id, ($k === 'bank' ? 'מס"ב' : 'אשראי') . ($fid ? " תיק $fid" : '')); $msg = 'הקבלה נשלחה במייל אל ' . $to . '.';
    } else $merr = 'השליחה נכשלה: ' . (mail_last_error() ?: 'שגיאה לא ידועה') . '.';
  }
}
$emails = []; $phones = [];
if ($fid) {
  $q = db()->prepare("SELECT DISTINCT email FROM students WHERE family_id = ? AND archived_at IS NULL AND email <> ''"); $q->execute([$fid]); $emails = array_values(array_filter(array_map(fn($r) => (string)$r['email'], $q->fetchAll()), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL)));
  foreach (family_contacts([$fid])[$fid] ?? [] as $c) $phones[] = $c;
}
$wa = 'שלום, מצורפת הקבלה על התשלום' . ($names !== '' ? ' עבור שכר הלימוד של ' . $names : '') . ': ' . $link;
header("Content-Security-Policy: default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; worker-src 'self'; manifest-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-src 'self'; frame-ancestors 'none'");
page_head('קבלה');
?>
<h1>קבלה</h1>
<?php if ($msg) echo '<p class="ok card">' . e($msg) . '</p>'; if ($merr) echo '<p class="er card">' . e($merr) . '</p>'; ?>
<div class="card rcv">
  <div class="bar"><a class="btn" href="<?= e($self) ?>&amp;dl=1">הורדה</a>
  <?php foreach ($phones as $c): ?><a class="btn sec" target="_blank" rel="noopener noreferrer" href="<?= e(wa_url($c[2], $wa)) ?>">וואטסאפ ל<?= e($c[0]) ?> (<?= e($c[2]) ?>)</a><?php endforeach; ?>
  <a class="btn sec" href="<?= e($back) ?>">חזרה לכרטיס</a></div>
  <form method="post" class="bar" action="<?= e($self) ?>"><?= csrf_field() ?>
    <label>שליחה במייל<input type="email" name="to" value="<?= e($emails[0] ?? '') ?>" list="rcv-em" placeholder="כתובת מייל" required dir="ltr"></label>
    <?php if (count($emails) > 1): ?><datalist id="rcv-em"><?php foreach ($emails as $em) echo '<option value="' . e($em) . '">'; ?></datalist><?php endif; ?>
    <button>שליחה במייל</button></form>
  <p class="mu">בוואטסאפ נשלח קישור לקבלה (אי אפשר לצרף קובץ מהאתר), ובמייל הקובץ מצורף.</p>
  <iframe class="rcv-pdf" src="<?= e($self) ?>&amp;pdf=1" title="תצוגה מקדימה של הקבלה"></iframe>
</div>
<?php page_foot();
