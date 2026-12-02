<?php
// הצפנת פרטי בנק ומספר עוסק של ספקים (טבלת "לתשלום"): בסיס הנתונים לא מחזיק אותם עוד כטקסט גלוי.
// הערך נשמר כ-"E1:..." (AES-256-GCM, אותו מפתח ראשי כמו שאר ההצפנות), והחיפוש לפי מספר עוסק נעשה באינדקס מגובב (biz_idx).
// בטוח להרצה חוזרת: שורה שכבר מוצפנת לא נוגעים בה.
return function (PDO $pdo): void {
  foreach (['bank', 'branch', 'account', 'biz_id'] as $c) $pdo->exec("ALTER TABLE budget_payables MODIFY `$c` VARCHAR(160) NOT NULL DEFAULT ''");
  if (!$pdo->query("SHOW COLUMNS FROM budget_payables LIKE 'biz_idx'")->fetch()) $pdo->exec("ALTER TABLE budget_payables ADD COLUMN biz_idx CHAR(64) NOT NULL DEFAULT '', ADD KEY k_biz_idx (biz_idx)");
  foreach ($pdo->query('SELECT id, payload FROM budget_masav')->fetchAll() as $m) {   // היסטוריית קבצי מס"ב: גם בה שמורים פרטי בנק
    if (str_starts_with((string)$m['payload'], PII_MARK) || (string)$m['payload'] === '') continue;
    $pdo->prepare('UPDATE budget_masav SET payload = ? WHERE id = ?')->execute([pii_enc((string)$m['payload'], 'pii:masav'), (int)$m['id']]);
  }
  $up = $pdo->prepare('UPDATE budget_payables SET bank = ?, branch = ?, account = ?, biz_id = ?, biz_idx = ? WHERE id = ?');
  foreach ($pdo->query('SELECT id, bank, branch, account, biz_id FROM budget_payables')->fetchAll() as $r) {
    $row = [(string)$r['bank'], (string)$r['branch'], (string)$r['account'], (string)$r['biz_id']];
    $plain = array_map('pii_dec', $row); $enc = array_map(fn($v, $o) => str_starts_with($o, PII_MARK) ? $o : pii_enc($v), $plain, $row);
    $up->execute([$enc[0], $enc[1], $enc[2], $enc[3], pii_idx($plain[3]), (int)$r['id']]);
  }
};
