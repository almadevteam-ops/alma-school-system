<?php
// נקודת קצה של העוזר החכם (JSON). POST בלבד, עם אסימון CSRF.
require __DIR__ . '/../../private/lib/bootstrap.php';
$u = require_role(ASSISTANT_ROLES);
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"answer":""}'; exit; }
csrf_check();
$q = assistant_clean((string)($_POST['q'] ?? ''));
if ($q === '') { echo json_encode(['answer' => 'מה תרצו לדעת? למשל: "איפה מוסיפים תלמידה חדשה" או "מי לא שילם".', 'links' => []], JSON_UNESCAPED_UNICODE); exit; }
$pages = assistant_pages($u['role']); $res = null;
if (ai_enabled()) {
  if (!ai_rate_ok((int)$u['id'])) { echo json_encode(['answer' => 'הגעת למגבלת השאלות לשעה. אפשר לנסות שוב מאוחר יותר.', 'links' => []], JSON_UNESCAPED_UNICODE); exit; }
  $res = assistant_ai(ai_scrub($q), $pages); audit('ai_ask', 'assistant', '', $res ? 'ok' : 'fallback');
}
if (!$res) $res = assistant_offline($q, $pages);
echo json_encode(['answer' => $res['answer'], 'links' => $res['links'], 'ai' => $res['ai']], JSON_UNESCAPED_UNICODE);
