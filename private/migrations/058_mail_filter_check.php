<?php
// חשבוניות ממייל: סטטוסים "לבירור" ו"דולג", קישור מקור, סכום שזוהה, סיבה, ומונים של מה שסונן.
return function (PDO $pdo): void {
  $c = $pdo->query("SHOW COLUMNS FROM mail_docs LIKE 'status'")->fetch();
  if ($c && !str_contains((string)$c['Type'], 'check')) $pdo->exec("ALTER TABLE mail_docs MODIFY status ENUM('new','assigned','ignored','check','skipped') NOT NULL DEFAULT 'new'");
  $have = array_column($pdo->query('SHOW COLUMNS FROM mail_docs')->fetchAll(), 'Field');
  if (!in_array('reason', $have, true)) $pdo->exec("ALTER TABLE mail_docs MODIFY stored VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN reason VARCHAR(200) NOT NULL DEFAULT '', ADD COLUMN src_url VARCHAR(600) NOT NULL DEFAULT '', ADD COLUMN amount DECIMAL(12,2) NULL");
  $h = array_column($pdo->query('SHOW COLUMNS FROM mail_accounts')->fetchAll(), 'Field');
  if (!in_array('skip_excl', $h, true)) $pdo->exec("ALTER TABLE mail_accounts ADD COLUMN skip_excl INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN skip_other INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN auto_n INT UNSIGNED NOT NULL DEFAULT 0");
};
