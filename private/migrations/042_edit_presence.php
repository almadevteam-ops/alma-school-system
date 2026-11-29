<?php
// נוכחות: מי צופה כרגע בתיק גבייה או בתלמידה (להתראה על עבודה במקביל).
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS edit_presence (
    entity VARCHAR(20) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL DEFAULT '',
    seen_at DATETIME NOT NULL,
    PRIMARY KEY (entity, entity_id, user_id),
    KEY seen (seen_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
