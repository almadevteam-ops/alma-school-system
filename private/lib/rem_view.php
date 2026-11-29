<?php /* תצוגת אזור התזכורות: משותפת לתיק גבייה ולכרטיס תלמידה (נטענת מ-rem_section) */ ?>
<?php sec_open('rem', 'תזכורות', $remAct ? $remAct . ' פעילות' : $remHint, $remAct ? '🔴' : '🔔'); ?>
<?php if (!rem_ready()): ?><p class="aptn">כדי להפעיל תזכורות יש להריץ "עדכון מסד נתונים" (תחזוקה).</p><?php else: ?>
<?php foreach ($rem as $r): $act = $r['status'] === 'active'; ?>
  <div class="rem<?= $act ? '' : ' rd' ?><?= $r['last_err'] !== '' ? ' rx' : '' ?>">
    <div class="rt"><span class="rb" aria-hidden="true">!!</span><b><?= e($r['title']) ?></b><span class="rw"><?= e(rem_when($r)) ?></span></div>
    <?php if ($r['body'] !== ''): ?><p class="rbd"><?= nl2br(e($r['body'])) ?></p><?php endif; ?>
    <div class="rm"><?php if ($act): ?><span>הבאה: <b><?= e(date_out($r['next_at'])) ?></b></span><?php else: ?><span><?= $r['status'] === 'off' ? 'בוטלה' : 'נשלחה' ?></span><?php endif; ?>
      <span>נוצרה ע"י <?= e((string)$r['who']) ?></span><?php if (rem_has_rcpt() && trim((string)($r['rcpt'] ?? '')) !== ''): ?><span>נשלחת אל: <?= e(rem_rcpt_names($r)) ?></span><?php endif; ?><?php if ($r['sent_count']): ?><span>נשלחה <?= (int)$r['sent_count'] ?> פעמים<?= $r['last_sent_at'] ? ' · לאחרונה ' . e(date_out($r['last_sent_at'])) : '' ?></span><?php endif; ?>
      <?php if ($r['last_err'] !== ''): ?><span class="er">⚠ לא נשלחה: <?= e($r['last_err']) ?></span><?php endif; ?></div>
    <?php if ($act): ?><form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pageId ?>"><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
      <button name="act" value="rem_now" class="sec">שלחי לי בדיקה</button> <button name="act" value="rem_off" class="dg" data-confirm="לבטל את התזכורת?">ביטול</button></form><?php endif; ?>
  </div>
<?php endforeach; if (!$rem) echo '<p class="mu">אין תזכורות לתיק הזה.</p>'; ?>
<form method="post" class="remf"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pageId ?>"><input type="hidden" name="act" value="rem_add">
  <h3>תזכורת חדשה</h3>
  <label>כותרת המייל<input name="title" maxlength="150" value="<?= e($defTitle) ?>" required></label>
  <label>תוכן המייל<textarea name="body" rows="4" maxlength="3000"><?= e($defBody) ?></textarea></label>
  <fieldset class="rk"><legend>מתי להזכיר?</legend>
    <label class="opt"><input type="radio" name="kind" value="once" checked> <span>פעם אחת בתאריך</span> <input type="date" name="date" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" min="<?= e(date('Y-m-d')) ?>"></label>
    <label class="opt"><input type="radio" name="kind" value="monthly"> <span>כל חודש ביום</span> <input type="number" name="dom" min="1" max="31" value="5" class="n3"> <span>עד תאריך (לא חובה)</span> <input type="date" name="until"></label>
  </fieldset>
  <?php if (rem_has_rcpt()): $ru = rem_users(); ?>
  <fieldset class="rk"><legend>למי לשלוח?</legend><input type="hidden" name="rcpt_form" value="1">
    <?php foreach ($ru as $uid => [$un, $um]): $self = $uid === (int)$u['id']; ?>
    <label class="opt"><input type="checkbox" name="rcpt[]" value="<?= $uid ?>"<?= $self && $um !== '' ? ' checked' : '' ?><?= $um === '' ? ' disabled' : '' ?>> <span><?= e($un) ?><?= $self ? ' (אני)' : '' ?></span> <?= $um !== '' ? '<bdi dir="ltr" class="mu">' . e($um) . '</bdi>' : '<span class="mu">אין כתובת מייל (אפשר להגדיר ב<a href="security.php">אבטחה</a>)</span>' ?></label>
    <?php endforeach; ?>
    <p class="mu">אפשר לבחור אחת או יותר: אותי, אחרות מהצוות, או שילוב. הכותרת תקבל סימני קריאה אדומים ❗❗ כדי שתבלוט בתיבת הדואר.</p>
  </fieldset>
  <?php elseif ($remMail): ?><p class="mu">התזכורת תישלח למייל שלך: <bdi dir="ltr"><?= e($remMail) ?></bdi>. הכותרת תקבל סימני קריאה אדומים ❗❗ כדי שתבלוט בתיבת הדואר.</p>
  <?php else: ?><p class="aptn">אין כתובת מייל בחשבון שלך, ולכן התזכורת לא תישלח. אפשר להגדיר אותה ב<a href="security.php">אבטחה</a>.</p><?php endif; ?>
  <button>יצירת תזכורת</button>
</form>
<?php endif; sec_close(); ?>
