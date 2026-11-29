<?php
// תזכורות: אפשר ליצור גם מכרטיס תלמידה. student_id = התלמידה (ריק בתזכורת שנוצרה בתיק גבייה); family_id יכול להיות ריק כשלתלמידה אין תיק גבייה.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM reminders LIKE 'student_id'")->fetch()) $pdo->exec("ALTER TABLE reminders ADD COLUMN student_id INT UNSIGNED NULL, ADD KEY k_stu (student_id)");
  $pdo->exec("ALTER TABLE reminders MODIFY family_id INT UNSIGNED NULL");
};
