<?php
// כמה תחנות הדפסה (מחשב + מדפסת לכל מזכירה). כל תחנה עם מפתח משלה; מזכירה מדפיסה בתחנה שמשויכת אליה.
return function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS print_stations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    owner_id INT UNSIGNED NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    key_hash CHAR(64) NOT NULL DEFAULT '',
    printers TEXT NULL,
    printer VARCHAR(150) NOT NULL DEFAULT '',
    seen_at INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    KEY k_hash (key_hash),
    KEY k_owner (owner_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  if (!$pdo->query("SHOW COLUMNS FROM print_jobs LIKE 'station_id'")->fetch()) $pdo->exec("ALTER TABLE print_jobs ADD COLUMN station_id INT UNSIGNED NULL, ADD KEY k_station (station_id, status, id)");
  if ((int)$pdo->query('SELECT COUNT(*) FROM print_stations')->fetchColumn() === 0) {   // העברת התחנה הקיימת (המחשב שמחובר היום)
    $g = function (string $k) use ($pdo): string { $q = $pdo->prepare('SELECT v FROM app_settings WHERE k = ?'); $q->execute([$k]); $v = $q->fetchColumn(); return $v === false ? '' : (string)$v; };
    $h = $g('print_agent_hash');
    if ($h !== '') {
      $pdo->prepare('INSERT INTO print_stations (name, is_default, key_hash, printers, printer, seen_at, created_at) VALUES (?,?,?,?,?,?,?)')
        ->execute(['מחשב המשרד', 1, $h, $g('print_printers') ?: '[]', $g('print_printer'), (int)$g('print_agent_seen'), date('Y-m-d H:i:s')]);
    }
  }
};
