<?php
// נקודת קצה קטנה: רושמת שאני צופה בתיק/תלמידה ומחזירה מי עוד צופה בו כרגע (נקראת מ-app.js כל כמה שניות).
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary', 'finance', 'counselor', 'registrar']);
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$e = in_array($_GET['e'] ?? '', ['family', 'student'], true) ? $_GET['e'] : ''; $id = (int)($_GET['id'] ?? 0);
if (!$e || $id <= 0) { echo '{"text":""}'; exit; }
presence_touch($e, $id);
echo json_encode(['text' => presence_text(presence_others($e, $id))], JSON_UNESCAPED_UNICODE);
