<?php
// הדפסה מרחוק: תפקיד "מורה", תור הדפסה ומכסת עמודים לכל משתמשת.
return function (PDO $pdo): void {
  $c = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
  if ($c && !str_contains((string)$c['Type'], 'teacher')) $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','secretary','finance','registrar','counselor','teacher') NOT NULL DEFAULT 'secretary'");
  if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'print_quota'")->fetch()) $pdo->exec("ALTER TABLE users ADD COLUMN print_quota INT UNSIGNED NULL");
  $pdo->exec("CREATE TABLE IF NOT EXISTS print_jobs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    orig_name VARCHAR(150) NOT NULL DEFAULT '',
    stored VARCHAR(32) NOT NULL DEFAULT '',
    size INT UNSIGNED NOT NULL DEFAULT 0,
    pages INT UNSIGNED NOT NULL DEFAULT 1,
    copies TINYINT UNSIGNED NOT NULL DEFAULT 1,
    duplex TINYINT(1) NOT NULL DEFAULT 1,
    paper VARCHAR(3) NOT NULL DEFAULT 'A4',
    status ENUM('queued','printing','done','failed','cancelled') NOT NULL DEFAULT 'queued',
    error VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    claimed_at DATETIME NULL,
    finished_at DATETIME NULL,
    KEY k_status (status, id),
    KEY k_user (user_id, created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
