<?php
// הדפסות: (1) מפתח התחנה נשמר מוצפן כדי שאפשר יהיה להוריד שוב את קובץ ההתקנה בלי ליצור מפתח חדש ובלי לנתק את המחשב;
// (2) איזו תחנות כל משתמשת רשאית להדפיס בהן; (3) תפקיד "משתמשת הדפסה" (מדפסות בלבד) שמזכירה מוסמכת יכולה להוסיף.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM print_stations LIKE 'key_enc'")->fetch()) $pdo->exec("ALTER TABLE print_stations ADD COLUMN key_enc TEXT NULL AFTER key_hash");
  $pdo->exec("CREATE TABLE IF NOT EXISTS print_station_users (
    user_id INT UNSIGNED NOT NULL,
    station_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, station_id),
    KEY k_station (station_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $c = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
  if ($c && !str_contains((string)$c['Type'], 'printer')) $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','secretary','finance','registrar','counselor','teacher','printer') NOT NULL DEFAULT 'secretary'");
};
