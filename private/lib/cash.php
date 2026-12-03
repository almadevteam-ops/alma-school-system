<?php
declare(strict_types=1);
// קופת עלמא: הכנסות והוצאות במזומן, ומצב קופה (בנק + מזומן). שכר לימוד במזומן חי בטבלת התשלומים של הגבייה,
// כך שרישום בכרטיס הגבייה מופיע כאן וההפך, בלי כפל נתונים.
const CASH_NAME = 'קופת עלמא';
const CASH_IN_SOURCES = ['tuition' => 'שכר לימוד', 'donation' => 'תרומה', 'event' => 'אירוע / מכירה', 'other' => 'אחר'];

function cash_ready(): bool { static $ok = null; if ($ok === null) { try { $ok = (bool)db()->query("SHOW TABLES LIKE 'cash_entries'")->fetch(); } catch (Throwable $t) { $ok = false; } } return $ok; }
function cash_open_amount(): float { return (float)setting_get('cash_open_amount', '0'); }
function cash_bank_open(): array { return [(float)setting_get('bank_open_amount', '0'), setting_get('bank_open_date', '')]; }

/** הכנסות: תשלומי שכר לימוד במזומן מהגבייה + רישומים ידניים. כל שורה: key, date, source, who, amount, family_id, month, by, note. */
function cash_income(?string $from = null, ?string $to = null): array {
  $pdo = db(); $out = [];
  $w = "p.method = 'cash' AND p.voided_at IS NULL"; $a = [];
  if ($from) { $w .= ' AND p.paid_on >= ?'; $a[] = $from; } if ($to) { $w .= ' AND p.paid_on <= ?'; $a[] = $to; }
  $q = $pdo->prepare("SELECT p.id, p.paid_on d, p.amount, p.for_month, p.family_id, p.note, p.charge_id, f.name fname, u.display_name by_name,
      (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') FROM students s WHERE s.family_id = p.family_id AND s.archived_at IS NULL) studs, c.label clabel
    FROM payments p LEFT JOIN families f ON f.id = p.family_id LEFT JOIN users u ON u.id = p.created_by LEFT JOIN charges c ON c.id = p.charge_id WHERE $w ORDER BY p.paid_on DESC, p.id DESC"); $q->execute($a);
  foreach ($q->fetchAll() as $r) $out[] = ['key' => 'p' . $r['id'], 'date' => (string)$r['d'], 'source' => $r['charge_id'] ? 'שכר לימוד · ' . (string)($r['clabel'] ?? 'חיוב') : 'שכר לימוד', 'who' => trim((string)($r['fname'] ?? '') . ($r['studs'] ? ' (' . $r['studs'] . ')' : '')),
    'amount' => (float)$r['amount'], 'family_id' => (int)$r['family_id'], 'month' => $r['for_month'] ? (int)$r['for_month'] : 0, 'by' => (string)($r['by_name'] ?? ''), 'note' => (string)$r['note'], 'sync' => true];
  $w = "e.kind = 'in' AND e.voided_at IS NULL"; $a = [];
  if ($from) { $w .= ' AND e.entry_date >= ?'; $a[] = $from; } if ($to) { $w .= ' AND e.entry_date <= ?'; $a[] = $to; }
  $q = $pdo->prepare("SELECT e.*, u.display_name by_name FROM cash_entries e LEFT JOIN users u ON u.id = e.created_by WHERE $w"); $q->execute($a);
  foreach ($q->fetchAll() as $r) $out[] = ['key' => 'c' . $r['id'], 'date' => (string)$r['entry_date'], 'source' => CASH_IN_SOURCES[$r['source']] ?? ($r['source'] ?: 'אחר'), 'who' => (string)$r['party'], 'amount' => (float)$r['amount'], 'family_id' => 0, 'month' => 0, 'by' => (string)($r['by_name'] ?? ''), 'note' => (string)$r['note'], 'sync' => false];
  usort($out, fn($x, $y) => strcmp($y['date'], $x['date']) ?: strcmp($y['key'], $x['key']));
  return $out;
}
function cash_expenses(?string $from = null, ?string $to = null): array {
  $w = "e.kind = 'out' AND e.voided_at IS NULL"; $a = [];
  if ($from) { $w .= ' AND e.entry_date >= ?'; $a[] = $from; } if ($to) { $w .= ' AND e.entry_date <= ?'; $a[] = $to; }
  $q = db()->prepare("SELECT e.*, u.display_name by_name FROM cash_entries e LEFT JOIN users u ON u.id = e.created_by WHERE $w ORDER BY e.entry_date DESC, e.id DESC"); $q->execute($a); return $q->fetchAll();
}
/** סך הכול מצטבר (לא לפי תקופה): [הכנסות, הוצאות]. */
function cash_totals_all(): array {
  $pdo = db();
  $in = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE method = 'cash' AND voided_at IS NULL")->fetchColumn();
  $in += (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_entries WHERE kind = 'in' AND voided_at IS NULL")->fetchColumn();
  $out = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM cash_entries WHERE kind = 'out' AND voided_at IS NULL")->fetchColumn();
  return [$in, $out];
}
function cash_balance(): float { [$i, $o] = cash_totals_all(); return round(cash_open_amount() + $i - $o, 2); }
/** יתרת הבנק העדכנית: יתרת פתיחה + תנועות מאז תאריך הפתיחה (או כל התנועות אם לא הוגדר תאריך). null אם לא הוגדרה יתרת פתיחה. */
function bank_balance(): ?float {
  [$open, $date] = cash_bank_open(); if (setting_get('bank_open_amount', '') === '') return null;
  $w = ''; $a = []; if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $w = 'WHERE tx_date > ?'; $a[] = $date; }
  $q = db()->prepare("SELECT COALESCE(SUM(CASE WHEN is_income = 1 THEN amount ELSE -amount END),0) FROM budget_tx $w"); $q->execute($a);
  return round($open + (float)$q->fetchColumn(), 2);
}

/** כרטיסי "מצב קופה": יתרה עדכנית בבנק, ב-קופת עלמא ובסך הכול. */
function cash_status_cards(): string {
  if (!cash_ready()) return '';
  $b = bank_balance(); $c = cash_balance(); $cls = fn(float $v) => $v < 0 ? 'er' : 'ok';
  $h = '<div class="tiles cashst">';
  $h .= '<a class="tile tl" href="budget_tx.php" title="לתנועות הבנק"><span class="mu">מצב קופה בבנק (עדכני)</span><b class="' . ($b === null ? 'mu' : $cls($b)) . '">' . ($b === null ? 'לא הוגדרה יתרת פתיחה' : e(budget_money0($b))) . '</b></a>';
  $h .= '<a class="tile tl" href="budget_cash.php" title="ל' . e(CASH_NAME) . '"><span class="mu">' . e(CASH_NAME) . ' (מזומן)</span><b class="' . $cls($c) . '">' . e(budget_money0($c)) . '</b></a>';
  $h .= '<div class="tile cashtot"><span class="mu">מצב קופה כללי (בנק + ' . e(CASH_NAME) . ')</span><b class="' . ($b === null ? 'mu' : $cls($b + $c)) . '">' . ($b === null ? e(budget_money0($c)) . ' (מזומן בלבד)' : e(budget_money0($b + $c))) . '</b></div>';
  return $h . '</div>';
}
