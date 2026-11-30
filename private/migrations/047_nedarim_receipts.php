<?php
// קבלות מנדרים פלוס: מספר הקבלה ומזהה המסמך על עסקאות אשראי, והיסטוריית חיובי מס"ב (לפי תיק), להצגה בכרטיס הגבייה. קריאה בלבד: המערכת לא מפיקה קבלות.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM nedarim_tx LIKE 'kabala_id'")->fetch()) $pdo->exec("ALTER TABLE nedarim_tx ADD COLUMN kabala_id VARCHAR(20) NOT NULL DEFAULT '', ADD COLUMN invoice_uuid VARCHAR(64) NOT NULL DEFAULT '', ADD KEY k_fam (family_id)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS nedarim_masav_tx (
    hid BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    keva_id BIGINT UNSIGNED NULL,
    client_name VARCHAR(150) NOT NULL DEFAULT '',
    tx_date DATE NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    tx_type VARCHAR(60) NOT NULL DEFAULT '',
    family_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY k_fam (family_id), KEY k_date (tx_date)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
