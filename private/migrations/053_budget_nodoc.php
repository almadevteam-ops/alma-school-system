<?php
// תקציב: תנועות שלא דורשות חשבונית (החזר מסב, עמלות בנק, החזר גבייה...). זיהוי אוטומטי לפי מילות מפתח, ולמידה מסימונים ידניים.
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS budget_nodoc_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kw VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY u_kw (kw)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $cols = array_column($pdo->query('SHOW COLUMNS FROM budget_tx')->fetchAll(), 'Field');
  if (!in_array('doc_auto', $cols, true)) $pdo->exec("ALTER TABLE budget_tx ADD COLUMN doc_auto TINYINT(1) NOT NULL DEFAULT 0");   // 1 = סומן אוטומטית כלא דורש מסמך
  if (!in_array('doc_lock', $cols, true)) $pdo->exec("ALTER TABLE budget_tx ADD COLUMN doc_lock TINYINT(1) NOT NULL DEFAULT 0");   // 1 = המשתמשת קבעה שכן דרוש מסמך, לא לסמן אוטומטית
};
