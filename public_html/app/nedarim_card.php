<?php
// הקמת הוראת קבע באשראי: פרטי הכרטיס מוקלדים בחלון המאובטח של נדרים פלוס (אייפרם), ולא עוברים דרך השרת שלנו.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']); $who = (string)($u['name'] ?: $u['username']);
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $fid = (int)($_POST['fid'] ?? 0); $pays = $fid ? nedarim_payers($fid) : []; $pk = (string)($_POST['payer'] ?? '');
  $d = ['name' => (string)($_POST['name'] ?? ''), 'zeout' => (string)($_POST['zeout'] ?? ''), 'phone' => (string)($_POST['phone'] ?? ''), 'mail' => (string)($_POST['mail'] ?? '')];
  if (isset($pays[$pk])) foreach (['name' => 'name', 'zeout' => 'id', 'phone' => 'phone', 'mail' => 'mail'] as $a => $b) if (trim($d[$a]) === '') $d[$a] = $pays[$pk][$b];
  foreach (['amount', 'months', 'start'] as $k) $d[$k] = (string)($_POST[$k] ?? '');
  if (!$fid || !$pdo->query('SELECT 1 FROM families WHERE id = ' . $fid)->fetchColumn()) fail_page(404, 'התיק לא נמצא.');
  if (!nedarim_card_ready()) redirect('family.php?id=' . $fid . '&nmsg=' . rawurlencode('✗ יש להגדיר בדף "נדרים פלוס" את מספר המוסד וסיסמת האימות לדף התשלום (ApiValid).'));
  [$ok, $r] = nedarim_card_request($fid, $d, $who);
  if (!$ok) redirect('family.php?id=' . $fid . '&nmsg=' . rawurlencode('✗ ' . $r));
  audit('nedarim_card_start', 'nedarim', (string)$fid, 'נפתח חלון הקמת הוראת קבע באשראי');
  redirect('nedarim_card.php?t=' . $r);
}
$t = (string)($_GET['t'] ?? ''); $q = $pdo->prepare('SELECT r.*, f.name fname FROM nedarim_card_req r JOIN families f ON f.id = r.family_id WHERE r.token = ?'); $q->execute([preg_match('/^[a-f0-9]{32}$/', $t) ? $t : '']); $req = $q->fetch();
if (!$req) fail_page(404, 'הבקשה לא נמצאה.');
if (isset($_GET['poll'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['status' => $req['status'], 'msg' => $req['message']]); exit; }
$parts = preg_split('/\s+/u', trim((string)$req['payer_name']), 2); $z = $req['payer_id_enc'] ? (string)dec_text((string)$req['payer_id_enc'], 'nedarim.zeout') : '';
$cfg = ['frame' => nedarim_iframe_url(), 'poll' => 'nedarim_card.php?t=' . $t . '&poll=1', 'back' => 'family.php?id=' . (int)$req['family_id'], 'value' => [
  'Mosad' => nedarim_mosad(), 'ApiValid' => nedarim_apivalid(), 'PaymentType' => 'HK', 'Currency' => '1', 'Zeout' => $z, 'FirstName' => (string)($parts[0] ?? ''), 'LastName' => (string)($parts[1] ?? ''), 'Street' => '', 'City' => '',
  'Phone' => (string)$req['phone'], 'Mail' => (string)$req['mail'], 'Amount' => number_format((float)$req['amount'], 2, '.', ''), 'Tashlumim' => $req['months'] !== null ? (string)(int)$req['months'] : '', 'Day' => '',
  'StartFrom' => date('d/m/Y', strtotime((string)$req['start_from'])), 'Groupe' => 'שכר לימוד', 'Comment' => 'תיק ' . (int)$req['family_id'], 'Param1' => $t, 'Param2' => '', 'ForceUpdateMatching' => '', 'ThirdPartyReceipt' => '',
  'CallBack' => nedarim_cb_url($t), 'CallBackMailError' => '', 'Tokef' => '']];
$fo = parse_url($cfg['frame']); $origin = ($fo['scheme'] ?? 'https') . '://' . ($fo['host'] ?? '') . (isset($fo['port']) ? ':' . $fo['port'] : ''); $cfg['origin'] = $origin;
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-src $origin; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
page_head('הקמת הוראת קבע באשראי');
?>
<h1>הקמת הוראת קבע באשראי</h1>
<div class="card"><p><b><?= e($req['fname']) ?></b> · משלם: <?= e($req['payer_name']) ?> · <b><?= e(money($req['amount'])) ?></b> לחודש · חיוב ראשון <?= e(date('d/m/Y', strtotime((string)$req['start_from']))) ?> · <?= $req['months'] !== null ? (int)$req['months'] . ' חודשים' : 'ללא הגבלה' ?></p>
<p class="mu">פרטי הכרטיס מוקלדים בחלון המאובטח של נדרים פלוס ולא עוברים דרך המערכת שלנו ואינם נשמרים בה.</p>
<?php if ($req['status'] === 'paid'): ?><p class="ok">ההוראה הוקמה (מספר <?= (int)$req['keva_id'] ?>). <a href="family.php?id=<?= (int)$req['family_id'] ?>">חזרה לתיק</a></p>
<?php else: ?>
<div id="ned-card" data-cfg="<?= e(json_encode($cfg, JSON_UNESCAPED_UNICODE)) ?>">
  <iframe id="ned-frame" title="פרטי כרטיס אשראי" scrolling="no" class="nedfr"></iframe>
  <div class="bar"><button id="ned-pay" type="button" data-confirm="להקים הוראת קבע באשראי על סך <?= e(money($req['amount'])) ?> לחודש?">הקמת ההוראה</button> <a class="btn sec" href="family.php?id=<?= (int)$req['family_id'] ?>">ביטול</a></div>
  <p id="ned-msg" class="mu" aria-live="polite"></p>
</div>
<?php endif; ?></div>
<?php page_foot();
