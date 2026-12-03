<?php
// צפייה בקובץ של עבודת הדפסה שמורה (מורה: רק שלה; מנהלת ומזכירה: כל עבודה). נרשם ביומן.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(PRINT_ROLES);
$id = (int)($_GET['id'] ?? 0);
$q = db()->prepare('SELECT * FROM print_jobs WHERE id = ?'); $q->execute([$id]); $j = $q->fetch();
if (!$j || (!in_array($u['role'], ['admin', 'secretary'], true) && (int)$j['user_id'] !== (int)$u['id'])) { http_response_code(404); exit('הקובץ לא נמצא.'); }
$pdf = print_read_file((string)$j['stored']);
if ($pdf === null) { http_response_code(410); exit('הקובץ כבר לא שמור בשרת.'); }
audit('print_view', 'print', (string)$id, $j['orig_name']);
header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf)); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="print-' . $id . '.pdf"');
echo $pdf;
