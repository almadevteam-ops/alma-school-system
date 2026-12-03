<?php
// צ'קים: שליחת התשלום לנדרים פלוס כהכנסה חיצונית והפקת קבלה (איזיקאונט). נשמרים מזהה ההכנסה, מועד הפקת הקבלה ושגיאה אחרונה.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM payments LIKE 'ned_inc_id'")->fetch()) $pdo->exec("ALTER TABLE payments ADD COLUMN ned_inc_id BIGINT UNSIGNED NULL, ADD COLUMN ned_receipt_at DATETIME NULL, ADD COLUMN ned_err VARCHAR(200) NOT NULL DEFAULT ''");
};
