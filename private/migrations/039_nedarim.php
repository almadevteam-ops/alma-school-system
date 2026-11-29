<?php
// סנכרון מנדרים פלוס: עסקאות אשראי שנמשכו מה-API (קריאה בלבד), לפני התאמה לתיקי משפחה.
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS nedarim_tx (
    tid BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    tx_time DATETIME NULL,
    client_name VARCHAR(150) NOT NULL DEFAULT '',
    phone VARCHAR(40) NOT NULL DEFAULT '',
    zeout_enc TEXT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    currency TINYINT NOT NULL DEFAULT 1,
    keva_id BIGINT UNSIGNED NULL,
    tx_type VARCHAR(40) NOT NULL DEFAULT '',
    last4 VARCHAR(8) NOT NULL DEFAULT '',
    comments VARCHAR(300) NOT NULL DEFAULT '',
    family_id INT UNSIGNED NULL,
    payment_id INT UNSIGNED NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'new',
    created_at DATETIME NOT NULL,
    KEY k_status (status), KEY k_time (tx_time)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
