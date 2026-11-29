<?php
// עבודה במקביל של כמה אנשי צוות: מיזוג שדות בעריכה, אסימון חד-פעמי לטפסים, נעילות לפעולות המוניות, ונוכחות ("מי צופה בתיק").

/** חתימה קצרה של ערך (HMAC עם מפתח השרת, כדי שלא יהיה אפשר לשחזר ממנה ת"ז וכד'). */
function snap_h($v): string { if (is_numeric($v)) $v = (string)(0 + $v); return substr(hash_hmac('sha256', (string)$v, 'snap|' . (string)(cfg('db_pass', '') . cfg('db_name', '') . cfg('db_user', ''))), 0, 10); }
/** תצלום של השורה כפי שנטענה לטופס: {שדה: חתימה}. נשלח בשדה נסתר ומשמש למיזוג בשמירה. */
function snap_make(array $row): string {
  $o = []; foreach ($row as $k => $v) if (!is_int($k) && $k !== 'updated_at' && (is_scalar($v) || $v === null)) $o[$k] = snap_h($v);
  return rtrim(strtr(base64_encode(json_encode($o)), '+/', '-_'), '=');
}
function snap_field(array $row): string { return '<input type="hidden" name="_snap" value="' . e(snap_make($row)) . '">'; }
function snap_read(string $s): ?array { $j = json_decode((string)base64_decode(strtr($s, '-_', '+/'), true), true); return is_array($j) ? $j : null; }
/**
 * מיזוג שלושה כיוונים. $snap = מה שהיה בטופס כשנפתח, $cur = מה שבמסד עכשיו, $new = מה שהוגש.
 * מחזיר [שדות לשמירה, שדות בהתנגשות, שדות ששונו ע"י אחרת ונשמרים כפי שהם]. בלי תצלום: שומרים את כל השדות ששונו (כמו קודם).
 */
function snap_merge(?array $snap, array $cur, array $new): array {
  $save = []; $conf = []; $theirs = [];
  foreach ($new as $k => $v) {
    if (snap_h($cur[$k] ?? '') === snap_h($v)) continue;                       // כבר זהה במסד
    if ($snap === null || !isset($snap[$k])) { $save[$k] = $v; continue; }
    $old = $snap[$k]; $curChanged = snap_h($cur[$k] ?? '') !== $old; $mine = snap_h($v) !== $old;
    if (!$curChanged) { if ($mine) $save[$k] = $v; }                              // אף אחד אחר לא שינה: שומרים את שלי
    elseif (!$mine) $theirs[] = $k;                                               // אחרת שינתה ואני לא נגעתי: הערך שלה נשאר
    else $conf[] = $k;                                                            // שתינו שינינו את אותו שדה
  }
  return [$save, $conf, $theirs];
}
/** מי ערכה לאחרונה (מיומן הפעולות) ומתי. */
function last_editor(string $entity, int $id): string {
  $q = db()->prepare("SELECT username, created_at FROM audit_log WHERE entity = ? AND entity_id = ? AND action NOT IN ('view') ORDER BY id DESC LIMIT 1"); $q->execute([$entity, (string)$id]); $r = $q->fetch();
  return $r ? $r['username'] . ' ב-' . date('H:i', strtotime($r['created_at'])) : 'מישהי אחרת';
}

/** אסימון חד-פעמי לטופס (מונע שליחה כפולה בלחיצה כפולה/רענון). */
function once_field(string $form): string {
  $t = bin2hex(random_bytes(8)); $_SESSION['once'][$form][$t] = time();
  if (count($_SESSION['once'][$form]) > 40) $_SESSION['once'][$form] = array_slice($_SESSION['once'][$form], -20, null, true);
  return '<input type="hidden" name="_once" value="' . $t . '">';
}
/** true אם האסימון תקף (ונצרך עכשיו). טפסים ישנים בלי אסימון מתקבלים (תאימות). */
function once_take(string $form): bool {
  $t = (string)($_POST['_once'] ?? ''); if ($t === '') return true;
  if (isset($_SESSION['once'][$form][$t])) { unset($_SESSION['once'][$form][$t]); return true; }
  return false;
}

/** נעילה לפעולה המונית (ייבוא, חיוב חודשי וכד'): רק אחת בכל רגע. הנעילה משתחררת בסוף הבקשה. */
function bulk_lock(string $name = 'alma_bulk'): bool {
  static $held = []; if (isset($held[$name])) return true;
  try { $r = db()->query('SELECT GET_LOCK(' . db()->quote('alma:' . $name) . ', 0)')->fetchColumn(); } catch (Throwable $t) { return true; }
  if ((int)$r === 1) { $held[$name] = true; return true; } return false;
}
function bulk_lock_or_fail(string $name = 'alma_bulk'): void { if (!bulk_lock($name)) fail_page(409, 'פעולה מרוכזת אחרת (ייבוא, חיוב או עדכון) רצה כרגע אצל מישהי אחרת. נסי שוב בעוד דקה.'); }

/** נוכחות: מי צופה בתיק/תלמידה עכשיו. */
function presence_touch(string $entity, int $id): void {
  $u = user(); if (!$u) return;
  try {
    db()->prepare('REPLACE INTO edit_presence (entity, entity_id, user_id, name, seen_at) VALUES (?,?,?,?,?)')->execute([$entity, $id, (int)$u['id'], mb_substr((string)($u['name'] ?: $u['username']), 0, 100), now()]);
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM edit_presence WHERE seen_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
  } catch (Throwable $t) {}
}
function presence_others(string $entity, int $id): array {
  $u = user(); try {
    $q = db()->prepare('SELECT name FROM edit_presence WHERE entity = ? AND entity_id = ? AND user_id <> ? AND seen_at >= ? ORDER BY name'); $q->execute([$entity, $id, (int)($u['id'] ?? 0), date('Y-m-d H:i:s', time() - 100)]);
    return array_values(array_unique($q->fetchAll(PDO::FETCH_COLUMN)));
  } catch (Throwable $t) { return []; }
}
function presence_text(array $names): string { return $names ? ('גם ' . implode(', ', $names) . (count($names) > 1 ? ' צופות' : ' צופה') . ' כאן עכשיו. כדאי לתאם כדי לא לדרוס שינויים.') : ''; }
function presence_box(string $entity, int $id): string {
  presence_touch($entity, $id); $t = presence_text(presence_others($entity, $id));
  return '<p class="presence' . ($t === '' ? ' hid' : '') . '" id="presence" data-url="presence.php?e=' . e($entity) . '&amp;id=' . $id . '" aria-live="polite">' . e($t) . '</p>';
}
