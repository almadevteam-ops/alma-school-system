<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin']);
$who = (string)($u['name'] ?: $u['username']);
$err = ''; $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check(); $act = (string)($_POST['act'] ?? '');
  if ($act === 'save') {
    $e = nedarim_save((string)($_POST['mosad'] ?? ''), (string)($_POST['key'] ?? ''), $who);
    if ($e) $err = $e; else { audit('settings', 'settings', '', 'הגדרות נדרים פלוס עודכנו'); $msg = 'נשמר. אפשר ללחוץ "בדיקת חיבור".'; }
  } elseif ($act === 'savecard') {
    $av = trim((string)($_POST['apivalid'] ?? '')); $hk = trim((string)($_POST['hmac'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9+\/=_\-]{4,100}$/', $av)) $err = 'סיסמת האימות (ApiValid) לא תקינה. היא מופיעה במסך מפתחות ה-API בנדרים פלוס.';
    elseif ($hk !== '' && !preg_match('/^[A-Za-z0-9+\/=_\-]{16,200}$/', $hk)) $err = 'סוד החתימה צריך להכיל 16 תווים לפחות (אותיות, ספרות וסימנים רגילים).';
    else { setting_set('nedarim_apivalid', $av, $who); if ($hk !== '') setting_set('nedarim_hmac', enc_text($hk, 'nedarim.hmac'), $who); audit('settings', 'settings', '', 'הגדרות הקמת אשראי בנדרים פלוס עודכנו'); $msg = 'נשמר.'; }
  } elseif ($act === 'test') {
    [$ok, $j, $m] = nedarim_call('GetHistoryJson', ['MaxId' => '1']);
    if ($ok) $msg = 'החיבור תקין ✓ (קריאה בלבד, לא בוצע שום שינוי בנדרים פלוס).'; else $err = 'החיבור נכשל: ' . $m;
  } elseif ($act === 'pullkeva') {
    [$n, $l, $m] = nedarim_pull_keva();
    if ($m !== '') $err = $m; else { audit('nedarim_keva', 'nedarim', '', "נמשכו $n הוראות, שויכו אוטומטית $l"); $msg = "נמשכו $n הוראות קבע, שויכו אוטומטית $l."; }
  } elseif ($act === 'link') {
    $kid = (int)($_POST['keva'] ?? 0); $fid = (int)($_POST['fam'] ?? 0); $kind = ($_POST['kind'] ?? '') === 'bank' ? 'bank' : 'card';
    if ($fid > 0 && !db()->query('SELECT 1 FROM families WHERE id = ' . $fid)->fetchColumn()) $err = 'התיק לא נמצא.';
    else { db()->prepare('UPDATE nedarim_keva SET family_id = ?, link_by = ? WHERE kind = ? AND keva_id = ?')->execute([$fid > 0 ? $fid : null, $fid > 0 ? 'manual' : 'none', $kind, $kid]); audit('nedarim_link', 'nedarim', (string)$kid, $fid > 0 ? "שויך לתיק $fid" : 'השיוך הוסר'); $msg = 'השיוך נשמר.'; }
  } elseif ($act === 'push') {
    $kid = (int)($_POST['keva'] ?? 0); $kind = ($_POST['kind'] ?? '') === 'bank' ? 'bank' : 'card';
    $q = db()->prepare('SELECT family_id FROM nedarim_keva WHERE kind = ? AND keva_id = ?'); $q->execute([$kind, $kid]); $fid = (int)$q->fetchColumn();
    $cnt = $fid ? (int)db()->query('SELECT COUNT(*) FROM nedarim_keva WHERE active = 1 AND family_id = ' . $fid)->fetchColumn() : 0;
    $manual = $cnt > 1 ? money_in((string)($_POST['amt'] ?? '')) : null;
    if (!$fid) $err = 'ההוראה לא משויכת לתיק.';
    elseif ($cnt > 1 && $manual === null) $err = 'בתיק יש כמה הוראות קבע: יש להזין את הסכום החדש להוראה הזו (הסכום הכולל של כל ההוראות אמור להתאים לשכר הלימוד החודשי).';
    else {
      $amt = $cnt > 1 ? $manual : nedarim_family_monthly($fid); [$ok, $m] = nedarim_push_amount($kind, $kid, $amt, $who);
      audit('nedarim_push', 'nedarim', (string)$kid, ($ok ? 'עודכן ' : 'נכשל ') . ($kind === 'bank' ? 'בנקאית' : 'אשראי') . " תיק $fid סכום $amt");
      if (($_POST['back'] ?? '') === 'family') redirect('family.php?id=' . $fid . '&nmsg=' . rawurlencode(($ok ? '✓ ' : '✗ ') . $m));
      if ($ok) $msg = $m; else $err = $m;
    }
  } elseif ($act === 'newbank') {
    $fid = (int)($_POST['fid'] ?? 0); $pays = $fid ? nedarim_payers($fid) : []; $pk = (string)($_POST['payer'] ?? '');
    $d = ['name' => (string)($_POST['name'] ?? ''), 'zeout' => (string)($_POST['zeout'] ?? ''), 'phone' => (string)($_POST['phone'] ?? ''), 'mail' => (string)($_POST['mail'] ?? '')];
    if (isset($pays[$pk])) foreach (['name' => 'name', 'zeout' => 'id', 'phone' => 'phone', 'mail' => 'mail'] as $a => $b) if (trim($d[$a]) === '') $d[$a] = $pays[$pk][$b];
    foreach (['bank', 'agency', 'account', 'day', 'amount', 'tashlumim', 'status'] as $k) $d[$k] = (string)($_POST[$k] ?? '');
    $d['sign'] = ''; $up = $_FILES['sign'] ?? null;
    if ($up && ($up['error'] ?? 4) === UPLOAD_ERR_OK) { $info = @getimagesize($up['tmp_name']); if ($info && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) && $up['size'] <= 500000) $d['sign'] = (string)file_get_contents($up['tmp_name']); }
    if (!$fid || !db()->query('SELECT 1 FROM families WHERE id = ' . $fid)->fetchColumn()) { $err = 'התיק לא נמצא.'; }
    else {
      [$ok, $m] = nedarim_create_bank($fid, $d, $who);
      audit('nedarim_newbank', 'nedarim', (string)$fid, $ok ? 'הוקמה הוראת קבע בנקאית' : 'הקמת הוראה בנקאית נכשלה');   // לא נרשמים פרטי בנק
      redirect('family.php?id=' . $fid . '&nmsg=' . rawurlencode(($ok ? '✓ ' : '✗ ') . $m));
    }
  } elseif ($act === 'pull') {
    [$n, $s, $m] = nedarim_pull(4);
    if ($m !== '') $err = ($n ? "נמשכו $n עסקאות חדשות, ואז: " : '') . $m; else { audit('nedarim_pull', 'nedarim', '', "נמשכו $n חדשות מתוך $s"); $msg = $n ? "נמשכו $n עסקאות חדשות." : 'אין עסקאות חדשות.'; }
  }
}
$ready = nedarim_ready(); $cnt = 0; $rows = [];
try { $cnt = (int)db()->query('SELECT COUNT(*) FROM nedarim_tx WHERE tx_time >= \'2026-09-01\' OR tx_time IS NULL')->fetchColumn(); $rows = db()->query('SELECT * FROM nedarim_tx WHERE tx_time >= \'2026-09-01\' OR tx_time IS NULL ORDER BY tid DESC LIMIT 100')->fetchAll(); $tbl = true; } catch (Throwable $t) { $tbl = false; }
page_head('נדרים פלוס');
?>
<h1>נדרים פלוס</h1>
<?php if ($msg): ?><p class="ok card"><?= e($msg) ?></p><?php endif; if ($err): ?><p class="er card"><?= e($err) ?></p><?php endif; ?>
<?php if (!$tbl): ?><p class="er card">יש להריץ "עדכון מסד נתונים" (ניהול › עדכון מסד נתונים) לפני השימוש.</p><?php endif; ?>
<div class="card"><h2>חיבור</h2>
<p class="mu">המערכת קוראת מנדרים פלוס את היסטוריית העסקאות וההוראות, והפעולה היחידה שהיא שולחת היא עדכון סכום של הוראת קבע, באישור שלך. אין חיובים, מחיקות או הקפאות. מפתח ה-API נשמר מוצפן ואינו מוצג שוב.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="save">
<label>מספר מוסד<input name="mosad" value="<?= e(nedarim_mosad()) ?>" inputmode="numeric" autocomplete="off" required></label>
<label>מפתח API (npk_…)<input name="key" type="password" autocomplete="new-password" placeholder="<?= $ready ? 'שמור. להחלפה יש להקליד מפתח חדש' : 'npk_…' ?>"></label>
<button>שמירה</button></form>
<?php if ($ready): ?><form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="test"><button class="sec">בדיקת חיבור</button></form><?php endif; ?></div>
<?php if ($ready): ?><div class="card"><h2>הקמת הוראת קבע באשראי</h2>
<p class="mu">חלון כרטיס האשראי הוא של נדרים פלוס (אייפרם), ופרטי הכרטיס לא עוברים דרך המערכת שלנו. נדרים פלוס מאשרים לשרת שלנו שההוראה הוקמה בכתובת (Callback) שנשלחת איתה בכל בקשה. סיסמת האימות (ApiValid) אינה סודית והיא מופיעה במסך מפתחות ה-API שלהם. אם הוגדר סוד חתימה (HMAC) בנדרים פלוס, יש להזינו גם כאן, ואז האישור נבדק לפי החתימה במקום לפי כתובת IP.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="savecard">
<label>סיסמת אימות (ApiValid)<input name="apivalid" value="<?= e(nedarim_apivalid()) ?>" autocomplete="off" required></label>
<label>סוד חתימה (HMAC, לא חובה)<input name="hmac" type="password" autocomplete="new-password" placeholder="<?= nedarim_hmac_key() !== '' ? 'שמור. להחלפה יש להקליד חדש' : 'ריק = אימות לפי IP' ?>"></label>
<button>שמירה</button></form>
<p class="mu">כתובת האישור בכל בקשה נוצרת אוטומטית, בצורה: <code><?= e(nedarim_cb_url('TOKEN')) ?></code></p></div><?php endif; ?>
<?php if ($ready && $tbl): ?>
<?php $kv = []; $fams = []; try { $kv = db()->query('SELECT k.*, f.name fname FROM nedarim_keva k LEFT JOIN families f ON f.id = k.family_id WHERE k.active = 1 ORDER BY (k.family_id IS NULL) DESC, k.active DESC, k.client_name')->fetchAll(); $fams = db()->query('SELECT id, name FROM families ORDER BY name')->fetchAll(); } catch (Throwable $t) {}
  $perFam = []; foreach ($kv as $r) if ($r['family_id']) if ($r['active']) $perFam[(int)$r['family_id']] = ($perFam[(int)$r['family_id']] ?? 0) + 1;
  $need = []; if ($kv) { $ids = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r['family_id'], $kv)))); $need = $ids ? collection_data($ids) : []; } ?>
<div class="card"><h2>הוראות קבע (אשראי ובנקאיות)</h2>
<p class="mu">שיוך הוראה לתיק נעשה אוטומטית לפי ת"ז/טלפון/מייל ושם, וניתן לתקן ידנית. כשסכום שכר הלימוד החודשי של התיק (אחרי הנחות) שונה ממה שמוגדר בנדרים פלוס, מופיע כפתור שמעדכן את סכום ההוראה בנדרים פלוס לחיוב הבא. לפני כל עדכון יש אישור, והסכום נבדק מחדש אחרי השליחה. עדכון ישיר בממשק של נדרים פלוס לא מגיע אלינו, ולכן כדאי לעדכן שכר לימוד רק כאן.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="pullkeva"><button>משיכת הוראות קבע</button><?php $lk = setting_get('nedarim_last_keva', ''); if ($lk) echo ' <span class="mu">משיכה אחרונה: ' . e(date('d/m/Y H:i', strtotime($lk))) . '</span>'; ?></form>
<?php foreach (['card' => 'אשראי', 'bank' => 'בנקאית'] as $dk => $dl) if ($kk = setting_get('nedarim_keys_' . $dk, '')) echo '<details><summary class="mu">שדות שהתקבלו מנדרים פלוס (' . $dl . ') – לבדיקה טכנית</summary><p class="mu">' . e($kk) . '</p></details>'; ?>
<?php if ($kv): ?><div class="sc"><table><tr><th>סוג</th><th>הוראה</th><th>שם בנדרים פלוס</th><th>טלפון</th><th>סכום בנדרים</th><th>חיוב הבא</th><th>תיק במערכת</th><th>נדרש לפי שכר לימוד</th><th></th></tr>
<?php foreach ($kv as $r): $fid = (int)$r['family_id']; $want = $fid ? (float)($need[$fid]['monthly'] ?? 0) : null; $diff = $want !== null && $r['active'] && abs($want - (float)$r['amount']) > 0.004; ?>
<tr<?= $fid ? '' : ' class="unm"' ?>><td><?= $r['kind'] === 'bank' ? 'בנקאית' : 'אשראי' ?><?= $r['active'] ? '' : ' (לא פעילה)' ?></td><td><?= (int)$r['keva_id'] ?></td><td><?= e($r['client_name']) ?><?= $r['err_text'] !== '' ? '<br><span class="er">' . e($r['err_text']) . '</span>' : '' ?></td><td><?= e($r['phone']) ?><?= $r['bank_info'] !== '' ? '<br><span class="mu">' . e($r['bank_info']) . '</span>' : '' ?></td><td class="n"><?= e(money($r['amount'])) ?></td><td><?= e($r['next_date']) ?></td>
<td><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="link"><input type="hidden" name="kind" value="<?= e($r['kind']) ?>"><input type="hidden" name="keva" value="<?= (int)$r['keva_id'] ?>"><select name="fam" aria-label="תיק"><option value="0">— לא משויך —</option><?php foreach ($fams as $f): ?><option value="<?= (int)$f['id'] ?>"<?= (int)$f['id'] === $fid ? ' selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select> <button class="sec">שמירה</button></form></td>
<td class="n"><?= $want === null ? '' : e(money($want)) ?></td>
<td><?php if ($diff): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="push"><input type="hidden" name="kind" value="<?= e($r['kind']) ?>"><input type="hidden" name="keva" value="<?= (int)$r['keva_id'] ?>"><?php if (($perFam[$fid] ?? 0) > 1): ?><span class="mu">כמה הוראות בתיק – העדכון מתבצע בכרטיס המשפחה</span><?php else: ?><button data-confirm="לעדכן בנדרים פלוס את סכום ההוראה של <?= e($r['client_name']) ?> מ-<?= e(money($r['amount'])) ?> ל-<?= e(money($want)) ?>? הסכום החדש יחויב בחיוב הבא.">עדכון בנדרים פלוס ל-<?= e(money($want)) ?></button><?php endif; ?></form><?php elseif ($fid): ?><span class="ok">מסונכרן ✓</span><?php endif; ?></td></tr>
<?php endforeach; ?></table></div><?php endif; ?></div>
<div class="card"><h2>עסקאות אשראי</h2>
<p class="mu">נשמרו <?= $cnt ?> עסקאות<?php $lp = setting_get('nedarim_last_pull', ''); if ($lp) echo ' · משיכה אחרונה: ' . e(date('d/m/Y H:i', strtotime($lp))); ?>. המשיכה מוגבלת ל-20 בקשות בשעה.</p>
<form method="post" class="bar"><?= csrf_field() ?><input type="hidden" name="act" value="pull"><button>משיכת עסקאות חדשות</button></form>
<?php if ($rows): ?><div class="sc"><table><tr><th>מספר</th><th>תאריך</th><th>שם</th><th>טלפון</th><th>סכום</th><th>סוג</th><th>הוראת קבע</th><th>4 ספרות</th><th>הערות</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= (int)$r['tid'] ?></td><td><?= $r['tx_time'] ? e(date('d/m/Y H:i', strtotime($r['tx_time']))) : '' ?></td><td><?= e($r['client_name']) ?></td><td><?= e($r['phone']) ?></td><td class="n"><?= e(money($r['amount'])) ?></td><td><?= e($r['tx_type']) ?></td><td><?= $r['keva_id'] ? (int)$r['keva_id'] : '' ?></td><td><?= e($r['last4']) ?></td><td><?= e($r['comments']) ?></td></tr><?php endforeach; ?></table></div>
<?php if ($cnt > 100): ?><p class="mu">מוצגות 100 העסקאות האחרונות.</p><?php endif; endif; ?></div>
<?php endif; ?>
<?php page_foot();
