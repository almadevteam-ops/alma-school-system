<?php
declare(strict_types=1);
// גבייה מול בנק: השוואה חודשית בין מה שנרשם כנגבה (אשראי, צ'קים, הו"ק בנקאי, העברות) לבין הכנסות שנכנסו בפועל לבנק.
// הפרש קטן (עמלות אשראי בודדות) נחשב תקין; הפרש שנובע מהפרש ימי זיכוי מתאזן במצטבר.
const CR_METHODS = ['hok_card' => 'הו״ק אשראי (נדרים פלוס)', 'hok_bank' => 'הוראת קבע בנקאית', 'check' => 'צ׳קים', 'transfer' => 'העברות בנקאיות'];
const CR_KW_DEFAULT = ['hok_bank' => 'מס"ב, מסב, הוראת קבע, הו"ק בנק', 'check' => 'צ\'ק, צק, שיק, הפקדת שיקים', 'hok_card' => 'נדרים, כאל, ישראכרט, מקס, ויזה, אשראי, סליקה', 'transfer' => 'העברה, זיכוי'];
function cr_norm(string $s): string { return mb_strtolower(preg_replace('/[\s"\'״׳`´\-]+/u', '', $s) ?? $s); }
function cr_tol(): float { $v = setting_get('cr_tol', '5'); return is_numeric($v) ? max(0.0, min(500.0, (float)$v)) : 5.0; }
/** מילות זיהוי לכל אמצעי (מההגדרות, ובברירת מחדל אם לא נקבעו). */
function cr_kw(): array {
  $o = []; foreach (CR_KW_DEFAULT as $m => $d) { $v = setting_get('cr_kw_' . $m, ''); $o[$m] = $v !== '' ? $v : $d; }
  return $o;
}
/** סיווג שורת הכנסה בבנק לאמצעי גבייה לפי מילות זיהוי (לפי סדר: הו"ק בנקאי, צ'ק, אשראי, העברה). '' אם לא זוהתה. */
function cr_class(string $text, array $kw): string {
  $t = cr_norm($text);
  foreach (['hok_bank', 'check', 'hok_card', 'transfer'] as $m)
    foreach (explode(',', (string)($kw[$m] ?? '')) as $k) { $k = cr_norm($k); if ($k !== '' && str_contains($t, $k)) return $m; }
  return '';
}
function cr_status(float $diff, float $cum, int $lines, int $cumLines, bool $any): array {
  if (!$any) return ['', ''];
  $tol = cr_tol() * max(1, $lines); $ctol = cr_tol() * max(1, $cumLines);
  if (abs($diff) <= $tol) return ['ok', abs($diff) < 0.005 ? 'תואם' : 'תואם (הפרש קטן)'];
  if (abs($cum) <= $ctol) return ['wr', 'תואם במצטבר (הפרש מועדי זיכוי)'];
  return $diff < 0 ? ['er', 'חסר בבנק'] : ['wr', 'עודף בבנק (גבייה שלא נרשמה?)'];
}
/** בונה את ההשוואה לשנת לימודים (שנת ההתחלה הלועזית). */
function cr_build(int $s): array {
  $pdo = db(); [$from, $to] = budget_range($s); $kw = cr_kw();
  $months = []; for ($i = 0; $i < 12; $i++) { $m = 9 + $i; $y = $s + ($m > 12 ? 1 : 0); $months[] = sprintf('%04d-%02d', $y, $m > 12 ? $m - 12 : $m); }
  $col = []; $other = [];
  $q = $pdo->prepare("SELECT DATE_FORMAT(paid_on,'%Y-%m') ym, method, SUM(amount) s, COUNT(*) c FROM payments WHERE voided_at IS NULL AND paid_on BETWEEN ? AND ? GROUP BY ym, method"); $q->execute([$from, $to]);
  foreach ($q->fetchAll() as $r) { if (isset(CR_METHODS[$r['method']])) $col[$r['method']][$r['ym']] = [(float)$r['s'], (int)$r['c']]; else $other[$r['method']] = ($other[$r['method']] ?? 0.0) + (float)$r['s']; }
  $bank = []; $unclass = [];
  $w = 'is_income = 1 AND tx_date BETWEEN ? AND ?' . (budget_has_card() ? " AND src = ''" : '');
  $q = $pdo->prepare("SELECT id, tx_date, name, descr, ref, amount FROM budget_tx WHERE $w ORDER BY tx_date, id"); $q->execute([$from, $to]);
  foreach ($q->fetchAll() as $r) {
    $m = cr_class($r['name'] . ' ' . $r['descr'], $kw); $ym = substr((string)$r['tx_date'], 0, 7);
    if ($m === '') { $unclass[] = $r; continue; }
    $b = $bank[$m][$ym] ?? [0.0, 0]; $bank[$m][$ym] = [$b[0] + (float)$r['amount'], $b[1] + 1];
  }
  $out = []; $tot = ['col' => 0.0, 'bank' => 0.0, 'bad' => 0];
  foreach (CR_METHODS as $m => $lab) {
    $cum = 0.0; $cl = 0; $rows = [];
    foreach ($months as $ym) {
      $c = $col[$m][$ym][0] ?? 0.0; $b = $bank[$m][$ym][0] ?? 0.0; $bl = $bank[$m][$ym][1] ?? 0; $d = round($b - $c, 2); $cum = round($cum + $d, 2); $cl += $bl;
      [$cls, $txt] = cr_status($d, $cum, $bl, $cl, $c != 0.0 || $b != 0.0);
      $rows[$ym] = ['col' => $c, 'colN' => $col[$m][$ym][1] ?? 0, 'bank' => $b, 'bankN' => $bl, 'diff' => $d, 'cum' => $cum, 'cls' => $cls, 'txt' => $txt];
      $tot['col'] += $c; $tot['bank'] += $b; if ($cls === 'er') $tot['bad']++;
    }
    $out[$m] = ['label' => $lab, 'rows' => $rows];
  }
  return ['months' => $months, 'methods' => $out, 'unclass' => $unclass, 'other' => $other, 'tot' => $tot];
}
/** פירוט חודש ואמצעי: הגבייה שנרשמה והתנועות בבנק. */
function cr_detail(int $s, string $ym, string $m): array {
  $pdo = db(); $kw = cr_kw();
  $q = $pdo->prepare("SELECT p.paid_on, p.amount, p.ref, f.name fam, f.id fid FROM payments p JOIN families f ON f.id = p.family_id WHERE p.voided_at IS NULL AND p.method = ? AND DATE_FORMAT(p.paid_on,'%Y-%m') = ? ORDER BY p.paid_on, p.id"); $q->execute([$m, $ym]); $pay = $q->fetchAll();
  $w = "is_income = 1 AND DATE_FORMAT(tx_date,'%Y-%m') = ?" . (budget_has_card() ? " AND src = ''" : '');
  $q = $pdo->prepare("SELECT id, tx_date, name, descr, ref, amount FROM budget_tx WHERE $w ORDER BY tx_date, id"); $q->execute([$ym]);
  $bank = array_values(array_filter($q->fetchAll(), fn($r) => cr_class($r['name'] . ' ' . $r['descr'], $kw) === $m));
  return [$pay, $bank];
}
