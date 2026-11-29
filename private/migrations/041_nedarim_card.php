<?php
// נדרים פלוס: בקשות להקמת הוראת קבע באשראי דרך החלון המאובטח (האייפרם). האישור מגיע בעדכון שרת-לשרת (Callback).
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS nedarim_card_req (
    token CHAR(32) NOT NULL PRIMARY KEY,
    family_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    months SMALLINT UNSIGNED NULL,
    start_from DATE NOT NULL,
    payer_name VARCHAR(100) NOT NULL DEFAULT '',
    payer_id_enc TEXT NULL,
    phone VARCHAR(30) NOT NULL DEFAULT '',
    mail VARCHAR(150) NOT NULL DEFAULT '',
    status VARCHAR(8) NOT NULL DEFAULT 'open',
    keva_id BIGINT UNSIGNED NULL,
    message VARCHAR(250) NOT NULL DEFAULT '',
    created_by VARCHAR(100) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    done_at DATETIME NULL,
    KEY k_fam (family_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
