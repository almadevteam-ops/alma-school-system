<?php
// הדפסות: אישור מזכירה לפי מורה (ממתינה/לא אושרה), ושמירת קבצים להדפסה חוזרת (מזהה ההדפסה המקורית).
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'print_approval'")->fetch()) $pdo->exec("ALTER TABLE users ADD COLUMN print_approval TINYINT(1) NOT NULL DEFAULT 0");   // 0 = מודפס אוטומטית, 1 = עובר לאישור מזכירה
  $c = $pdo->query("SHOW COLUMNS FROM print_jobs LIKE 'status'")->fetch();
  if ($c && !str_contains((string)$c['Type'], 'pending')) $pdo->exec("ALTER TABLE print_jobs MODIFY status ENUM('pending','queued','printing','done','failed','cancelled','rejected') NOT NULL DEFAULT 'queued'");
  $have = array_column($pdo->query('SHOW COLUMNS FROM print_jobs')->fetchAll(), 'Field');
  if (!in_array('approved_by', $have, true)) $pdo->exec("ALTER TABLE print_jobs ADD COLUMN approved_by INT UNSIGNED NULL, ADD COLUMN approved_at DATETIME NULL, ADD COLUMN reject_note VARCHAR(200) NOT NULL DEFAULT '', ADD COLUMN reprint_of INT UNSIGNED NULL");
};
