<?php
// סריקות זהות: סימון קובץ שתאריך ההנפקה בו טושטש (redacted=1). קבצים קיימים נשארים 0 עד שיעברו את כלי הטשטוש.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM student_files LIKE 'redacted'")->fetch()) $pdo->exec("ALTER TABLE student_files ADD COLUMN redacted TINYINT(1) NOT NULL DEFAULT 0, ADD KEY k_red (redacted, kind)");
};
