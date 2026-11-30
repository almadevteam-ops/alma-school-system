<?php
// פתיחת קבלה מנדרים פלוס (איזיקאונט) מכרטיס הגבייה. קריאה בלבד: לא מפיקים ולא משנים קבלות. הקישור נבנה בשרת ונרשם ביומן.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(['admin', 'secretary']);
$k = (string)($_GET['k'] ?? '') === 'bank' ? 'bank' : 'card'; $id = (int)($_GET['id'] ?? 0); $fid = (int)($_GET['f'] ?? 0);
[$link, $err] = $id > 0 && nedarim_ready() ? nedarim_receipt_link($k, $id) : [null, 'הבקשה לא תקינה.'];
if ($link) { audit('nedarim_receipt', 'nedarim', (string)$id, ($k === 'bank' ? 'מס"ב' : 'אשראי') . ($fid ? " תיק $fid" : '')); header('Referrer-Policy: no-referrer'); redirect($link); }
page_head('קבלה');
echo '<h1>קבלה</h1><p class="er card">' . e($err ?: 'לא נמצאה קבלה.') . '</p><p><a class="btn sec" href="' . ($fid ? 'family.php?id=' . $fid : 'collection.php') . '">חזרה</a></p>';
page_foot();
