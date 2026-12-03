<?php
declare(strict_types=1);
// בינה מלאכותית (Claude של Anthropic): חיפוש דוחות בטקסט חופשי ורובוט עזרה. הגנות:
// - המפתח נשמר מוצפן בבסיס הנתונים ומוזן רק בדף ההגדרות באתר; הוא לא מוצג בחזרה.
// - נשלחים למודל רק נוסח השאלה ותיאור המערכת (קטלוג דוחות, מדריך). לעולם לא נתוני תלמידות, גבייה או בנק.
// - מספרים ארוכים בשאלה (ת.ז., טלפון, חשבון) מוסתרים לפני השליחה; יש מגבלת שאלות לשעה לכל משתמשת וליום לכל המערכת.
const AI_DEFAULT_MODEL = 'claude-haiku-5-5';
function ai_key(): ?string { $e = setting_get('ai_key_enc', ''); if ($e === '') return null; $k = dec_text($e, 'ai:key'); return ($k !== null && preg_match('/^sk-[A-Za-z0-9_\-]{20,300}$/', $k)) ? $k : null; }
function ai_enabled(): bool { return ai_key() !== null && setting_get('ai_on', '1') === '1'; }
function ai_model(): string { $m = setting_get('ai_model', AI_DEFAULT_MODEL); return preg_match('/^[a-z0-9.\-]{3,60}$/', $m) ? $m : AI_DEFAULT_MODEL; }
function ai_key_hint(): string { $k = ai_key(); return $k === null ? '' : '…' . substr($k, -4); }
/** מסתירה רצפי ספרות ארוכים (ת.ז., טלפון, חשבון בנק) ומגבילה אורך, לפני שליחה החוצה. */
function ai_scrub(string $s): string { $s = preg_replace('/\d[\d\-\s]{5,}\d/u', '#', $s) ?? $s; return mb_substr(trim($s), 0, 400); }
/** מגבלת קצב: true אם מותר. */
function ai_rate_ok(int $uid): bool {
  $hk = 'ai_h_' . $uid . '_' . date('YmdH'); $dk = 'ai_d_' . date('Ymd');
  $h = (int)setting_get($hk, '0'); $d = (int)setting_get($dk, '0');
  if ($h >= 40 || $d >= 600) return false;
  setting_set($hk, (string)($h + 1), 'ai'); setting_set($dk, (string)($d + 1), 'ai');
  try { db()->prepare("DELETE FROM app_settings WHERE k LIKE 'ai\\_h\\_%' AND updated_at < ?")->execute([date('Y-m-d H:i:s', time() - 7200)]); } catch (Throwable $t) { }
  return true;
}
/** קריאה למודל. מחזירה את הטקסט או null בכשל (ללא פירוט החוצה). */
function ai_call(string $system, string $user, int $maxTokens = 600): ?string {
  $key = ai_key(); if ($key === null || !function_exists('curl_init')) return null;
  $body = json_encode(['model' => ai_model(), 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]], JSON_UNESCAPED_UNICODE);
  $base = (string)cfg('ai_base', 'https://api.anthropic.com');   // ברירת מחדל קבועה; ai_base בקובץ ההגדרות הפרטי משמש לבדיקות בלבד
  $ch = curl_init(rtrim($base, '/') . '/v1/messages');
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_PROTOCOLS => str_starts_with($base, 'https://') ? CURLPROTO_HTTPS : (CURLPROTO_HTTP | CURLPROTO_HTTPS),
    CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2023-06-01']]);
  $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $cerr = curl_error($ch); curl_close($ch);
  if ($res === false || $code !== 200) { error_log('[alma] ai http ' . $code . ' ' . $cerr . ' ' . mb_substr((string)$res, 0, 200)); $GLOBALS['ai_last_error'] = $code; return null; }
  $j = json_decode((string)$res, true); $t = $j['content'][0]['text'] ?? null;
  return is_string($t) ? $t : null;
}
/** מוציאה אובייקט JSON ראשון מתוך תשובת מודל (גם אם עטוף בטקסט או בגדרות קוד). */
function ai_json(?string $t): ?array {
  if ($t === null) return null; $a = strpos($t, '{'); $b = strrpos($t, '}'); if ($a === false || $b === false || $b < $a) return null;
  $j = json_decode(substr($t, $a, $b - $a + 1), true); return is_array($j) ? $j : null;
}

/** תיאור קטלוג הדוחות עבור המודל (בלי שום נתונים, רק מבנה). */
function ai_report_catalog_text(array $allowed): string {
  $o = [];
  foreach ($allowed as $id => $d) {
    $ps = [];
    foreach ($d['params'] as $p) {
      $x = $p['k'] . ' (' . $p['type'] . ': ' . $p['label']; if (isset($p['opts'])) $x .= '; ערכים: ' . implode(', ', array_map(fn($k, $v) => $k . '=' . $v, array_keys($p['opts']), $p['opts']));
      $ps[] = $x . ')';
    }
    $o[] = $id . ' | ' . $d['title'] . ' | ' . $d['desc'] . ($ps ? ' | פרמטרים: ' . implode('; ', $ps) : '');
  }
  return implode("\n", $o);
}
/** תרגום בקשה חופשית לדוח ופרמטרים. מחזיר ['id'=>..,'params'=>..,'why'=>..] או ['clarify'=>טקסט] או null (כשל/לא זמין). */
function ai_report_plan(string $text, array $allowed): ?array {
  if (!ai_enabled()) return null;
  $months = implode(', ', array_map(fn($k, $v) => $k . '=' . $v, array_keys(SCHOOL_MONTHS), SCHOOL_MONTHS));
  $sys = "אתה מתרגם בקשות בעברית של צוות בית ספר לדוחות במערכת הניהול. בחר דוח אחד מהקטלוג והחזר JSON בלבד, בלי טקסט נוסף, בצורה:\n"
    . '{"id":"<מזהה דוח>","params":{"<מפתח>":<ערך>},"why":"<משפט קצר בעברית: מה הבנת>"}' . "\n"
    . "אם הבקשה לא ברורה או אין דוח מתאים: {\"id\":null,\"clarify\":\"<שאלה קצרה בעברית או הסבר>\"}.\n"
    . "כללים: מפתחות ו-ערכים רק מהקטלוג. פרמטר מסוג months הוא מערך מספרי חודשי שנה (מספר חודש בית ספר: $months). כיתות: ז, ח, ט, י, יא, יב. סכומים מספר בלבד. תאריכים בפורמט YYYY-MM-DD. היום: " . date('Y-m-d') . ".\n"
    . "הקטלוג (מזהה | שם | תיאור | פרמטרים):\n" . ai_report_catalog_text($allowed);
  $j = ai_json(ai_call($sys, ai_scrub($text), 500));
  if (!$j) return null;
  if (empty($j['id'])) return ['clarify' => mb_substr((string)($j['clarify'] ?? 'לא הצלחתי להבין את הבקשה.'), 0, 300)];
  $id = (string)$j['id']; if (!isset($allowed[$id])) return null;
  $params = is_array($j['params'] ?? null) ? $j['params'] : [];
  return ['id' => $id, 'params' => reports_clean($id, $params), 'why' => mb_substr((string)($j['why'] ?? ''), 0, 200)];
}
