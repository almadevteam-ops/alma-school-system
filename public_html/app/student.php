<?php
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_login();
$isAdmin = $u['role'] === 'admin';
// key => [label, maxlen, sensitive]
$F = [
  'name' => ['שם מלא', 100, 0], 'grade' => ['כיתה', 4, 0], 'cls' => ['כיתה מפורטת', 8, 0],
  'idn' => ['תעודת זהות', 9, 1], 'dob' => ['תאריך לידה', 12, 0], 'city' => ['עיר', 80, 0], 'addr' => ['רחוב', 200, 0], 'house_no' => ['מספר בית', 12, 0],
  'email' => ['אימייל', 150, 0], 'phone' => ['טלפון התלמידה', 30, 0],
  'f_name' => ['שם האב', 80, 0], 'f_phone' => ['טלפון האב', 30, 0], 'f_id' => ['ת״ז האב', 9, 1],
  'm_name' => ['שם האם', 80, 0], 'm_phone' => ['טלפון האם', 30, 0], 'm_id' => ['ת״ז האם', 9, 1],
  'hmo' => ['קופת חולים', 30, 0], 'doctor' => ['שם הרופא המטפל', 100, 0],
];
if (!students_has_col('doctor')) unset($F['doctor']);   // עד עדכון מסד הנתונים
const ID_FIELDS = ['idn', 'f_id', 'm_id'];
const PHONE_FIELDS = ['phone', 'f_phone', 'm_phone'];
/** שדות שרק מנהלת מערכת יכולה לערוך בכרטיס של תלמידה קיימת. */
const REQUIRED = ['name', 'grade', 'idn', 'dob', 'city', 'addr', 'f_name', 'f_phone', 'f_id', 'm_name', 'm_phone', 'm_id', 'hmo'];   // שם וכיתה תמיד; השאר חובה ביצירה, ובעריכה רק אם כבר מולאו (נתונים ישנים לא חוסמים שמירה)
const ADMIN_ONLY = ['name', 'idn', 'f_name', 'm_name', 'f_id', 'm_id'];
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$err = ''; $msg = ''; $badf = [];
$row = null;
if ($id) {
  $st = db()->prepare('SELECT * FROM students WHERE id = ?'); $st->execute([$id]); $row = $st->fetch();
  if (!$row) fail_page(404, 'התלמידה לא נמצאה.');
}
$snapStr = (string)($_POST['_snap'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $act = (string)($_POST['act'] ?? 'save');
  if (in_array($act, ['rem_add', 'rem_off', 'rem_now'], true)) {   // תזכורות: אותו רכיב כמו בתיק הגבייה
    require_role(COLLECTION_ROLES); if (!$row) fail_page(404, 'התלמידה לא נמצאה.');
    rem_handle_post($u, !empty($row['family_id']) ? (int)$row['family_id'] : null, $id, 'student.php?id=' . $id);
  }
  if ($act === 'archive') {
    require_role(['admin', 'secretary']);
    if (!$row || empty($_POST['ok'])) fail_page(400, 'נדרש אישור להעברה לארכיון.');
    $who = mb_substr((string)($u['name'] ?: $u['username']), 0, 100);
    db()->prepare('UPDATE students SET archived_at = ?, archived_by = ? WHERE id = ?')->execute([now(), $who, $id]);
    db()->prepare('INSERT INTO student_notes (student_id, body, author_id, author_name, created_at) VALUES (?,?,?,?,?)')->execute([$id, 'הועברה לארכיון בתאריך ' . date('d/m/Y') . ' ע"י ' . $who, $u['id'], $who, now()]);
    audit('archive', 'student', (string)$id, $row['name']);
    $bk = (string)($_POST['back'] ?? ''); // חזרה לרשימה שממנה הגענו (רק דף פנימי)
    redirect(preg_match('~^[a-z_]+\.php(\?[A-Za-z0-9%_=&.\-]*)?$~', $bk) ? $bk : 'students.php');
  }
  if ($act === 'sib_add' || $act === 'sib_del') {
    if (!can_edit() || !$row || !can_see_ids()) fail_page(403, 'אין לך הרשאה.');
    if ($act === 'sib_del') { db()->prepare('DELETE FROM student_sibs WHERE id = ? AND student_id = ?')->execute([(int)($_POST['sib'] ?? 0), $id]); audit('sib_del', 'student', (string)$id, ''); redirect('student.php?id=' . $id . '&m=' . rawurlencode('הוסר.') . '#sibs'); }
    $nm = mb_substr(trim((string)($_POST['sname'] ?? '')), 0, 100); $si = norm_id((string)($_POST['sidn'] ?? '')); $sd = dob_iso((string)($_POST['sdob'] ?? ''));
    if ($nm === '') redirect('student.php?id=' . $id . '&e=' . rawurlencode('נא למלא שם.') . '#sibs');
    if ($si !== '' && (!preg_match('/^\d{9}$/', $si) || !valid_il_id($si))) redirect('student.php?id=' . $id . '&e=' . rawurlencode('יש להקליד מספר זהות תקין.') . '#sibs');
    db()->prepare('INSERT INTO student_sibs (student_id, name, idn, dob, created_at) VALUES (?,?,?,?,?)')->execute([$id, $nm, $si, $sd, now()]);
    audit('sib_add', 'student', (string)$id, $nm); redirect('student.php?id=' . $id . '&m=' . rawurlencode('נוסף.') . '#sibs');
  }
  if (!can_edit()) fail_page(403, 'אין לך הרשאת עריכה.');
  $d = [];
  foreach ($F as $k => [$lbl, $max]) $d[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
  $d['cls'] = cls_norm($d['grade'], $d['cls']);
  // שדות נעולים לא-מנהלת: הערך הקיים נשמר, גם אם נשלח משהו אחר
  if ($row && !$isAdmin) foreach (ADMIN_ONLY as $k) $d[$k] = (string)$row[$k];
  if (!can_see_ids()) foreach (ID_FIELDS as $k) $d[$k] = (string)($row[$k] ?? '');
  foreach (ID_FIELDS as $k) $d[$k] = norm_id($d[$k]);
  $dobIn = $d['dob'];
  $d['dob'] = dob_iso($dobIn);
  if ($d['dob'] === '' && $dobIn === '' && $row && $row['dob'] !== '' && dob_iso((string)$row['dob']) === '') $d['dob'] = (string)$row['dob'];   // תאריך ישן שלא ניתן לפענוח לא נמחק
  $d['house_no'] = preg_replace('/\s+/u', '', $d['house_no']) ?? $d['house_no'];
  foreach (PHONE_FIELDS as $k) $d[$k] = norm_phone($d[$k]);
  $d['hmo'] = $d['hmo'] === '' ? HMO_UNKNOWN : $d['hmo'];
  $oldStatus = $row['status'] ?? 'active';
  $d['status'] = ($isAdmin && isset(STATUS[$_POST['status'] ?? ''])) ? $_POST['status'] : $oldStatus;
  $statusNote = mb_substr(trim((string)($_POST['status_note'] ?? '')), 0, NOTE_MAX_LEN);
  $mIn = (string)($_POST['marital'] ?? '');
  $d['marital'] = isset(MARITAL[$mIn]) ? $mIn : ($row ? (string)$row['marital'] : '');   // בתלמידה חדשה חובה לבחור
  $d['allergy'] = !empty($_POST['allergy']) ? 1 : 0;
  $al = array_values(array_intersect(ALLERGY_OPTS, (array)($_POST['allergy_list'] ?? [])));
  $d['allergy_list'] = $d['allergy'] ? implode(',', $al) : '';
  $d['allergy_other'] = ($d['allergy'] && in_array('אחר', $al, true)) ? mb_substr(trim((string)($_POST['allergy_other'] ?? '')), 0, 120) : '';
  $d['vaada'] = !empty($_POST['vaada']) ? 1 : 0;
  $d['vaada_note'] = $d['vaada'] ? mb_substr(trim((string)($_POST['vaada_note'] ?? '')), 0, 255) : '';
  $d['s07'] = !empty($_POST['s07']) ? 1 : 0;
  $d['is_apt'] = !empty($_POST['is_apt']) ? 1 : 0;
  $lm = (int)($_POST['left_month'] ?? 0);
  $d['left_month'] = ($d['status'] === 'left' && $lm >= 1 && $lm <= 12) ? $lm : null;
  if ($isAdmin && $d['status'] === 'left' && $d['left_month'] === null && $row && $row['status'] !== 'left') $d['left_month'] = null;
  $d['disc_on'] = !empty($_POST['disc_on']) ? 1 : 0;
  $d['disc_amt'] = $d['disc_on'] ? max(0, round((float)str_replace(',', '.', (string)($_POST['disc_amt'] ?? '0')), 2)) : 0;
  $d['disc_by'] = $d['disc_on'] ? mb_substr(trim((string)($_POST['disc_by'] ?? '')), 0, 100) : '';
  $d['disc_link'] = $d['disc_on'] ? mb_substr(trim((string)($_POST['disc_link'] ?? '')), 0, 255) : '';
  $d['disc_note'] = $d['disc_on'] ? mb_substr(trim((string)($_POST['disc_note'] ?? '')), 0, 255) : '';
  $d['disc_status'] = $d['disc_on'] && $isAdmin && ($_POST['disc_status'] ?? '') === 'approved' ? 'approved' : 'pending';
  if ($row && !$isAdmin && (int)$row['disc_on'] === $d['disc_on'] && (float)$row['disc_amt'] === (float)$d['disc_amt']) $d['disc_status'] = (string)$row['disc_status'];   // לא שונה: האישור נשמר
  if (!$d['disc_on']) $d['disc_status'] = 'approved';
  $chg = fn(string $k) => !$row || (string)$row[$k] !== (string)$d[$k];   // בדיקות תקינות רק על מה ששונה (נתונים ישנים לא חוסמים שמירה)
  foreach (REQUIRED as $k) {
    if (in_array($k, ID_FIELDS, true) && !can_see_ids()) continue;
    if ($k === 'addr' && geo_is_exception($d['city'])) continue;   // "דירה בנשר" וכד': אין רחוב
    $curv = ($k === 'hmo' && ($row['hmo'] ?? '') === HMO_UNKNOWN) ? '' : (string)($row[$k] ?? '');
    $must = !$id || in_array($k, ['name', 'grade'], true) || $curv !== '';
    $filled = $k === 'grade' ? in_array($d['grade'], GRADES, true) : ($k === 'hmo' ? in_array($d['hmo'], HMO_LIST, true) : trim((string)$d[$k]) !== '');
    if ($must && !$filled) $badf[] = $k;
  }
  $dup = false;
  if (!$id && $d['idn'] !== '') { $q = db()->prepare('SELECT name FROM students WHERE idn = ? LIMIT 1'); $q->execute([$d['idn']]); $dup = $q->fetchColumn(); }
  if (!$id && !isset(MARITAL[$d['marital']])) { $badf[] = 'marital'; }
  if ($badf) $err = 'יש למלא את השדות המסומנים באדום.';
  elseif (!$id && can_see_ids() && (!preg_match('/^\d{9}$/', $d['idn']) || !valid_il_id($d['idn']))) { $badf[] = 'idn'; $err = 'תעודת זהות: יש להקליד מספר זהות תקין.'; }
  elseif ($dup !== false) { $badf[] = 'idn'; $err = 'כבר קיימת תלמידה עם מספר הזהות הזה (' . $dup . ').'; }
  elseif ($d['disc_on'] && $d['disc_amt'] <= 0) $err = 'הנחה: יש להזין סכום גדול מאפס.';
  elseif ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $badf[] = 'email'; $err = 'כתובת האימייל לא תקינה.'; }
  elseif ($dobIn !== '' && dob_iso($dobIn) === '') { $badf[] = 'dob'; $err = 'תאריך הלידה לא תקין.'; }
  elseif ($d['dob'] !== '' && dob_iso($d['dob']) !== '' && $d['dob'] > date('Y-m-d')) { $badf[] = 'dob'; $err = 'תאריך הלידה לא יכול להיות בעתיד.'; }
  else {
    foreach (ID_FIELDS as $k) if ($d[$k] !== '' && $chg($k) && (!preg_match('/^\d{9}$/', $d[$k]) || preg_match('/^0+$/', $d[$k]) || !valid_il_id($d[$k]))) { $badf[] = $k; $err = $F[$k][0] . ': יש להקליד מספר זהות תקין.'; break; }
    if (!$err) foreach (PHONE_FIELDS as $k) if ($d[$k] !== '' && $chg($k) && !phone_ok($d[$k])) { $badf[] = $k; $err = $F[$k][0] . ': מספר טלפון לא תקין (לדוגמה 050-1234567 או 04-1234567).'; break; }
    if (!$err) $err = geo_check($d['city'], $d['addr'], $d['house_no'], $chg('city'), $chg('addr') || $chg('city'), $chg('house_no') || $chg('addr')) ?? '';
    if (!$err && $chg('hmo') && !in_array($d['hmo'], [...HMO_LIST, HMO_UNKNOWN], true)) $err = 'נא לבחור קופת חולים מהרשימה.';
    if (!$err && $row && $d['status'] !== $oldStatus && $statusNote === '') $err = 'שינוי סטטוס מחייב הערה: נא לכתוב את הסיבה.';
  }
  if (!$err) {
    if ($id) {
      $pdo = db(); $pdo->beginTransaction(); $cq = $pdo->prepare('SELECT * FROM students WHERE id = ? FOR UPDATE'); $cq->execute([$id]); $cur = $cq->fetch() ?: $row;
      [$sv, $cf, $th] = snap_merge(snap_read($snapStr), $cur, $d);   // מיזוג: לא דורסים שינויים של אחרות
      if ($cf) {
        $pdo->rollBack(); $snapStr = snap_make($cur);
        $names = implode(', ', array_unique(array_map(fn($k) => $F[$k][0] ?? ($k === 'status' ? 'סטטוס' : $k), $cf)));
        $err = 'בזמן שעבדת על הכרטיס, ' . last_editor('student', $id) . ' שינתה את: ' . $names . '. השינוי שלה לא נדרס. בדקי את הערכים שבטופס ושמרי שוב אם את רוצה להחליף אותם.';
        foreach ($cf as $k) $badf[] = $k;
      } else {
        foreach ($th as $k) $d[$k] = $cur[$k];   // שדה ששונה ע"י אחרת ולא נגעתי בו: נשאר כפי שהוא
        $changed = array_keys($sv);
        if ($sv) $pdo->prepare('UPDATE students SET ' . implode(',', array_map(fn($k) => "$k = ?", array_keys($sv))) . ', updated_at = ? WHERE id = ?')->execute([...array_values($sv), now(), $id]);
        $pdo->commit();
        if ($d['status'] !== $oldStatus) {
          db()->prepare('INSERT INTO student_notes (student_id, body, author_id, author_name, created_at) VALUES (?,?,?,?,?)')->execute([$id, 'שינוי סטטוס: ' . (STATUS[$oldStatus] ?? $oldStatus) . ' ← ' . (STATUS[$d['status']] ?? $d['status']) . "\nסיבה: " . $statusNote, $u['id'], mb_substr((string)($u['name'] ?: $u['username']), 0, 100), now()]);
          audit('status_change', 'student', (string)$id, $oldStatus . '→' . $d['status']);
        }
        if ($d['is_apt'] && !(int)$row['is_apt']) apt_apply($id);
        if ($d['disc_on'] && ((float)$row['disc_amt'] !== (float)$d['disc_amt'] || !(int)$row['disc_on'])) audit('discount', 'student', (string)$id, $d['disc_amt'] . ' ₪ · ' . $d['disc_status'] . ' · ' . $d['disc_by']);
        audit('update', 'student', (string)$id, 'שדות: ' . implode(',', $changed));
        $thn = implode(', ', array_unique(array_map(fn($k) => $F[$k][0] ?? $k, $th)));
        redirect('student.php?id=' . $id . '&saved=1' . ($th ? '&m=' . rawurlencode('נשמר. שימי לב: ' . $thn . ' שונו בינתיים ע"י מישהי אחרת ונשארו כפי שהם.') : ''));
      }
    } else {
      $d['status'] = 'active';
      $cols = implode(',', array_keys($d));
      $ph = implode(',', array_fill(0, count($d), '?'));
      db()->prepare("INSERT INTO students ($cols, created_at, updated_at) VALUES ($ph, ?, ?)")->execute([...array_values($d), now(), now()]);
      $nid = (int)db()->lastInsertId();
      if ($d['is_apt']) apt_apply($nid);
      audit('create', 'student', (string)$nid, $d['name']);
      try { notify_new_student($d, $nid); } catch (Throwable $t) { audit('new_student_mail_failed', 'student', (string)$nid, mb_substr($t->getMessage(), 0, 200)); }
      $notes = []; $fileErrs = [];
      if (can_see_ids()) foreach (['parent_id', 'spach'] as $in) {   // מסמכים שהועלו יחד עם התלמידה
        $fs = $_FILES[$in] ?? null;
        if ($fs && is_array($fs['name'])) foreach ($fs['name'] as $i => $n) {
          if ($fs['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
          [$good, $info] = store_student_file(['name' => $n, 'tmp_name' => $fs['tmp_name'][$i], 'error' => $fs['error'][$i]], $nid, $in, (int)$u['id']);
          if ($good) audit('file_upload', 'student', (string)$nid, FILE_KINDS[$in] . ': ' . clean_name($n)); else $fileErrs[] = clean_name($n) . ': ' . $info;
        }
      }
      $lo = null;
      if (can_edit() && !empty($_POST['sp']) && is_array($_POST['sp'])) { $lo = leads_store($nid, $_POST['sp'], ($_POST['sp_src'] ?? '') === 'manual' ? 'manual' : 'ocr', (string)($u['name'] ?: $u['username'])); $notes[] = leads_msg($lo); }
      $notes = array_merge($fileErrs, $notes); $bad = $fileErrs || ($lo && $lo['bad']);
      redirect('student.php?id=' . $nid . '&saved=1' . ($notes ? '&' . ($bad ? 'e=' : 'm=') . rawurlencode('התלמידה נשמרה. ' . implode(' | ', $notes)) : ''));
    }
  }
  $row = array_merge($row ?: [], $d);   // keep typed values on error
  $row['status_note'] = $statusNote;
}
if (!empty($_GET['saved'])) $msg = 'נשמר.';
if (!empty($_GET['m'])) $msg = mb_substr((string)$_GET['m'], 0, 300);
if (!empty($_GET['e'])) $err = mb_substr((string)$_GET['e'], 0, 500);
if ($row && $_SERVER['REQUEST_METHOD'] === 'GET' && can_see_ids()) audit('view', 'student', (string)$id, 'צפייה בכרטיס');
$ro = !can_edit();
$sfiles = [];
if ($id && can_see_ids()) { $q = db()->prepare('SELECT id, kind, orig_name, mime, size, created_at' . (sf_has_red() ? ', redacted' : ', 1 AS redacted') . ' FROM student_files WHERE student_id = ? ORDER BY id'); $q->execute([$id]); $sfiles = $q->fetchAll(); }
$val = fn($k) => $row[$k] ?? '';
page_head($row ? $row['name'] : 'תלמידה חדשה');
?>
<?php if ($row && $id): ?><div class="sub"><div class="in"><a href="students.php">‹ חזרה לתלמידות</a><b class="nm"><?= e($row['name']) ?></b><span class="mu">כיתה <?= e(class_label((string)$row['grade'], (string)($row['cls'] ?? ''))) ?></span><span class="gap"></span><span class="pill <?= e($row['status']) ?>"><?= e(STATUS[$row['status']] ?? $row['status']) ?></span></div></div><?php endif; ?>
<h1><?= $row ? e($row['name']) : 'תלמידה חדשה' ?></h1>
<?php if ($id) echo presence_box('student', $id); ?>
<?php if (!empty($row['archived_at'])) echo '<p class="aptn">התלמידה בארכיון (מאז ' . e(date('d/m/Y', strtotime((string)$row['archived_at']))) . '). כל הרשומות שלה נשמרו.' . ($isAdmin ? ' <a href="archive.php">לדף הארכיון</a>' : '') . '</p>'; ?>
<?php if ($msg) echo '<p class="ok">' . e($msg) . '</p>'; if ($err) echo '<p class="er">' . e($err) . '</p>'; ?>
<?php if ($row && $id && ($row['marital'] ?? '') === 'divorced' && !has_divorce_doc($id)): ?><p class="er alertbar">⚠ הורים גרושים: חסר מסמך חתום על ידי שני ההורים. <a href="?id=<?= (int)$id ?>&open=docs#s-docs">להעלאת המסמך</a></p><?php endif; ?>
<?php sec_open('details', 'פרטי תלמידה', ($row['grade'] ?? '') !== '' ? 'כיתה ' . class_label((string)$row['grade'], (string)($row['cls'] ?? '')) : '', '☺', ['details']); ?>
<form method="post" class="dirty" autocomplete="off" novalidate enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php if ($id): ?><input type="hidden" name="_snap" value="<?= e($snapStr !== '' ? $snapStr : snap_make($row)) ?>"><?php endif; ?>
  <div class="fg">
  <?php foreach ($F as $k => [$lbl, $max, $sens]):
    if ($sens && !can_see_idnum()) continue;
    $lock = $ro || ($id && !$isAdmin && in_array($k, ADMIN_ONLY, true));
    $dis = $lock ? ' disabled' : '';
    $curv = ($k === 'hmo' && ($row['hmo'] ?? '') === HMO_UNKNOWN) ? '' : (string)($row[$k] ?? ''); $isReq = in_array($k, ['name', 'grade'], true) || (in_array($k, REQUIRED, true) && (!$id || $curv !== '')); $req = $isReq && !$lock; $star = $isReq ? ' <span class="req">*</span>' : '';
    $bc = in_array($k, $badf, true) ? ' class="bad"' : '';
    $reqa = $req ? ' required' : '';
    if ($k === 'grade') {
      echo '<label><span>' . e($lbl) . $star . '</span><select name="grade"' . $bc . ($ro ? ' disabled' : '') . $reqa . '><option value=""></option>';
      foreach (GRADES as $x) echo '<option' . ($val('grade') === $x ? ' selected' : '') . '>' . e($x) . '</option>';
      echo '</select></label>'; continue;
    }
    if ($k === 'cls') {
      echo '<label><span>' . e($lbl) . '</span><select name="cls"' . ($ro ? ' disabled' : '') . '><option value="">—</option>';
      foreach (['1', '2', '3'] as $x) echo '<option' . (cls_digit((string)$val('cls')) === $x ? ' selected' : '') . '>' . $x . '</option>';
      echo '</select></label>'; continue;
    }
    if ($k === 'hmo') {
      $cur = (string)$val('hmo'); $opts = [...HMO_LIST]; if ($cur !== '' && !in_array($cur, $opts, true)) $opts[] = $cur;
      if ($isReq) $opts = array_values(array_filter($opts, fn($x) => $x !== HMO_UNKNOWN));
      echo '<label><span>' . e($lbl) . $star . '</span><select name="hmo"' . $bc . ($ro ? ' disabled' : '') . $reqa . '><option value="">' . ($isReq ? 'בחרי קופת חולים' : HMO_UNKNOWN) . '</option>';
      foreach ($opts as $x) echo '<option' . ($cur === $x ? ' selected' : '') . '>' . e($x) . '</option>';
      echo '</select></label>'; continue;
    }
    $v = (string)$val($k); $attr = '';
    $geo = geo_ready() && !$ro;
    if (in_array($k, ID_FIELDS, true)) $attr = ' inputmode="numeric" data-digits="1" data-init="' . e($v) . '" dir="ltr"';
    elseif (in_array($k, PHONE_FIELDS, true)) { $v = fmt_phone($v); $attr = ' type="tel" inputmode="tel" dir="ltr"'; }
    elseif ($k === 'dob') {
      $iso = dob_iso($v); $attr = ' type="date" min="1990-01-01" max="' . date('Y-m-d') . '" dir="ltr"';
      if ($v !== '' && $iso === '') $star .= ' <span class="mu">(קיים: ' . e($v) . ', יש לבחור תאריך)</span>';
      $v = $iso;
    }
    elseif ($k === 'city' && $geo) $attr = ' data-geo="city" list="geo-cities" placeholder="הקלידי ובחרי מהרשימה"';
    elseif ($k === 'addr' && $geo) $attr = ' data-geo="street" list="geo-streets" placeholder="בחרי רחוב מהרשימה"';
    elseif ($k === 'house_no') $attr = ($geo ? ' data-geo="house"' : '') . ' placeholder="למשל 12 או 12א" dir="ltr"';
    echo '<label><span>' . e($lbl) . $star . '</span><input name="' . $k . '" maxlength="' . ($max > 9 && in_array($k, ID_FIELDS, true) ? 9 : $max) . '" value="' . e($v) . '"' . $attr . $bc . $dis . $reqa . '></label>';
  endforeach; ?>
  <label><span>מצב הורים<?= $id ? '' : ' <span class="req">*</span>' ?></span><select name="marital"<?= in_array('marital', $badf, true) ? ' class="bad"' : '' ?><?= $ro ? ' disabled' : '' ?><?= $id ? '' : ' required' ?>><?php if (!$id): ?><option value="">בחרי</option><?php endif; foreach (MARITAL as $mk => $ml) echo '<option value="' . $mk . '"' . ((string)$val('marital') === $mk ? ' selected' : '') . '>' . e($ml) . '</option>'; ?></select></label>
  <label class="chk"><input type="checkbox" name="is_apt" value="1"<?= $val('is_apt') ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> גרה בדירה (שכר הלימוד משולם ע"י מורשת גד)</label>
  <label class="chk"><input type="checkbox" name="vaada" value="1" data-tg="vaada"<?= $val('vaada') ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> עברה ועדה</label>
  <label class="wide" data-g="vaada"<?= $val('vaada') ? '' : ' hidden' ?>>פירוט הוועדה (תאריך / החלטה)<input name="vaada_note" maxlength="255" value="<?= e((string)$val('vaada_note')) ?>"<?= $ro ? ' disabled' : '' ?>></label>
  <label class="chk"><input type="checkbox" name="s07" value="1"<?= $val('s07') ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> מוגדרת 07</label>
  <div class="wide algbox">
    <label class="chk"><input type="checkbox" name="allergy" value="1" data-tg="allergy"<?= $val('allergy') ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> יש רגישות למזון כלשהו</label>
    <div class="algopts" data-g="allergy"<?= $val('allergy') ? '' : ' hidden' ?>><span class="mu">סוגי הרגישות:</span>
      <div class="algl"><?php $alc = explode(',', (string)$val('allergy_list')); foreach (ALLERGY_OPTS as $x): ?><label class="chk"><input type="checkbox" name="allergy_list[]" value="<?= e($x) ?>"<?= in_array($x, $alc, true) ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> <?= e($x) ?></label><?php endforeach; ?></div>
      <input name="allergy_other" maxlength="120" placeholder="פירוט (אחר)" value="<?= e((string)$val('allergy_other')) ?>"<?= $ro ? ' disabled' : '' ?>>
    </div>
  </div>
  <?php if ($u['role'] !== 'counselor'): ?>   <?php /* יועצת לא רואה הנחות ונתוני גבייה */ ?>
  <div class="wide dsc"><label class="chk"><input type="checkbox" name="disc_on" value="1" data-tg="disc"<?= $val('disc_on') ? ' checked' : '' ?><?= $ro ? ' disabled' : '' ?>> יש הנחה <?php if ($val('disc_on') && ($val('disc_status') ?: 'approved') === 'pending') echo '<span class="pill pending">ממתינה לאישור</span>'; ?></label>
    <div class="fg" data-g="disc"<?= $val('disc_on') ? '' : ' hidden' ?>>
      <label>הנחה לחודש (₪)<input name="disc_amt" inputmode="decimal" value="<?= e($val('disc_amt') ? rtrim(rtrim((string)$val('disc_amt'), '0'), '.') : '') ?>"<?= $ro ? ' disabled' : '' ?>></label>
      <label>סטטוס ההנחה<select name="disc_status"<?= ($ro || !$isAdmin) ? ' disabled' : '' ?>><?php foreach (DISC_STATUS as $k => $v) echo '<option value="' . $k . '"' . ((($val('disc_status') ?: 'approved') === $k) ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select></label>
      <label>מי אישרה<input name="disc_by" maxlength="100" value="<?= e((string)$val('disc_by')) ?>"<?= $ro ? ' disabled' : '' ?>></label>
      <label>קישור לאישור<input name="disc_link" maxlength="255" dir="ltr" value="<?= e((string)$val('disc_link')) ?>"<?= $ro ? ' disabled' : '' ?>></label>
      <label class="wide">הערות להנחה<input name="disc_note" maxlength="255" value="<?= e((string)$val('disc_note')) ?>"<?= $ro ? ' disabled' : '' ?>></label>
    </div>
    <?php if (!$isAdmin): ?><p class="mu" data-g="disc"<?= $val('disc_on') ? '' : ' hidden' ?>>הנחה שנקבעה או שונתה על ידך תמתין לאישור מנהלת.</p><?php endif; ?>
  </div>
  <?php endif; ?>
  <label>סטטוס<select name="status" data-orig="<?= e($val('status') ?: 'active') ?>"<?= ($ro || !$isAdmin || !$id) ? ' disabled' : '' ?>><?php foreach (STATUS as $k => $v) echo '<option value="' . $k . '"' . (($val('status') ?: 'active') === $k ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select></label>
  <label id="lmwrap"<?= $val('status') === 'left' ? '' : ' hidden' ?>>עזבה מחודש<select name="left_month"<?= ($ro || !$isAdmin) ? ' disabled' : '' ?>><option value="">—</option><?php foreach (SCHOOL_MONTHS as $i => $mn) echo '<option value="' . ($i + 1) . '"' . ((int)$val('left_month') === $i + 1 ? ' selected' : '') . '>' . e($mn) . '</option>'; ?></select></label>
  <?php if ($isAdmin && $id): ?><label class="wide" id="stnote"<?= (($val('status_note') ?? '') === '') ? ' hidden' : '' ?>>סיבת שינוי הסטטוס (חובה)<input name="status_note" maxlength="500" value="<?= e((string)($row['status_note'] ?? '')) ?>" placeholder="למשל: עברה למוסד אחר"></label><?php endif; ?>
  </div>
  <?php if (geo_ready() && !$ro): ?><datalist id="geo-cities"></datalist><datalist id="geo-streets"></datalist><?php endif; ?>
  <?php if (!$id && !$ro): ?>
  <fieldset class="spbox" data-mode="new">
    <legend>תעודת זהות אחד ההורים + ספח מלא</legend>
    <p class="mu">קובץ אחד (תמונה או PDF) שמכיל את תעודת הזהות של אחד ההורים ואת הספח המלא. הספח נקרא אוטומטית: האחים והאחיות נכנסים למאגר הרישום העתידי. אפשר גם בלי, ולהוסיף מאוחר יותר מכרטיס התלמידה.</p>
    <div class="fg">
      <label>קובץ תעודת זהות + ספח<input type="file" name="spach[]" data-spfile data-idredact="spach" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
    </div>
    <input type="hidden" name="sp_src" value="ocr">
    <p class="spstat" aria-live="polite"></p>
    <div class="spman" hidden><div class="sprows"></div><button type="button" class="btn sec" data-spadd>＋ הוספת אח/אחות</button></div>
    <div class="sphid"></div>
  </fieldset>
  <?php endif; ?>
  <?php if (!$ro): ?><p class="mu"><span class="req">*</span> שדה חובה</p><?php endif; ?>
  <div class="acts">
  <?php if (!$ro): ?><button class="sv" disabled>שמירה</button><?php endif; ?>
  <a class="btn sec" href="<?= $id ? 'student.php?id=' . (int)$id : 'students.php' ?>">ביטול</a>
  </div>
  <?php if ($id && $val('idn') !== '' && !valid_il_id((string)$val('idn')) && can_see_ids()) echo '<p class="mu">שימו לב: מספר הזהות שהוזן לא עובר בדיקת תקינות.</p>'; ?>
</form>
<?php sec_close(); ?>
<?php if ($id && in_array($u['role'], COLLECTION_ROLES, true)) notes_card([['id' => $id, 'name' => $row['name']]], 'student.php?id=' . $id); ?>
<?php if ($id && in_array($u['role'], COLLECTION_ROLES, true)):
  $fid = $row['family_id'] ?? null; ?>
<?php sec_open('fee', 'גבייה', $fid ? 'יש תיק גבייה' : 'אין תיק גבייה', '₪'); ?>
  <?php if ($fid): ?><a class="btn sec" href="family.php?id=<?= (int)$fid ?>">פתיחת תיק הגבייה</a>
  <?php else: ?><form method="post" action="family.php" class="inl"><?= csrf_field() ?><input type="hidden" name="act" value="create"><input type="hidden" name="student_id" value="<?= (int)$id ?>"><button class="sec">פתיחת תיק גבייה</button></form>
  <?php endif; ?>
<?php sec_close(); ?>
<?php if (!rem_has_student()): ?><p class="aptn">כדי להפעיל תזכורות בכרטיס התלמידה יש להריץ "עדכון מסד נתונים".</p>
<?php else: rem_section($u, $fid ? (int)$fid : null, $id, $id, 'תזכורת גבייה – ' . $row['name'], 'להתקשר להורים של ' . $row['name'] . ' ולשאול מה עם התשלום.', 'להזכיר או להתקשר'); endif; ?>
<?php endif; ?>
<?php if ($id && can_edit() && docs_ready() && ($dgt = doc_templates())): $dgh = doc_history($id); $dgm = $_SESSION['docmsg'] ?? null; unset($_SESSION['docmsg']); $dgy = doc_year_start();
  sec_open('docgen', 'הפקת מסמכים (אישור לימודים ועוד)', count($dgh) ? count($dgh) . ' מסמכים בהיסטוריה' : 'אישור לימודים בלחיצה', '✎', $dgm ? ['docgen'] : []); ?>
  <?php if ($dgm) echo '<p class="' . ($dgm[0] ? 'ok' : 'er') . '">' . e($dgm[1]) . '</p>'; ?>
  <form method="post" action="documents.php" class="fg"><?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>"><input type="hidden" name="back" value="student.php?id=<?= (int)$id ?>&amp;open=docgen">
    <label>מסמך<select name="tid"><?php foreach ($dgt as $t) echo '<option value="' . (int)$t['id'] . '">' . e($t['name']) . '</option>'; ?></select></label>
    <label>שנת לימודים<select name="year"><?php foreach ([$dgy - 1, $dgy, $dgy + 1] as $y) echo '<option value="' . $y . '"' . ($y === $dgy ? ' selected' : '') . '>' . e(doc_heb_year($y)) . ' (' . $y . '-' . ($y + 1) . ')</option>'; ?></select></label>
    <label>מייל לשליחה<input type="email" name="email" maxlength="150" dir="ltr" value="<?= e((string)($row['email'] ?? '')) ?>" placeholder="כתובת מייל"></label>
    <label>טלפון לוואטסאפ<select name="wa_sel"><?php if (!empty($row['f_phone'])) echo '<option value="f">אב: ' . e($row['f_phone']) . '</option>'; if (!empty($row['m_phone'])) echo '<option value="m">אם: ' . e($row['m_phone']) . '</option>'; if (!empty($row['phone'])) echo '<option value="s">תלמידה: ' . e($row['phone']) . '</option>'; ?></select></label>
    <label>או מספר אחר (ידני)<input name="wa_phone" maxlength="20" dir="ltr" inputmode="tel" placeholder="050-1234567"></label>
    <p class="bar"><button name="act" value="view" class="sec" formtarget="_blank">תצוגה</button> <button name="act" value="dl">הורדה (PDF)</button> <button name="act" value="send" class="sec" data-confirm="לשלוח את המסמך במייל?">שליחה במייל</button> <button name="act" value="wa" class="wa" formtarget="_blank" formnovalidate>שליחה בוואטסאפ</button></p>
  </form>
  <details><summary>מסמך ידני (כתיבה חופשית)</summary>
    <form method="post" action="documents.php" class="fg docf"><?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>"><input type="hidden" name="back" value="student.php?id=<?= (int)$id ?>&amp;open=docgen">
      <label>כותרת<input name="title" required maxlength="150"></label>
      <label>יישור<select name="align"><option value="r">לימין</option><option value="c">למרכז</option></select></label>
      <label>תוכן (כל שורה היא פסקה)<textarea name="body" rows="7" required></textarea></label>
      <p class="mu">פרטים אוטומטיים: <?php foreach (['{שם}', '{תז}', '{כיתה}', '{שנה_עברית}', '{תאריך}'] as $k) echo '<bdi dir="ltr"><code>' . e($k) . '</code></bdi> '; ?></p>
      <label class="chk"><input type="checkbox" name="signed" value="1" checked> חתימה וחותמת אוטומטית</label>
      <label class="chk"><input type="checkbox" name="save_tpl" value="1"> לשמור גם כתבנית לשימוש חוזר</label>
      <label>טלפון לוואטסאפ<select name="wa_sel"><?php if (!empty($row['f_phone'])) echo '<option value="f">אב: ' . e($row['f_phone']) . '</option>'; if (!empty($row['m_phone'])) echo '<option value="m">אם: ' . e($row['m_phone']) . '</option>'; if (!empty($row['phone'])) echo '<option value="s">תלמידה: ' . e($row['phone']) . '</option>'; ?></select></label>
    <label>או מספר אחר (ידני)<input name="wa_phone" maxlength="20" dir="ltr" inputmode="tel" placeholder="050-1234567"></label>
      <label>מייל לשליחה (המייל השמור בכרטיס, אפשר לשנות)<input type="email" name="email" maxlength="150" dir="ltr" value="<?= e((string)($row['email'] ?? '')) ?>" placeholder="כתובת מייל"></label>
      <p class="bar"><button name="act" value="manual_view" class="sec" formtarget="_blank" formnovalidate>תצוגה מקדימה</button> <button name="act" value="manual">יצירה ושמירה בהיסטוריה</button> <button name="act" value="manual_dl" class="sec" formnovalidate>יצירה והורדה</button> <button name="act" value="manual_send" class="sec">יצירה ושליחה במייל</button> <button name="act" value="manual_wa" class="wa" formtarget="_blank">יצירה ושליחה בוואטסאפ</button></p>
    </form>
  </details>
  <?php if ($dgh): ?><h3>היסטוריית מסמכים</h3><div class="sc"><table><tr><th>תאריך</th><th>מסמך</th><th>הופק ע"י</th><th>נשלח אל</th><th></th></tr>
    <?php foreach ($dgh as $h): ?><tr><td class="n"><?= e(doc_hist_date($h)) ?></td><td><?= e($h['name']) ?></td><td><?= e($h['created_by']) ?></td><td dir="ltr"><?= e($h['sent_to']) ?></td>
      <td><form method="post" action="documents.php" class="inl"><?= csrf_field() ?><input type="hidden" name="hid" value="<?= (int)$h['id'] ?>"><input type="hidden" name="back" value="student.php?id=<?= (int)$id ?>&amp;open=docgen">
        <button name="act" value="h_view" class="sec" formtarget="_blank">צפייה</button> <button name="act" value="h_dl" class="sec">הורדה</button>
        <input type="email" name="email" maxlength="150" dir="ltr" value="<?= e((string)($row['email'] ?? '')) ?>" aria-label="מייל לשליחה"> <button name="act" value="h_send" class="sec" data-confirm="לשלוח שוב במייל?">שליחה</button> <button name="act" value="h_wa" class="wa" formtarget="_blank" formnovalidate>וואטסאפ</button></form></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php sec_close(); endif; ?>
<?php if ($id && can_see_ids()): ?>
<?php sec_open('docs', 'מסמכים', count($sfiles) . ' קבצים', '▤'); ?>
  <?php if (can_edit() && ($rp = redact_pending_count($id)) > 0): ?><p class="aptn">יש <?= $rp ?> סריקות זהות שתאריך ההנפקה בהן עוד לא טושטש. <a class="btn sec" href="id_redact.php?student=<?= (int)$id ?>">טשטוש עכשיו</a></p><?php endif; ?>
  <?php if ($sfiles): ?>
  <div class="sc"><table>
    <tr><th>סוג</th><th>קובץ</th><th>גודל</th><th>הועלה</th><th></th></tr>
    <?php foreach ($sfiles as $f): ?>
    <tr>
      <td><?= e(FILE_KINDS[$f['kind']] ?? $f['kind']) ?><?php if (in_array($f['kind'], ID_KINDS, true) && !(int)$f['redacted']): ?> <span class="pill pending">תאריך הנפקה לא טושטש</span><?php endif; ?></td>
      <td><?= e($f['orig_name']) ?></td>
      <td><?= e(number_format($f['size'] / 1024, 0)) ?> KB</td>
      <td><?= e($f['created_at']) ?></td>
      <td>
        <a class="btn sec" href="file.php?id=<?= (int)$f['id'] ?>" target="_blank" rel="noopener">צפייה</a>
        <a class="btn sec" href="file.php?id=<?= (int)$f['id'] ?>&dl=1">הורדה</a>
        <?php if (can_edit() && in_array($f['kind'], ['id', 'spach'], true) && in_array($f['mime'], ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)): ?><button type="button" class="btn sec" data-spach="file.php?id=<?= (int)$f['id'] ?>&amp;dl=1" data-mime="<?= e($f['mime']) ?>">קריאה חוזרת</button><?php endif; ?>
        <?php if ($u['role'] === 'admin'): ?>
        <form method="post" action="file_upload.php" class="inl"><?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>"><input type="hidden" name="act" value="delete"><input type="hidden" name="fid" value="<?= (int)$f['id'] ?>"><button class="dg">מחיקה</button></form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php else: ?><p class="mu">עדיין לא הועלו מסמכים.</p><?php endif; ?>
  <?php if (can_edit()): ?>
  <form method="post" action="file_upload.php" enctype="multipart/form-data" class="mt">
    <?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>">
    <div class="bar">
      <label>סוג מסמך<select name="kind"><?php foreach (FILE_KINDS as $k => $v) echo '<option value="' . $k . '">' . e($v) . '</option>'; ?></select></label>
      <label>קבצים (JPG / PNG / PDF, עד 10MB)<input type="file" name="f[]" multiple required data-idredact="kind" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
      <button>העלאה</button>
    </div>
    <p class="mu">הקבצים נשמרים מוצפנים. כל צפייה והורדה נרשמות ביומן הפעולות.</p>
  </form>
  <?php endif; ?>
<?php sec_close(); ?>
<?php endif; ?>
<?php if ($id && can_see_ids()):
  $ll = db()->prepare('SELECT l.* FROM sibling_leads l JOIN sibling_lead_links k ON k.lead_id = l.id WHERE k.student_id = ? ORDER BY l.dob, l.id'); $ll->execute([$id]); $ll = $ll->fetchAll();
  $exIds = implode(',', array_filter(array_map(fn($k) => preg_replace('/\D/', '', (string)($row[$k] ?? '')), ['idn', 'f_id', 'm_id'])));
  $sibs = db()->prepare('SELECT id, name, idn, dob FROM student_sibs WHERE student_id = ? ORDER BY dob, id'); $sibs->execute([$id]); $sibs = $sibs->fetchAll();   // רשומות ישנות שהוזנו ידנית בעבר
  $sis = sisters_of($row);
  $inSchool = function (string $idn): int { if ($idn === '') return 0; $q = db()->prepare('SELECT id FROM students WHERE idn = ? AND archived_at IS NULL LIMIT 1'); $q->execute([$idn]); return (int)$q->fetchColumn(); };
  sec_open('leads', 'אחים ואחיות', (count($ll) + count($sibs) + count($sis)) . ' רשומות', '♥'); ?>
  <div class="spbox" data-mode="card" data-sid="<?= (int)$id ?>" data-t="<?= e(csrf_token()) ?>" data-exclude="<?= e($exIds) ?>">
  <?php if ($sis): ?><p><b>אחיות במערכת</b> (אותו תיק גבייה או טלפון הורים זהה):
    <?php foreach ($sis as $x) echo '<a class="btn sec" href="student.php?id=' . (int)$x['id'] . '">' . e($x['name']) . ' · ' . e($x['grade']) . '</a> '; ?></p><?php endif; ?>
  <?php if ($ll || $sibs): ?><div class="sc"><table>
    <tr><th>שם</th><th>ת״ז</th><th>תאריך לידה</th><th>מין</th><th>היום בכיתה</th><th></th></tr>
    <?php foreach ($sibs as $b): $bd = dob_iso((string)$b['dob']); $ins = $inSchool((string)$b['idn']); ?>
    <tr><td><?= e($b['name']) ?><?= $ins ? ' · <a href="student.php?id=' . $ins . '">לומדת אצלנו</a>' : '' ?></td><td dir="ltr"><?= e($b['idn']) ?></td><td><?= $bd ? e(date('d/m/Y', strtotime($bd))) : e($b['dob']) ?></td><td>—</td><td><?= e(lead_grade_now((string)$bd) ?: '—') ?></td>
      <td><?php if (can_edit()): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="act" value="sib_del"><input type="hidden" name="sib" value="<?= (int)$b['id'] ?>"><button class="btn sec" data-confirm="להסיר?">הסרה</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php foreach ($ll as $l): $ins = $inSchool((string)$l['idn']); ?>
    <tr><td><?= e(trim($l['first_name'] . ' ' . $l['last_name']) ?: 'שם לא נקרא') ?><?= $ins ? ' · <a href="student.php?id=' . $ins . '">לומדת אצלנו</a>' : '' ?></td><td dir="ltr"><?= e($l['idn']) ?></td><td><?= $l['dob'] ? e(date('d/m/Y', strtotime($l['dob']))) : '<span class="mu">—</span>' ?></td><td><?= e(LEAD_GENDER[$l['gender']] ?? '—') ?></td><td><?= e(lead_grade_now((string)$l['dob']) ?: '—') ?></td>
    <td><?php if (can_edit()): ?><details class="mt"><summary class="btn sec">עריכה</summary>
      <form method="post" action="leads_save.php" class="fg"><?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>"><input type="hidden" name="act" value="edit_lead"><input type="hidden" name="lead" value="<?= (int)$l['id'] ?>">
        <label>שם פרטי<input name="fn" maxlength="60" value="<?= e($l['first_name']) ?>"></label><label>שם משפחה<input name="ln" maxlength="60" value="<?= e($l['last_name']) ?>"></label>
        <label>תאריך לידה<input type="date" name="dob" dir="ltr" value="<?= e((string)$l['dob']) ?>"></label>
        <label>מין<select name="g"><option value="">—</option><?php foreach (LEAD_GENDER as $gk => $gv) echo '<option value="' . $gk . '"' . ($l['gender'] === $gk ? ' selected' : '') . '>' . e($gv) . '</option>'; ?></select></label>
        <div class="acts"><button class="btn">עדכון</button></div></form></details>
      <form method="post" action="leads_save.php" class="inl"><?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>"><input type="hidden" name="act" value="unlink"><input type="hidden" name="lead" value="<?= (int)$l['id'] ?>"><button class="btn sec">הסרה</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php else: ?><p class="mu">עדיין לא נוספו אחים ואחיות. הקריאה מתבצעת אוטומטית עם העלאת קובץ ספח או תעודת זהות בקטע "מסמכים", או בהקלדה ידנית.</p><?php endif; ?>
  <p class="spstat" aria-live="polite"></p>
  <?php if (can_edit()): ?>
  <button type="button" class="btn sec" data-spopen>＋ הוספה ידנית</button>
  <form method="post" action="leads_save.php" class="spman" data-spform hidden>
    <?= csrf_field() ?><input type="hidden" name="student_id" value="<?= (int)$id ?>"><input type="hidden" name="src" value="manual"><input type="hidden" name="sp_src" value="manual">
    <div class="sprows"></div>
    <div class="acts"><button type="button" class="btn sec" data-spadd>＋ שורה נוספת</button><button class="btn">שמירה למאגר</button></div>
  </form>
  <?php endif; ?>
  </div>
<?php sec_close(); ?>
<?php endif; ?>
<?php if ($id && in_array($u['role'], ['admin', 'secretary'], true) && empty($row['archived_at'])): ?>
<form method="post" class="card arch">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="act" value="archive"><input type="hidden" name="back" value="<?= e((string)($_GET['back'] ?? '')) ?>">
  <h2>העברה לארכיון</h2>
  <p class="mu">התלמידה תוסר מהרשימות, אבל כל הרשומות המקושרות (חיובים, תשלומים, הערות ומסמכים) נשמרות. <?= $isAdmin ? 'אפשר להחזיר אותה מדף הארכיון.' : 'החזרה מהארכיון נעשית על ידי מנהל המערכת.' ?></p>
  <label><input type="checkbox" name="ok" value="1"> אני מאשרת להעביר את התלמידה לארכיון</label>
  <p><button class="dg" disabled>העברה לארכיון</button></p>
</form>
<?php endif;
page_foot();
