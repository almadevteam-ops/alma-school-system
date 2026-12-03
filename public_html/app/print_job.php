<?php
// פעולות על עבודת הדפסה קיימת: הדפסה חוזרת (מורה על שלה, מזכירה/מנהלת על כל אחת), אישור ודחייה (מזכירה/מנהלת).
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(PRINT_ROLES);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('print.php');
csrf_check();
$back = (string)($_POST['back'] ?? 'print.php'); if (!preg_match('/^print[a-z_]*\.php(\?[A-Za-z0-9=&_%\-]*)?$/', $back)) $back = 'print.php';
$sep = str_contains($back, '?') ? '&' : '?';
$go = fn(string $m) => redirect($back . $sep . 'm=' . rawurlencode($m) . '&msg=' . rawurlencode($m));
if (!print_ready()) $go('צריך להריץ "עדכון מסד נתונים".');
$act = (string)($_POST['act'] ?? ''); $id = (int)($_POST['id'] ?? 0); $mgr = in_array($u['role'], ['admin', 'secretary'], true);
$jq = db()->prepare('SELECT j.orig_name, w.display_name who FROM print_jobs j LEFT JOIN users w ON w.id = j.user_id WHERE j.id = ?'); $jq->execute([$id]); $jr = $jq->fetch() ?: ['orig_name' => '', 'who' => ''];
if ($act === 'reprint') {
  if (!once_take('reprint' . $id)) $go('ההדפסה החוזרת כבר נשלחה.');
  [$nid, $m] = print_reprint($id, (int)$u['id'], $mgr, (int)($_POST['copies'] ?? 0));
  if ($nid) audit('print_reprint', 'print', (string)$nid, $jr['orig_name'] . ' · הדפסה חוזרת של #' . $id . ($jr['who'] ? ' · ' . $jr['who'] : ''));
  $go($m);
} elseif ($act === 'approve' && $mgr) {
  $ok = print_approve($id, (int)$u['id']);
  if ($ok) audit('print_approve', 'print', (string)$id, $jr['orig_name'] . ' · ' . $jr['who']);
  $go($ok ? 'ההדפסה אושרה ותודפס בדקות הקרובות.' : 'אי אפשר לאשר: ההדפסה כבר טופלה או שהקובץ לא נמצא.');
} elseif ($act === 'reject' && $mgr) {
  $ok = print_reject($id, (int)$u['id'], (string)($_POST['note'] ?? ''));
  if ($ok) audit('print_reject', 'print', (string)$id, $jr['orig_name'] . ' · ' . $jr['who'] . ((string)($_POST['note'] ?? '') !== '' ? ' · ' . mb_substr(trim((string)$_POST['note']), 0, 100) : ''));
  $go($ok ? 'ההדפסה נדחתה והקובץ נמחק.' : 'אי אפשר לדחות: ההדפסה כבר טופלה.');
}
redirect($back);
