<?php
// תקציב › קופת עלמא: הכנסות והוצאות במזומן. שכר לימוד במזומן נשמר בטבלת התשלומים של הגבייה (מקור אמת יחיד), כאן נשמרות תרומות, הכנסות אחרות והוצאות.
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS cash_entries (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    entry_date DATE NOT NULL,
    kind CHAR(3) NOT NULL,
    party VARCHAR(150) NOT NULL DEFAULT '',
    source VARCHAR(40) NOT NULL DEFAULT '',
    category VARCHAR(100) NOT NULL DEFAULT '',
    amount DECIMAL(12,2) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    has_doc TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    voided_at DATETIME NULL,
    voided_by INT UNSIGNED NULL,
    KEY k_date (entry_date),
    KEY k_kind (kind, voided_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
