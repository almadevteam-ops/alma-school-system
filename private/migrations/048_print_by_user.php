<?php
// הדפסה בשם מורה: מי שלחה בפועל (מזכירה/מנהלת) כשההדפסה נשלחה מכרטיס המורה.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM print_jobs LIKE 'by_user_id'")->fetch()) $pdo->exec("ALTER TABLE print_jobs ADD COLUMN by_user_id INT UNSIGNED NULL AFTER user_id");
};
