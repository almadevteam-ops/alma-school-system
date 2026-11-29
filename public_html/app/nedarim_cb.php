<?php
// נדרים פלוס: עדכון שרת-לשרת (Callback) על הקמת הוראת קבע באשראי. אין התחברות: האימות הוא חתימה/כתובת IP, אסימון חד-פעמי וסכום.
require __DIR__ . '/../../private/lib/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
$raw = (string)file_get_contents('php://input'); if (strlen($raw) > 20000) { http_response_code(413); echo '{"ok":false}'; exit; }
$hdr = []; foreach (['x-nedarim-timestamp' => 'HTTP_X_NEDARIM_TIMESTAMP', 'x-nedarim-signature' => 'HTTP_X_NEDARIM_SIGNATURE'] as $k => $sv) $hdr[$k] = (string)($_SERVER[$sv] ?? '');
[$code, $msg] = nedarim_cb_handle($raw, $hdr, client_ip(), (string)($_GET['t'] ?? ''));
http_response_code($code); echo json_encode(['ok' => $code === 200, 'msg' => $msg]);
