<?php
// נדרים פלוס: הוראות קבע (אשראי = card, בנקאית/מס"ב = bank) שנמשכו, קישורן לתיקי משפחה ויומן עדכוני סכום שנשלחו.
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS nedarim_keva (
    kind VARCHAR(4) NOT NULL DEFAULT 'card',
    keva_id BIGINT UNSIGNED NOT NULL,
    client_name VARCHAR(150) NOT NULL DEFAULT '',
    phone VARCHAR(80) NOT NULL DEFAULT '',
    mail VARCHAR(150) NOT NULL DEFAULT '',
    zeout_enc TEXT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    next_date VARCHAR(20) NOT NULL DEFAULT '',
    last4 VARCHAR(8) NOT NULL DEFAULT '',
    bank_info VARCHAR(160) NOT NULL DEFAULT '',
    active TINYINT(1) NOT NULL DEFAULT 1,
    err_text VARCHAR(200) NOT NULL DEFAULT '',
    family_id INT UNSIGNED NULL,
    link_by VARCHAR(8) NOT NULL DEFAULT '',
    pulled_at DATETIME NOT NULL,
    PRIMARY KEY (kind, keva_id),
    KEY k_fam (family_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS nedarim_push_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(4) NOT NULL DEFAULT 'card',
    keva_id BIGINT UNSIGNED NOT NULL,
    family_id INT UNSIGNED NULL,
    old_amount DECIMAL(10,2) NULL,
    new_amount DECIMAL(10,2) NOT NULL,
    ok TINYINT(1) NOT NULL DEFAULT 0,
    message VARCHAR(250) NOT NULL DEFAULT '',
    created_by VARCHAR(100) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    KEY k_keva (kind, keva_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
