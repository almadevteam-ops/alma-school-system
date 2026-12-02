<?php
declare(strict_types=1);
// מרכז דוחות: קטלוג דוחות לכל תחום באתר, והבנת בקשה בטקסט חופשי (לפי כללים, בלי מודל חיצוני: נתוני התלמידות לא יוצאים מהשרת).
// כל דוח מחזיר [כותרות, שורות, הערת סיכום]. פרמטרים מגיעים מטופס/כתובת ועוברים ניקוי לפני שימוש.

const RPT_GRADES = ['ז', 'ח', 'ט', 'י', 'יא', 'יב'];

/** קטלוג הדוחות. title/desc לתצוגה, roles = מי רשאי, params = שדות הטופס (סוג: sel / num / months / text / bool). */
function reports_catalog(): array {
  $methods = ['' => 'הכול'] + PAY_METHODS;
  $monthsP = ['k' => 'm', 'type' => 'months', 'label' => 'חודשים (ללא סימון = כל השנה)'];
  $gradeP = ['k' => 'grade', 'type' => 'sel', 'label' => 'שכבה', 'opts' => ['' => 'כל השכבות'] + array_combine(RPT_GRADES, RPT_GRADES)];
  return [
    'unpaid' => ['group' => 'גבייה', 'title' => 'מי בפיגור (לא שילם עד היום)', 'desc' => 'תיקים שיש להם חוב על חודשים שכבר הגיע זמנם, עם טלפוני ההורים.', 'roles' => COLLECTION_ROLES, 'params' => [
      ['k' => 'min', 'type' => 'num', 'label' => 'פיגור מעל (₪)'], ['k' => 'behind', 'type' => 'num', 'label' => 'חודשי פיגור לפחות'],
      ['k' => 'method', 'type' => 'sel', 'label' => 'צורת תשלום', 'opts' => $methods]]],
    'status' => ['group' => 'גבייה', 'title' => 'מצב תשלום לפי חודשים (מי שילם ומי לא)', 'desc' => 'בחירה של מי שילם הכול, חלקית, לא שילם כלל, או עוד לא הגיע זמנו, בחודשים שבוחרים.', 'roles' => COLLECTION_ROLES, 'params' => [
      ['k' => 'cls', 'type' => 'sel', 'label' => 'מצב', 'opts' => ['none' => 'לא שילמו כלל', 'part' => 'שילמו חלקית', 'paid' => 'שילמו הכול', 'fut' => 'עוד לא הגיע זמנם', 'all' => 'כל המצבים']],
      $monthsP, ['k' => 'method', 'type' => 'sel', 'label' => 'צורת תשלום', 'opts' => $methods]]],
    'debt' => ['group' => 'גבייה', 'title' => 'יתרות: חוב וזכות', 'desc' => 'חוב נוכחי (עד החודש הנוכחי) או זכות של תשלום מראש, לכל תיק.', 'roles' => COLLECTION_ROLES, 'params' => [
      ['k' => 'kind', 'type' => 'sel', 'label' => 'סוג', 'opts' => ['debt' => 'חוב', 'credit' => 'זכות (שולם מראש)']], ['k' => 'min', 'type' => 'num', 'label' => 'סכום מעל (₪)']]],
    'months' => ['group' => 'גבייה', 'title' => 'סיכום לפי חודש', 'desc' => 'לכל חודש: כמה תיקים, צפוי, נגבה, חסר ואחוז גבייה.', 'roles' => COLLECTION_ROLES, 'params' => []],
    'methods' => ['group' => 'גבייה', 'title' => 'גבייה לפי צורת תשלום', 'desc' => 'הוראת קבע, אשראי, צ׳קים ועוד: כמה תיקים, צפוי, נגבה וחסר.', 'roles' => COLLECTION_ROLES, 'params' => []],
    'charges' => ['group' => 'גבייה', 'title' => 'חיובים חד-פעמיים', 'desc' => 'ספרי לימוד, סיור, חוגים: מי חויבה, כמה שילמה וכמה חסר.', 'roles' => COLLECTION_ROLES, 'params' => [
      ['k' => 'label', 'type' => 'text', 'label' => 'שם החיוב מכיל'], ['k' => 'only', 'type' => 'sel', 'label' => 'הצגה', 'opts' => ['unpaid' => 'רק מה שחסר', 'all' => 'הכול']]]],
    'students' => ['group' => 'תלמידות', 'title' => 'רשימת תלמידות', 'desc' => 'לפי שכבה, סטטוס ועיר, עם פרטי קשר לבחירה.', 'roles' => ['admin', 'secretary', 'finance'], 'params' => [
      $gradeP, ['k' => 'status', 'type' => 'sel', 'label' => 'סטטוס', 'opts' => ['active' => 'פעילות', 'left' => 'עזבו', 'all' => 'הכול']],
      ['k' => 'city', 'type' => 'text', 'label' => 'עיר מכילה'], ['k' => 'contacts', 'type' => 'bool', 'label' => 'כולל פרטי הורים'], ['k' => 'ids', 'type' => 'bool', 'label' => 'כולל ת.ז (למורשים בלבד)']]],
    'missing' => ['group' => 'תלמידות', 'title' => 'תלמידות שחסר להן פרט', 'desc' => 'בדיקת איכות נתונים: חסר טלפון הורים, מייל, כתובת או ת.ז.', 'roles' => ['admin', 'secretary'], 'params' => [
      ['k' => 'field', 'type' => 'sel', 'label' => 'חסר', 'opts' => ['phone' => 'טלפון הורים', 'mail' => 'מייל', 'addr' => 'כתובת', 'idn' => 'ת.ז']], $gradeP]],
    'discount' => ['group' => 'תלמידות', 'title' => 'תלמידות עם הנחה', 'desc' => 'הנחות לפי סטטוס אישור וסכום.', 'roles' => ['admin', 'secretary', 'finance'], 'params' => [
      ['k' => 'dstatus', 'type' => 'sel', 'label' => 'סטטוס הנחה', 'opts' => ['' => 'הכול', 'approved' => 'מאושרות', 'pending' => 'ממתינות לאישור']]]],
    'pending' => ['group' => 'תלמידות', 'title' => 'נרשמות הממתינות לאישור', 'desc' => 'הרשמות חדשות שעוד לא אושרו.', 'roles' => ['admin', 'secretary'], 'params' => []],
    'bud_cat' => ['group' => 'תקציב', 'title' => 'הוצאות והכנסות לפי קטגוריה', 'desc' => 'סיכום תנועות הבנק לפי קטגוריה בטווח תאריכים.', 'roles' => ['admin'], 'params' => [
      ['k' => 'from', 'type' => 'date', 'label' => 'מתאריך'], ['k' => 'to', 'type' => 'date', 'label' => 'עד תאריך']]],
    'bud_supplier' => ['group' => 'תקציב', 'title' => 'הוצאות לפי ספק', 'desc' => 'כמה שולם לכל ספק בטווח תאריכים.', 'roles' => ['admin'], 'params' => [
      ['k' => 'from', 'type' => 'date', 'label' => 'מתאריך'], ['k' => 'to', 'type' => 'date', 'label' => 'עד תאריך'], ['k' => 'name', 'type' => 'text', 'label' => 'שם ספק מכיל']]],
    'bud_nodocs' => ['group' => 'תקציב', 'title' => 'הוצאות בלי חשבונית או קבלה', 'desc' => 'תנועות שחסר להן מסמך.', 'roles' => ['admin'], 'params' => [
      ['k' => 'doc', 'type' => 'sel', 'label' => 'חסר', 'opts' => ['inv' => 'חשבונית', 'rcp' => 'קבלה', 'any' => 'חשבונית או קבלה']], ['k' => 'from', 'type' => 'date', 'label' => 'מתאריך'], ['k' => 'to', 'type' => 'date', 'label' => 'עד תאריך']]],
    'bud_payables' => ['group' => 'תקציב', 'title' => 'חשבוניות פתוחות לתשלום', 'desc' => 'ספקים שעוד לא שולמו, עם תאריך פירעון. פרטי בנק לא נכללים בדוח.', 'roles' => ['admin'], 'params' => [
      ['k' => 'overdue', 'type' => 'bool', 'label' => 'רק באיחור (עבר מועד הפירעון)']]],
  ];
}
function reports_allowed(string $role): array { return array_filter(reports_catalog(), fn($r) => in_array($role, $r['roles'], true)); }

/** ניקוי פרמטרים לפי המפרט של הדוח: ערכים לא חוקיים נופלים לברירת מחדל. */
function reports_clean(string $id, array $in): array {
  $out = [];
  foreach (reports_catalog()[$id]['params'] ?? [] as $p) {
    $v = $in[$p['k']] ?? null;
    $out[$p['k']] = match ($p['type']) {
      'sel' => (is_string($v) && isset($p['opts'][$v])) ? $v : (string)array_key_first($p['opts']),
      'num' => is_scalar($v) ? max(0.0, (float)str_replace(',', '', (string)$v)) : 0.0,
      'bool' => !empty($v),
      'text' => is_string($v) ? mb_substr(trim($v), 0, 80) : '',
      'date' => (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false) ? $v : '',
      'months' => array_values(array_unique(array_filter(array_map('intval', (array)$v), fn($x) => $x >= 1 && $x <= 12))),
      default => null,
    };
  }
  return $out;
}

function rpt_sum(array $rows, int $col): float { $s = 0.0; foreach ($rows as $r) $s += (float)$r[$col]; return round($s, 2); }

/** נתוני גבייה משותפים: כל התיקים שיש בהם תלמידה פעילה. */
function rpt_families(): array {
  $F = db()->query("SELECT f.id, f.name, f.method, f.collect_day, f.payer_kind, p.name pname, (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ' / ') FROM students s WHERE s.family_id = f.id AND s.archived_at IS NULL) names
    FROM families f LEFT JOIN payers p ON p.id = f.payer_id ORDER BY f.name")->fetchAll();
  $F = array_values(array_filter($F, fn($f) => $f['names'] !== null));
  $ids = array_map(fn($f) => (int)$f['id'], $F);
  return [$F, collection_data($ids), family_contacts($ids)];
}
function rpt_phones(array $ct): array { $a = []; foreach (['f', 'm'] as $k) if (isset($ct[$k])) $a[] = trim(($ct[$k][0] ?? '') . ' ' . ($ct[$k][1] ?? '')) . ' ' . fmt_phone((string)($ct[$k][2] ?? '')); return $a; }

function reports_run(string $id, array $p, array $u): array {
  $cat = reports_catalog(); if (!isset($cat[$id]) || !in_array($u['role'], $cat[$id]['roles'], true)) throw new RuntimeException('אין הרשאה לדוח הזה.');
  $pdo = db(); $cur = school_month_now();
  switch ($id) {
    case 'unpaid': {
      [$F, $D, $C] = rpt_families(); $rows = [];
      foreach ($F as $f) { $d = $D[(int)$f['id']] ?? null; if (!$d) continue; if ($p['method'] !== '' && $f['method'] !== $p['method']) continue;
        $a = collection_arrears($d, $f['collect_day']); if ($a['late'] <= 0.004 || $a['late'] <= $p['min'] || $a['behind'] < $p['behind']) continue;
        $ph = rpt_phones($C[(int)$f['id']] ?? []);
        $rows[] = [$f['name'], $f['names'], (int)$a['behind'], round($a['late'], 2), round($d['balance'], 2), method_label((string)$f['method']), $ph[0] ?? '', $ph[1] ?? '']; }
      usort($rows, fn($x, $y) => $y[3] <=> $x[3]);
      return [['משפחה', 'תלמידות', 'חודשי פיגור', 'פיגור (₪)', 'יתרה (₪)', 'צורת תשלום', 'הורה 1', 'הורה 2'], $rows, count($rows) . ' תיקים בפיגור · סה״כ ' . money(rpt_sum($rows, 3))];
    }
    case 'status': {
      [$F, $D, $C] = rpt_families(); $pick = $p['m'] ?: range(1, 12); $rows = [];
      foreach ($F as $f) { $d = $D[(int)$f['id']] ?? null; if (!$d) continue; if ($p['method'] !== '' && $f['method'] !== $p['method']) continue;
        $c = collection_class($d, $pick); if ($c === null || ($p['cls'] !== 'all' && $c !== $p['cls'])) continue;
        $ex = 0.0; $co = 0.0; foreach ($d['status'] as $m => $st) { if ($st === 'na' || !in_array($m, $pick, true)) continue; $e = (float)($d['mo'][$m] ?? $d['monthly']); $ex += $e; $co += min((float)$d['cov'][$m], $e); }
        $ph = rpt_phones($C[(int)$f['id']] ?? []);
        $rows[] = [$f['name'], $f['names'], COLLECTION_CLASSES[$c], round($ex, 2), round($co, 2), round(max(0, $ex - $co), 2), method_label((string)$f['method']), $ph[0] ?? '', $ph[1] ?? '']; }
      $ml = count($pick) === 12 ? 'כל השנה' : implode(', ', array_map(fn($x) => SCHOOL_MONTHS[$x], $pick));
      return [['משפחה', 'תלמידות', 'מצב', 'צפוי (₪)', 'שולם (₪)', 'חסר (₪)', 'צורת תשלום', 'הורה 1', 'הורה 2'], $rows, count($rows) . ' תיקים · חודשים: ' . $ml . ' · חסר ' . money(rpt_sum($rows, 5))];
    }
    case 'debt': {
      [$F, $D, $C] = rpt_families(); $rows = [];
      foreach ($F as $f) { $d = $D[(int)$f['id']] ?? null; if (!$d) continue; $b = (float)$d['balance'];
        if ($p['kind'] === 'debt' ? ($b <= 0.004 || $b <= $p['min']) : ($b >= -0.004 || -$b <= $p['min'])) continue;
        $ph = rpt_phones($C[(int)$f['id']] ?? []); $rows[] = [$f['name'], $f['names'], round(abs($b), 2), method_label((string)$f['method']), $ph[0] ?? '', $ph[1] ?? '']; }
      usort($rows, fn($x, $y) => $y[2] <=> $x[2]);
      return [['משפחה', 'תלמידות', $p['kind'] === 'debt' ? 'חוב (₪)' : 'זכות (₪)', 'צורת תשלום', 'הורה 1', 'הורה 2'], $rows, count($rows) . ' תיקים · סה״כ ' . money(rpt_sum($rows, 2))];
    }
    case 'months': {
      [$F, $D] = rpt_families(); $S = []; foreach (SCHOOL_MONTHS as $m => $n) $S[$m] = ['n' => 0, 'ex' => 0.0, 'co' => 0.0];
      foreach ($D as $d) foreach ($d['status'] as $m => $st) { if ($st === 'na') continue; $e = (float)($d['mo'][$m] ?? $d['monthly']); $S[$m]['n']++; $S[$m]['ex'] += $e; $S[$m]['co'] += min((float)$d['cov'][$m], $e); }
      $rows = []; foreach ($S as $m => $x) $rows[] = [SCHOOL_MONTHS[$m] . ($m === $cur ? ' (נוכחי)' : ''), $x['n'], round($x['ex'], 2), round($x['co'], 2), round(max(0, $x['ex'] - $x['co']), 2), $x['ex'] > 0 ? round($x['co'] / $x['ex'] * 100) . '%' : ''];
      return [['חודש', 'תיקים', 'צפוי (₪)', 'נגבה (₪)', 'חסר (₪)', 'אחוז גבייה'], $rows, 'צפוי ' . money(rpt_sum($rows, 2)) . ' · נגבה ' . money(rpt_sum($rows, 3))];
    }
    case 'methods': {
      [$F, $D] = rpt_families(); $S = [];
      foreach ($F as $f) { $d = $D[(int)$f['id']] ?? null; if (!$d) continue; $k = method_label((string)$f['method']) ?: 'לא הוגדר'; $S[$k] ??= ['n' => 0, 'ex' => 0.0, 'co' => 0.0]; $S[$k]['n']++;
        foreach ($d['status'] as $m => $st) { if ($st === 'na') continue; $e = (float)($d['mo'][$m] ?? $d['monthly']); $S[$k]['ex'] += $e; $S[$k]['co'] += min((float)$d['cov'][$m], $e); } }
      $rows = []; foreach ($S as $k => $x) $rows[] = [$k, $x['n'], round($x['ex'], 2), round($x['co'], 2), round(max(0, $x['ex'] - $x['co']), 2)];
      return [['צורת תשלום', 'תיקים', 'צפוי (₪)', 'נגבה (₪)', 'חסר (₪)'], $rows, ''];
    }
    case 'charges': {
      $R = $pdo->query("SELECT f.name fam, c.label, c.amount, c.disc_amt, COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.charge_id = c.id AND p.voided_at IS NULL), 0) paid FROM charges c JOIN families f ON f.id = c.family_id WHERE c.voided_at IS NULL AND c.mark <> 'n' ORDER BY c.label, f.name")->fetchAll(); $rows = [];
      foreach ($R as $r) { $net = round((float)$r['amount'] - (float)$r['disc_amt'], 2); $lack = round(max(0, $net - (float)$r['paid']), 2);
        if ($p['label'] !== '' && mb_stripos((string)$r['label'], $p['label']) === false) continue; if ($p['only'] === 'unpaid' && $lack <= 0.004) continue;
        $rows[] = [$r['fam'], $r['label'], $net, round((float)$r['paid'], 2), $lack]; }
      return [['תיק', 'חיוב', 'נטו (₪)', 'שולם (₪)', 'חסר (₪)'], $rows, count($rows) . ' שורות · חסר ' . money(rpt_sum($rows, 4))];
    }
    case 'students': {
      $ids = can_see_ids() && $p['ids']; $w = ['archived_at IS NULL', "status <> 'pending'"]; $a = [];
      if ($p['grade'] !== '') { $w[] = 'grade = ?'; $a[] = $p['grade']; } if ($p['status'] !== 'all') { $w[] = 'status = ?'; $a[] = $p['status']; } if ($p['city'] !== '') { $w[] = 'city LIKE ?'; $a[] = '%' . $p['city'] . '%'; }
      $st = $pdo->prepare('SELECT * FROM students WHERE ' . implode(' AND ', $w) . " ORDER BY FIELD(grade,'ז','ח','ט','י','יא','יב'), cls, name"); $st->execute($a); $rows = [];
      $head = ['שם', 'כיתה', 'סטטוס', 'עיר']; if ($ids) array_push($head, 'ת.ז'); if ($p['contacts']) array_push($head, 'שם אב', 'טלפון אב', 'שם אם', 'טלפון אם');
      foreach ($st->fetchAll() as $s) { $r = [$s['name'], class_label((string)$s['grade'], (string)$s['cls']), $s['status'] === 'left' ? 'עזבה' : 'פעילה', $s['city']]; if ($ids) $r[] = $s['idn'];
        if ($p['contacts']) array_push($r, $s['f_name'], fmt_phone((string)$s['f_phone']), $s['m_name'], fmt_phone((string)$s['m_phone'])); $rows[] = $r; }
      return [$head, $rows, count($rows) . ' תלמידות'];
    }
    case 'missing': {
      $col = ['phone' => "(f_phone = '' AND m_phone = '')", 'mail' => "email = ''", 'addr' => "(addr = '' OR city = '')", 'idn' => "idn = ''"][$p['field']];
      $w = "archived_at IS NULL AND status = 'active' AND $col"; $a = []; if ($p['grade'] !== '') { $w .= ' AND grade = ?'; $a[] = $p['grade']; }
      $st = $pdo->prepare("SELECT name, grade, cls, f_name, m_name, f_phone, m_phone FROM students WHERE $w ORDER BY FIELD(grade,'ז','ח','ט','י','יא','יב'), cls, name"); $st->execute($a); $rows = [];
      foreach ($st->fetchAll() as $s) $rows[] = [$s['name'], class_label((string)$s['grade'], (string)$s['cls']), $s['f_name'], $s['m_name']];
      return [['שם', 'כיתה', 'שם אב', 'שם אם'], $rows, count($rows) . ' תלמידות'];
    }
    case 'discount': {
      $w = 'archived_at IS NULL AND disc_on = 1'; $a = []; if ($p['dstatus'] !== '') { $w .= ' AND disc_status = ?'; $a[] = $p['dstatus']; }
      $st = $pdo->prepare("SELECT name, grade, cls, disc_amt, disc_status FROM students WHERE $w ORDER BY name"); $st->execute($a); $rows = [];
      foreach ($st->fetchAll() as $s) $rows[] = [$s['name'], class_label((string)$s['grade'], (string)$s['cls']), (float)$s['disc_amt'], $s['disc_status'] === 'approved' ? 'מאושרת' : 'ממתינה'];
      return [['שם', 'כיתה', 'הנחה (₪)', 'סטטוס'], $rows, count($rows) . ' תלמידות · סה״כ ' . money(rpt_sum($rows, 2))];
    }
    case 'pending': {
      $rows = []; foreach ($pdo->query("SELECT name, grade, f_name, f_phone, m_name, m_phone, created_at FROM students WHERE status = 'pending' AND archived_at IS NULL ORDER BY created_at DESC")->fetchAll() as $s)
        $rows[] = [$s['name'], $s['grade'], $s['f_name'], fmt_phone((string)$s['f_phone']), $s['m_name'], fmt_phone((string)$s['m_phone']), substr((string)$s['created_at'], 0, 10)];
      return [['שם', 'שכבה', 'שם אב', 'טלפון אב', 'שם אם', 'טלפון אם', 'נרשמה'], $rows, count($rows) . ' הרשמות'];
    }
    case 'bud_cat': case 'bud_supplier': case 'bud_nodocs': {
      $w = ['1=1']; $a = []; if ($p['from'] !== '') { $w[] = 'tx_date >= ?'; $a[] = $p['from']; } if ($p['to'] !== '') { $w[] = 'tx_date <= ?'; $a[] = $p['to']; }
      if ($id === 'bud_cat') {
        $st = $pdo->prepare("SELECT COALESCE(NULLIF(category,''),'ללא שיוך') k, COUNT(*) n, SUM(CASE WHEN is_income=0 THEN amount ELSE 0 END) ex, SUM(CASE WHEN is_income=1 THEN amount ELSE 0 END) inc FROM budget_tx WHERE " . implode(' AND ', $w) . ' GROUP BY k ORDER BY ex DESC'); $st->execute($a);
        $rows = []; foreach ($st->fetchAll() as $r) $rows[] = [$r['k'], (int)$r['n'], round((float)$r['ex'], 2), round((float)$r['inc'], 2)];
        return [['קטגוריה', 'תנועות', 'הוצאות (₪)', 'הכנסות (₪)'], $rows, 'הוצאות ' . money(rpt_sum($rows, 2)) . ' · הכנסות ' . money(rpt_sum($rows, 3))];
      }
      if ($id === 'bud_supplier') {
        $w[] = 'is_income = 0'; if ($p['name'] !== '') { $w[] = 'name LIKE ?'; $a[] = '%' . $p['name'] . '%'; }
        $st = $pdo->prepare('SELECT name, COUNT(*) n, SUM(amount) s FROM budget_tx WHERE ' . implode(' AND ', $w) . ' GROUP BY name ORDER BY s DESC'); $st->execute($a);
        $rows = []; foreach ($st->fetchAll() as $r) $rows[] = [$r['name'], (int)$r['n'], round((float)$r['s'], 2)];
        return [['ספק', 'תנועות', 'סה״כ (₪)'], $rows, count($rows) . ' ספקים · ' . money(rpt_sum($rows, 2))];
      }
      $w[] = 'is_income = 0'; $w[] = 'doc_na = 0'; $w[] = ['inv' => 'has_invoice = 0', 'rcp' => 'has_receipt = 0', 'any' => '(has_invoice = 0 OR has_receipt = 0)'][$p['doc']];
      $st = $pdo->prepare('SELECT tx_date, name, descr, amount, has_invoice, has_receipt FROM budget_tx WHERE ' . implode(' AND ', $w) . ' ORDER BY tx_date DESC LIMIT 5000'); $st->execute($a);
      $rows = []; foreach ($st->fetchAll() as $r) $rows[] = [$r['tx_date'], $r['name'], $r['descr'], round((float)$r['amount'], 2), $r['has_invoice'] ? 'יש' : 'חסרה', $r['has_receipt'] ? 'יש' : 'חסרה'];
      return [['תאריך', 'שם', 'תיאור', 'סכום (₪)', 'חשבונית', 'קבלה'], $rows, count($rows) . ' תנועות · ' . money(rpt_sum($rows, 3))];
    }
    case 'bud_payables': {
      $w = "status = 'open'"; if ($p['overdue']) $w .= ' AND due_date IS NOT NULL AND due_date < CURDATE()';
      $rows = []; foreach ($pdo->query("SELECT supplier, ref, inv_date, due_date, total, paid_amount FROM budget_payables WHERE $w ORDER BY COALESCE(due_date, inv_date)")->fetchAll() as $r)
        $rows[] = [$r['supplier'], $r['ref'], $r['inv_date'], $r['due_date'], round((float)$r['total'], 2), round((float)$r['total'] - (float)$r['paid_amount'], 2)];
      return [['ספק', 'אסמכתה', 'תאריך חשבונית', 'פירעון', 'סכום (₪)', 'נותר (₪)'], $rows, count($rows) . ' חשבוניות · נותר ' . money(rpt_sum($rows, 5))];
    }
  }
  throw new RuntimeException('דוח לא מוכר.');
}

/** כותרת הדוח כפי שמוצגת: שם + תיאור הסינון שנבחר. */
function reports_filter_text(string $id, array $p): string {
  $o = [];
  foreach (reports_catalog()[$id]['params'] as $d) { $v = $p[$d['k']] ?? null;
    if ($d['type'] === 'sel' && $v !== '' && $v !== null && !in_array($v, ['all'], true) && $v !== array_key_first($d['opts'])) $o[] = $d['label'] . ': ' . $d['opts'][$v];
    elseif ($d['type'] === 'sel' && $v === array_key_first($d['opts']) && in_array($d['k'], ['cls', 'kind', 'doc', 'field', 'only'], true)) $o[] = $d['label'] . ': ' . $d['opts'][$v];
    elseif (in_array($d['type'], ['num', 'text', 'date'], true) && $v) $o[] = $d['label'] . ': ' . $v;
    elseif ($d['type'] === 'bool' && $v) $o[] = $d['label'];
    elseif ($d['type'] === 'months' && $v) $o[] = 'חודשים: ' . implode(', ', array_map(fn($x) => SCHOOL_MONTHS[$x], $v)); }
  return implode(' · ', $o);
}

/** הבנת בקשה בטקסט חופשי. מחזיר ['id', 'params', 'why'] או null. הבנה לפי מילות מפתח בעברית; אינה מודל שפה. */
function reports_interpret(string $text, array $allowed): ?array {
  $nz = fn(string $x) => strtr($x, ['ך' => 'כ', 'ם' => 'מ', 'ן' => 'נ', 'ף' => 'פ', 'ץ' => 'צ']);   // אותיות סופיות מאוחדות, כדי ש"שילם" ו"שילמו" ייתפסו באותה מילת מפתח
  $t = ' ' . $nz(mb_strtolower(preg_replace('/[\"׳״\'’,.;:!?()\-]+/u', ' ', $text))) . ' '; $t = preg_replace('/\s+/u', ' ', $t);
  $has = fn(string ...$w) => (bool)array_filter($w, fn($x) => mb_strpos($t, $nz($x)) !== false);
  $neg = $has(' לא שילמ', ' לא משלמ', ' לא שולמ', ' טרם שילמ', ' חייבות', ' חייב ', ' חוב', 'בפיגור', 'פיגור', 'לא עדכנ', 'לא הסדיר'); $pos = !$neg && $has(' שילמ', ' שולמ', 'משלמות', ' סגרו', 'שילמה');
  $params = []; $why = []; $id = null;
  // חודשים: שמות חודשים ("ספטמבר", "אוקטובר עד דצמבר")
  $mn = []; foreach (SCHOOL_MONTHS as $m => $n) { $stem = $nz(mb_substr($n, 0, 4)); if (mb_strpos($t, ' ' . $stem) !== false || mb_strpos($t, ' ב' . $stem) !== false || mb_strpos($t, ' ל' . $stem) !== false || mb_strpos($t, ' מ' . $stem) !== false) $mn[$m] = mb_strpos($t, $stem); }
  $monthsSel = []; if ($mn) { asort($mn); $k = array_keys($mn); if (count($k) === 2 && $has(' עד ', ' – ')) $monthsSel = range(min($k), max($k)); else $monthsSel = $k; }
  if ($has('חודש האחרון', 'חודש שעבר')) $monthsSel = [max(1, school_month_now() - 1)];
  if ($has('החודש הנוכחי', 'החודש ')) { if (!$monthsSel && $has('החודש הנוכחי')) $monthsSel = [school_month_now()]; }
  // סכום ("מעל 500")
  $min = 0.0; if (preg_match('/(?:מעל|יותר מ|גבוה מ|לפחות)\s*(\d[\d,]*)/u', $t, $m1)) $min = (float)str_replace(',', '', $m1[1]);
  $behind = 0; if (preg_match('/(\d+)\s*חודשי?[מם]?\s*(?:פיגור|ומעלה|לפחות)/u', $t, $m2) || preg_match('/פיגור\s*(?:של)?\s*(\d+)\s*חודש/u', $t, $m2)) $behind = (int)$m2[1];
  // צורת תשלום
  $method = '';
  $mt = ['hok_bank' => ['הוראת קבע', 'הוק בנק', ' בנק '], 'hok_card' => ['אשראי', 'נדרים'], 'check' => [' צ ק', 'צקים', ' צק ', 'שיק'], 'cash' => ['מזומן'], 'transfer' => ['העברה בנקאית', 'העברה ']];
  foreach ($mt as $k => $ws) if (isset(PAY_METHODS[$k]) && $has(...$ws)) { $method = $k; break; }
  $gradeP = ''; if (preg_match('/(?:כיתה|כיתות|שכבה|שכבת)\s*(יב|יא|ז|ח|ט|י)(?![א-ת])/u', $t, $g)) $gradeP = $g[1];
  $a = fn(string $i) => isset($allowed[$i]);
  if ($a('bud_nodocs') && $has('בלי חשבונית', 'ללא חשבונית', 'חסרה חשבונית', 'חסרות חשבוניות', 'בלי קבלה', 'ללא קבלה', 'חסרות קבלות')) {
    $id = 'bud_nodocs'; $params['doc'] = $has('חשבונית') && !$has('קבלה') ? 'inv' : (!$has('חשבונית') && $has('קבלה') ? 'rcp' : 'any'); $why[] = 'הוצאות שחסר להן מסמך';
  } elseif ($a('bud_payables') && $has('חשבוניות פתוחות', 'לתשלום', 'ספקים שלא שולמו', 'חשבוניות שלא שולמו', 'חובות לספקים', 'ספקים פתוחים')) { $id = 'bud_payables'; $params['overdue'] = $has('באיחור', 'עבר מועד', 'פגי תוקף'); $why[] = 'חשבוניות פתוחות לתשלום'; }
  elseif ($a('bud_supplier') && $has('לפי ספק', 'כל ספק', 'הוצאות לספק', 'ספקים')) { $id = 'bud_supplier'; $why[] = 'הוצאות לפי ספק'; }
  elseif ($a('bud_cat') && $has('לפי קטגוריה', 'קטגוריות', 'הוצאות', 'הכנסות', 'תקציב')) { $id = 'bud_cat'; $why[] = 'הוצאות והכנסות לפי קטגוריה'; }
  elseif ($a('missing') && $has('חסר', 'חסרים', 'בלי טלפון', 'ללא טלפון', 'בלי מייל', 'ללא מייל', 'בלי כתובת', 'בלי תעודת', 'בלי ת ז', 'ללא ת ז')) {
    $id = 'missing'; $params['field'] = $has('טלפון', 'נייד') ? 'phone' : ($has('מייל', 'אימייל', 'דואר') ? 'mail' : ($has('כתובת', 'עיר') ? 'addr' : ($has('ת ז', 'תעודת זהות', 'זהות') ? 'idn' : 'phone'))); if ($gradeP) $params['grade'] = $gradeP; $why[] = 'תלמידות שחסר להן פרט';
  } elseif ($a('discount') && $has('הנחה', 'הנחות')) { $id = 'discount'; $params['dstatus'] = $has('ממתינ') ? 'pending' : ($has('מאושר') ? 'approved' : ''); $why[] = 'תלמידות עם הנחה'; }
  elseif ($a('pending') && $has('נרשמות', 'הרשמות', 'נרשמה', 'רשומות חדשות')) { $id = 'pending'; $why[] = 'הרשמות ממתינות'; }
  elseif ($a('charges') && $has('ספרי לימוד', 'חיוב חד', 'חד פעמי', 'סיור', 'חוג', 'חיובים')) { $id = 'charges'; $params['only'] = $pos ? 'all' : 'unpaid'; if ($has('ספרי לימוד')) $params['label'] = 'ספרי'; elseif ($has('סיור')) $params['label'] = 'סיור'; elseif ($has('חוג')) $params['label'] = 'חוג'; $why[] = 'חיובים חד-פעמיים'; }
  elseif ($a('months') && $has('לפי חודש', 'כל חודש', 'סיכום חודשי', 'אחוז גבייה')) { $id = 'months'; $why[] = 'סיכום לפי חודש'; }
  elseif ($a('methods') && $has('לפי צורת תשלום', 'לפי אמצעי', 'צורות תשלום') ) { $id = 'methods'; $why[] = 'גבייה לפי צורת תשלום'; }
  elseif ($a('debt') && $has('זכות', 'שילמו מראש', 'שילמה מראש', 'תשלום מראש', 'יתרת זכות')) { $id = 'debt'; $params['kind'] = 'credit'; $params['min'] = $min; $why[] = 'תיקים עם זכות'; }
  elseif ($a('status') && ($pos || $has('חלקית', 'לא שילמו כלל', 'לא שילמה כלל', 'עוד לא הגיע', 'מי שילם', 'מי לא שילם')) && ($monthsSel || $pos || $has('חלקית', 'כלל', 'עוד לא הגיע', 'מי שילם'))) {
    $id = 'status'; $params['cls'] = $has('חלקית') ? 'part' : ($has('כלל') ? 'none' : ($has('עוד לא הגיע') ? 'fut' : ($pos ? 'paid' : 'none'))); if ($has('מי שילם ומי לא', 'מי שילם')) $params['cls'] = $has('ומי לא') ? 'all' : $params['cls'];
    if ($monthsSel) $params['m'] = $monthsSel; if ($method) $params['method'] = $method; $why[] = 'מצב תשלום: ' . (COLLECTION_CLASSES[$params['cls']] ?? 'כל המצבים');
  } elseif ($a('unpaid') && $neg) {
    $id = 'unpaid'; if ($monthsSel && $a('status')) { $id = 'status'; $params = ['cls' => 'none', 'm' => $monthsSel]; $why[] = 'לא שילמו בחודשים שנבחרו'; } else { $params['min'] = $min; $params['behind'] = $behind; $why[] = 'תיקים בפיגור נכון להיום'; }
    if ($method) $params['method'] = $method;
  } elseif ($a('students') && $has('תלמידות', 'כיתה', 'כיתות', 'שכבה', 'רשימה', 'עזבו', 'עזבה')) {
    $id = 'students'; if ($gradeP) $params['grade'] = $gradeP; $params['status'] = $has('עזבו', 'עזבה') ? 'left' : 'active'; $params['contacts'] = $has('טלפון', 'הורים', 'אבא', 'אמא', 'קשר') ? '1' : ''; $params['ids'] = $has('ת ז', 'תעודת זהות') ? '1' : ''; $why[] = 'רשימת תלמידות';
  } elseif ($a('debt') && ($has('יתרה', 'יתרות', 'חוב', 'חייבים', 'חייבת', 'חייבות', 'כסף') || $min > 0)) { $id = 'debt'; $params['kind'] = 'debt'; $params['min'] = $min; $why[] = 'תיקים עם חוב'; }
  if ($id === null) return null;
  if ($min > 0 && in_array($id, ['unpaid', 'debt'], true)) $why[] = 'מעל ' . money($min);
  if ($behind > 0 && $id === 'unpaid') { $params['behind'] = $behind; $why[] = $behind . ' חודשי פיגור לפחות'; }
  if ($method && in_array($id, ['unpaid', 'status'], true)) { $params['method'] = $method; $why[] = 'צורת תשלום: ' . method_label($method); }
  if ($monthsSel && $id === 'status') $why[] = 'חודשים: ' . implode(', ', array_map(fn($x) => SCHOOL_MONTHS[$x], $monthsSel));
  if ($gradeP && in_array($id, ['students', 'missing'], true)) $why[] = 'שכבה ' . $gradeP;
  return ['id' => $id, 'params' => $params, 'why' => implode(' · ', array_unique($why))];
}
