<?php
// תזכורות גבייה: אפשרות לשלוח למשתמשים נוספים (או במקום היוצרת). rcpt = מזהי משתמשים מופרדים בפסיק; ריק = היוצרת בלבד (כמו קודם).
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM reminders LIKE 'rcpt'")->fetch()) $pdo->exec("ALTER TABLE reminders ADD COLUMN rcpt VARCHAR(255) NOT NULL DEFAULT ''");
};
