<?php
// חשבוניות ממייל (Gmail ב-IMAP): תיבות דואר, והמסמכים שנשאבו וממתינים לשיוך לתנועת בנק.
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS mail_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(80) NOT NULL DEFAULT '',
    email VARCHAR(150) NOT NULL,
    pass_enc TEXT NOT NULL,
    folder VARCHAR(100) NOT NULL DEFAULT 'INBOX',
    active TINYINT(1) NOT NULL DEFAULT 1,
    last_uid BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_run DATETIME NULL,
    last_err VARCHAR(250) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    UNIQUE KEY u_email (email)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS mail_docs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL,
    uid BIGINT UNSIGNED NOT NULL,
    idx TINYINT UNSIGNED NOT NULL DEFAULT 0,
    msg_date DATETIME NULL,
    from_name VARCHAR(200) NOT NULL DEFAULT '',
    from_email VARCHAR(200) NOT NULL DEFAULT '',
    subject VARCHAR(300) NOT NULL DEFAULT '',
    orig_name VARCHAR(200) NOT NULL DEFAULT '',
    stored VARCHAR(60) NOT NULL,
    mime VARCHAR(60) NOT NULL DEFAULT '',
    size INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('new','assigned','ignored') NOT NULL DEFAULT 'new',
    tx_id INT UNSIGNED NULL,
    handled_by VARCHAR(100) NOT NULL DEFAULT '',
    handled_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY u_msg (account_id, uid, idx),
    KEY k_status (status, id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
