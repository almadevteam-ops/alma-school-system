// קובץ סקריפט קטן (CSP מאפשר רק סקריפטים מהאתר עצמו, בלי inline).
// טפסי סינון עם class="auto": כל שינוי בשדה מחיל את הסינון מיד, בלי ללחוץ על כפתור.
(function () {
  'use strict';
  var KEY = 'alma_af';
  document.querySelectorAll('form.auto').forEach(function (f) {
    var t = null;
    function go(name) {
      try { sessionStorage.setItem(KEY, name || ''); } catch (e) {}
      if (typeof f.requestSubmit === 'function') f.requestSubmit(); else f.submit();
    }
    f.addEventListener('change', function (e) {
      var el = e.target;
      if (el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'radio') go('');
      else if (el.type === 'text' || el.type === 'search') { clearTimeout(t); go(el.name); }
    });
    f.addEventListener('input', function (e) {
      var el = e.target;
      if (el.tagName === 'INPUT' && (el.type === 'text' || el.type === 'search')) {
        clearTimeout(t); t = setTimeout(function () { go(el.name); }, 450);
      }
    });
  });
  // אחרי טעינה מחדש: מחזירים את הסמן לשדה הטקסט שבו הקלידו
  try {
    var n = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY);
    if (n) {
      var el = document.querySelector('form.auto input[name="' + n.replace(/"/g, '') + '"]');
      if (el) { el.focus(); var v = el.value; el.value = ''; el.value = v; }
    }
  } catch (e) {}

  // טופס עריכה: כפתור "שמירה" פעיל רק אחרי שינוי באחד השדות
  document.querySelectorAll('form.dirty').forEach(function (f) {
    var btn = f.querySelector('button.sv'); if (!btn) return;
    function snap() { var a = []; new FormData(f).forEach(function (v, k) { if (k !== '_t') a.push(k + '=' + v); }); return a.join('&'); }
    var base = snap();
    function upd() { btn.disabled = (snap() === base); }
    f.addEventListener('input', upd); f.addEventListener('change', upd);
    window.addEventListener('pageshow', upd);
    upd();
  });
  // תיבות סימון שמגלות שדות נלווים (ועדה, רגישות, הנחה)
  document.querySelectorAll('input[data-tg]').forEach(function (c) {
    var k = c.getAttribute('data-tg');
    function t() { document.querySelectorAll('[data-g=' + k + ']').forEach(function (x) { x.hidden = !c.checked; }); }
    c.addEventListener('change', t); t();
  });
  document.querySelectorAll('select[name=status]').forEach(function (sel) {
    var w = document.getElementById('lmwrap'); if (!w) return;
    sel.addEventListener('change', function () { w.hidden = sel.value !== 'left'; });
  });
  // שינוי סטטוס: מציגים ודורשים שדה סיבה
  document.querySelectorAll('select[data-orig]').forEach(function (sel) {
    var box = document.getElementById('stnote'); if (!box) return;
    var inp = box.querySelector('input');
    function st() { var ch = sel.value !== sel.getAttribute('data-orig'); box.hidden = !ch; inp.required = ch; }
    sel.addEventListener('change', st); st();
  });
  // ולידציה מיידית בעזיבת שדה: הודעה אדומה מתחת לשדה, וחסימת שמירה עד לתיקון. נבדק רק ערך שהוקלד ושונה מהקיים.
  function idOk(v) {
    v = v.replace(/\D/g, ''); if (v.length !== 9 || /^0+$/.test(v)) return false;
    var s = 0; for (var k = 0; k < 9; k++) { var n = +v[k] * (k % 2 + 1); s += n > 9 ? n - 9 : n; }
    return s % 10 === 0;
  }
  function phoneOk(v) {
    var d = v.replace(/\D/g, '');
    if (d.indexOf('00972') === 0) d = '0' + d.slice(5); else if (d.indexOf('972') === 0 && d.length >= 11) d = '0' + d.slice(3);
    else if (d.length === 9 && /^[57]/.test(d)) d = '0' + d; else if (d.length === 8 && /^[23489]/.test(d)) d = '0' + d;
    return /^0(5\d{8}|7\d{8}|[2-489]\d{7})$/.test(d);
  }
  var bound = [];
  function bind(el, test, required) {
    if (!el || el._bound) return; el._bound = true; required = required || el.required;
    var msg = document.createElement('span'); msg.className = 'fe'; msg.hidden = true; el.parentNode.appendChild(msg);
    var init = el.defaultValue;
    function chk() {
      var v = el.value.trim(), m = '';
      var empty = false;
      if (el.disabled || el.readOnly && !required) m = '';
      else if (required && v === '') empty = !(el.name === 'addr' && /^\s*(דירה|פנימיי?ה)(\s|$)/.test((document.querySelector('[name=city]') || {}).value || ''));   // שדה חובה ריק: רק צביעה באדום, בלי הודעה
      else if (v !== '' && v !== init) m = test ? test(v, el) : '';
      el.classList.toggle('bad', !!m || empty); msg.textContent = m; msg.hidden = !m; return !m && !empty;
    }
    el._chk = chk; bound.push(el);
    el.addEventListener('input', function () { if (el.classList.contains('bad')) chk(); });
    el.addEventListener('change', chk); el.addEventListener('blur', chk);
  }
  window.almaBind = bind;
  var firstBad = document.querySelector('form.dirty .bad'); if (firstBad) { firstBad.scrollIntoView({ block: 'center' }); }
  document.querySelectorAll('input[data-digits]').forEach(function (i) {
    i.addEventListener('input', function () { var v = i.value.replace(/\D/g, '').slice(0, 9); if (v !== i.value) i.value = v; });
    bind(i, function (v) { return idOk(v) ? '' : 'יש להקליד מספר זהות תקין'; });
  });
  ['phone', 'f_phone', 'm_phone'].forEach(function (n) { bind(document.querySelector('input[name=' + n + ']'), function (v) { return phoneOk(v) ? '' : 'יש להקליד מספר טלפון תקין (למשל 050-1234567)'; }); });
  bind(document.querySelector('input[name=email]'), function (v) { return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v) ? '' : 'יש להקליד כתובת מייל תקינה'; });
  bind(document.querySelector('input[name=house_no]'), function (v) { return /^\d{1,4}\s?[א-תA-Za-z]?(\s?[\/\-]\s?\d{1,4})?$/.test(v) ? '' : 'מספר בית לא תקין (למשל 12 או 12א)'; });
  document.querySelectorAll('form.dirty [required]').forEach(function (el) { bind(el, null, true); });
  document.querySelectorAll('form').forEach(function (f) {
    if (!f.querySelector('.dirty, input[data-digits], input[name=phone]') && !f.classList.contains('dirty')) return;
    f.addEventListener('submit', function (e) {
      var first = null;   // כל השדות הלא תקינים נצבעים יחד באדום; הפוקוס לראשון
      bound.forEach(function (el) { if (f.contains(el) && el._chk && !el._chk() && !first) first = el; });
      if (first) { e.preventDefault(); first.focus(); first.scrollIntoView({ block: 'center' }); }
    });
  });
  // הערות: שמירה פעילה רק כשיש טקסט, ומונה תווים
  document.querySelectorAll('form.nform').forEach(function (f) {
    var ta = f.querySelector('textarea'), btn = f.querySelector('button.ns'), c = f.querySelector('.cnt');
    if (!ta || !btn) return;
    function u() { btn.disabled = ta.value.trim() === ''; if (c) { var m = c.getAttribute('data-max'); c.textContent = ta.value.length + ' / ' + m + ' תווים'; c.classList.toggle('er', ta.value.length >= +m); } }
    ta.addEventListener('input', u); window.addEventListener('pageshow', u); u();
  });
  // העברה לארכיון: הכפתור פעיל רק אחרי סימון האישור
  document.querySelectorAll('form.arch').forEach(function (f) {
    var cb = f.querySelector('input[type=checkbox]'), b = f.querySelector('button');
    if (cb && b) { cb.addEventListener('change', function () { b.disabled = !cb.checked; }); b.disabled = !cb.checked; }
  });

  // עיר ← רחוב ← מספר בית: כל שדה נפתח רק אחרי שהקודם נבחר מהרשימה (רק כשהספרייה נטענה)
  (function () {
    var c = document.querySelector('input[data-geo=city]'), st = document.querySelector('input[data-geo=street]'), h = document.querySelector('input[data-geo=house]');
    if (!c || !st) return;
    var cityList = null, streetList = [];
    function nm(x) { return (x || '').replace(/\s+/g, ' ').trim(); }
    function fill(id, arr) {
      var dl = document.getElementById(id); if (!dl) return; dl.textContent = '';
      arr.forEach(function (n) { var o = document.createElement('option'); o.value = n; dl.appendChild(o); });
    }
    function get(url, cb) { fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : []; }).then(cb).catch(function () {}); }
    function lock(el, on, why) { if (!el) return; el.readOnly = on; el.classList.toggle('locked', on); if (on && why) el.title = why; else el.removeAttribute('title'); }
    function inList(list, v) { v = nm(v); return list.some(function (x) { return nm(x) === v; }); }
    // שדה מלא אף פעם לא ננעל (כדי לא לאבד נתונים קיימים); ננעלים רק שדות ריקים שאין להם עדיין תנאי מוקדם
    function sync() {
      if (cityList === null) return;
      var cityOk = inList(cityList, c.value), streetOk = inList(streetList, st.value);
      lock(st, !cityOk && st.value === '', 'קודם בוחרים עיר מהרשימה');
      lock(h, !streetOk && h && h.value === '', 'קודם בוחרים רחוב מהרשימה');
    }
    function ping(el) { el.dispatchEvent(new Event('input', { bubbles: true })); }
    var prevCity = nm(c.value), last = null;
    function loadStreets(cb) {
      var v = nm(c.value); if (v === last) { if (cb) cb(); return; } last = v;
      if (!v) { streetList = []; fill('geo-streets', []); sync(); if (cb) cb(); return; }
      get('/app/geo_lookup.php?t=streets&city=' + encodeURIComponent(v), function (a) { streetList = a; fill('geo-streets', a); sync(); if (cb) cb(); });
    }
    get('/app/geo_lookup.php?t=cities', function (a) { cityList = a; fill('geo-cities', a); loadStreets(sync); sync(); });
    c.addEventListener('input', sync);
    c.addEventListener('change', function () {
      var v = nm(c.value);
      if (inList(cityList || [], v) && v !== prevCity) { if (st.value !== '') { st.value = ''; ping(st); } if (h && h.value !== '') { h.value = ''; ping(h); } }
      prevCity = v; last = null; loadStreets();
    });
    st.addEventListener('input', sync); st.addEventListener('change', sync);
    var EXC = /^\s*(דירה|פנימיה|פנימייה)(\s|$)/;
    bind(c, function (v) { return cityList === null || EXC.test(v) || inList(cityList, v) ? '' : 'יש לבחור עיר מהרשימה'; });
    bind(st, function (v) { return cityList === null || EXC.test(v) || inList(streetList, v) ? '' : 'יש לבחור רחוב מהרשימה'; });
    sync();
  })();
  // כפתורים עם data-confirm: שואלים לפני מחיקה
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-confirm]') : null;
    if (b && !window.confirm(b.getAttribute('data-confirm'))) e.preventDefault();
  });
  document.addEventListener('click', function (e) {
    var c = e.target.closest ? e.target.closest('[data-copy]') : null;
    if (!c) return;
    var t = document.getElementById(c.getAttribute('data-copy'));
    if (!t) return;
    t.select();
    try { document.execCommand('copy'); c.textContent = '✓ הועתק'; } catch (x) { /* ignore */ }
  });
  function regLinks() {
    var w = document.getElementById('rwa'), m = document.getElementById('rma'), p = document.getElementById('rp'), r = document.getElementById('rm');
    if (!w || !m) return;
    function up() {
      var n = (p.value || '').replace(/\D/g, '');
      if (n.charAt(0) === '0') n = '972' + n.slice(1);
      w.href = n ? 'https://wa.me/' + n + '?text=' + w.getAttribute('data-wa') : '#';
      m.href = r.value ? 'mailto:' + encodeURIComponent(r.value) + '?subject=' + m.getAttribute('data-sub') + '&body=' + m.getAttribute('data-body') : '#';
    }
    p.addEventListener('input', up); r.addEventListener('input', up); up();
  }
  regLinks();
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-chk]') : null;
    if (!b) return;
    var on = b.getAttribute('data-on') === '1';
    document.querySelectorAll('input.' + b.getAttribute('data-chk')).forEach(function (c) { c.checked = on; });
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-print]') : null;
    if (b) window.print();
  });
  (function () {
    var more = document.getElementById('more'), list = document.querySelector('.ut.stu');
    if (!more || !list || !('IntersectionObserver' in window)) return;
    var busy = false, url = more.getAttribute('data-url');
    more.className = 'more';
    more.innerHTML = '<span class="mu">טוען עוד תלמידות…</span>';
    function load() {
      if (busy || !url) return;
      busy = true;
      fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) {
        var m = r.headers.get('X-More') === '1';
        return r.text().then(function (t) { return [m, t]; });
      }).then(function (a) {
        var tmp = document.createElement('div');
        tmp.innerHTML = a[1];
        while (tmp.firstChild) list.appendChild(tmp.firstChild);
        if (a[0]) { url = url.replace(/p=(\d+)/, function (_, n) { return 'p=' + (parseInt(n, 10) + 1); }); busy = false; io.observe(more); }
        else { more.remove(); }
      }).catch(function () { busy = false; more.innerHTML = '<a class="btn sec" href="' + url.replace('&chunk=1', '') + '">שגיאת טעינה – לחצו לנסות שוב</a>'; });
    }
    var io = new IntersectionObserver(function (en) { if (en[0].isIntersecting) { io.unobserve(more); load(); } }, { rootMargin: '600px' });
    io.observe(more);
  })();
  // הורים גרושים: מציגים ודורשים צירוף מסמך חתום
  document.querySelectorAll('select[name=marital]').forEach(function (sel) {
    var box = document.querySelector('[data-g=div]'); if (!box) return;
    var inp = box.querySelector('input[type=file]');
    function t() { var d = sel.value === 'divorced'; box.hidden = !d; if (inp) inp.required = d; }
    sel.addEventListener('change', t); t();
  });
  // תצוגה מקדימה של חלוקת תשלום בין החודשים
  (function () {
    var box = document.getElementById('pvbox'); if (!box) return;
    var f = box.previousElementSibling; if (!f || f.tagName !== 'FORM') return;
    var amt = f.querySelector('[name=amount]'), tg = f.querySelector('[name=target]'), fm = f.querySelector('[name=for_month]'), tmr = null;
    function fmt(n) { return Number(n).toLocaleString('he-IL', { maximumFractionDigits: 2 }) + ' ₪'; }
    function run() {
      if (tg.value !== 'tuition') { box.textContent = ''; return; }
      fetch(box.getAttribute('data-url') + '&amount=' + encodeURIComponent(amt.value) + '&for_month=' + encodeURIComponent(fm.value), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function (j) {
          if (!j.rows.length && !j.credit) { box.textContent = ''; return; }
          var t = 'החלוקה: ' + j.rows.map(function (x) { return x.m + ' ' + fmt(x.a) + (x.f ? ' (מראש)' : ''); }).join(' · ');
          if (j.surplus > 0.004) t += ' · יתרת זכות מעבר לשנה ' + fmt(j.surplus);
          box.textContent = t;
        }).catch(function () { box.textContent = ''; });
    }
    function sched() { clearTimeout(tmr); tmr = setTimeout(run, 250); }
    amt.addEventListener('input', sched); tg.addEventListener('change', sched); fm.addEventListener('change', sched);
  })();
  // דיוור: ספירת נמענים חיה בטופס, ושליחה בהדרגה עם התקדמות
  (function () {
    var f = document.getElementById('mailform');
    if (f) {
      var out = document.getElementById('mailn'), tmr = null;
      var run = function () {
        var p = new URLSearchParams();
        f.querySelectorAll('input[name="g[]"]:checked,input[name="c[]"]:checked').forEach(function (i) { p.append(i.name, i.value); });
        p.append('debt', f.elements.debt.value);
        fetch(f.getAttribute('data-url') + '&' + p.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          out.textContent = 'ההודעה תישלח ל-' + j.n + ' כתובות מייל' + (j.nomail ? ' (' + j.nomail + ' תלמידות בלי מייל תקין בכרטיס)' : '') + '.';
        }).catch(function () { out.textContent = ''; });
      };
      f.addEventListener('change', function () { clearTimeout(tmr); tmr = setTimeout(run, 200); }); run();
    }
    var box = document.getElementById('mailrun'); if (!box) return;
    var go = false, busy = false, pg = box.parentNode.querySelector('progress');
    var set = function (k, v) { var el = box.querySelector('[data-k=' + k + ']'); if (el) el.textContent = v; };
    var post = function (a) { var b = new URLSearchParams({ act: a, id: box.getAttribute('data-id'), _t: box.getAttribute('data-t') }); return fetch('mailing.php', { method: 'POST', credentials: 'same-origin', body: b }); };
    var step = function () {
      if (!go || busy) return; busy = true;
      post('step').then(function (r) { return r.json(); }).then(function (j) {
        busy = false; set('sent', j.sent); set('failed', j.failed); set('pending', j.pending);
        if (pg) pg.value = j.sent + j.failed;
        if (j.pending > 0 && go) { set('st', 'בשליחה'); setTimeout(step, 300); }
        else { go = false; set('st', j.pending > 0 ? 'נעצר' : 'הסתיים'); if (!j.pending) box.querySelectorAll('button[data-a]').forEach(function (x) { x.hidden = true; }); set('note', j.pending > 0 ? '' : 'הסתיים. ' + (j.failed ? 'חלק מהכתובות נכשלו – רענני את הדף לרשימה ולניסיון חוזר.' : 'כל ההודעות נשלחו.')); }
      }).catch(function () { busy = false; go = false; set('note', 'התקשורת נפסקה. לחצי "התחלת / המשך שליחה" כדי להמשיך מהמקום שבו עצרנו.'); });
    };
    box.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-a]'); if (!b) return;
      if (b.getAttribute('data-a') === 'start') { go = true; step(); }
      else { go = false; post('stop').then(function () { location.reload(); }); }
    });
    if (box.getAttribute('data-go') === '1') { go = true; step(); }
  })();
  // ===== קריאת ספח: פרסר (פונקציות טהורות; נבדק גם ב-node) =====
  /*SPACH:BEGIN*/
  var SP_MALE = /^(זכר|זבר|זכד|זר)$/, SP_FEM = /^(נקבה|נקבת|נקבא|נקב)$/;
  var SP_MONTHS = ['תשרי', 'חשון', 'חשוון', 'מרחשון', 'כסלו', 'טבת', 'שבט', 'אדר', 'ניסן', 'אייר', 'סיון', 'סיוון', 'תמוז', 'אב', 'אלול'];
  function spClean(t) { return String(t || '').replace(/[‎‏‪-‮]/g, '').trim(); }
  function spHebWord(t) { var h = t.replace(/[.,:;|!()\[\]_*~]/g, ''); return /^[א-ת'"׳״\-]+$/.test(h) ? h : ''; }
  function spDate(t) {
    var m = /(\d{1,2})\s?[.\/\-]\s?(\d{1,2})\s?[.\/\-]\s?(\d{4})/.exec(t); if (!m) return '';
    var d = +m[1], mo = +m[2], y = +m[3], dt = new Date(y, mo - 1, d);
    if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d || y < 1985 || dt > new Date()) return '';
    return y + '-' + ('0' + mo).slice(-2) + '-' + ('0' + d).slice(-2);
  }
  var SP_GEM = { 'ת': 400, 'ש': 300, 'ר': 200, 'ק': 100, 'צ': 90, 'פ': 80, 'ע': 70, 'ס': 60, 'נ': 50, 'מ': 40, 'ל': 30, 'כ': 20, 'י': 10, 'ט': 9, 'ח': 8, 'ז': 7, 'ו': 6, 'ה': 5, 'ד': 4, 'ג': 3, 'ב': 2, 'א': 1 };
  // שנה עברית כמו התשע"ו → 5776 (או 0 אם לא נראית כשנה)
  function spHebYear(t) {
    var h = t.replace(/[.,:;|!()\[\]_*~'"׳״]/g, ''); if (!/^התש[א-ת]{1,2}$/.test(h)) return 0;
    var n = 5000; for (var i = 1; i < h.length; i++) n += SP_GEM[h[i]] || 0;
    return n >= 5750 && n <= 5800 ? n : 0;
  }
  // תיקון ספרה בודדת בשנה הלועזית לפי השנה העברית (חודשים ינואר-אוגוסט: עברית-3760, אוקטובר-דצמבר: עברית-3761)
  function spFixYear(iso, hy) {
    if (!iso || !hy) return iso;
    var y = +iso.slice(0, 4), mo = +iso.slice(5, 7), ok = [hy - 3761, hy - 3760];
    if (ok.indexOf(y) >= 0) return iso;
    var want = mo <= 8 ? hy - 3760 : mo >= 10 ? hy - 3761 : 0; if (!want) return iso;
    var a = String(y), b = String(want), n = 0; for (var i = 0; i < 4; i++) if (a[i] !== b[i]) n++;
    return n === 1 ? want + iso.slice(4) : iso;
  }
  function spIsNameWord(h) {
    if (h.length < 2 || SP_MALE.test(h) || SP_FEM.test(h)) return false;
    if (/מעמד|ישראלית|אזרחות|התש|תשע|תשפ/.test(h) || /['"׳״]/.test(h) && h.length <= 5) return false;
    if (SP_MONTHS.indexOf(h.replace(/^ב/, '')) >= 0) return false;
    return true;
  }
  function spLev(a, b) { var p = [], i, j; for (j = 0; j <= b.length; j++) p[j] = j; for (i = 1; i <= a.length; i++) { var c = [i]; for (j = 1; j <= b.length; j++) c[j] = Math.min(p[j] + 1, c[j - 1] + 1, p[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1)); p = c; } return p[b.length]; }
  function spHamming(a, b) { if (a.length !== b.length) return 99; var n = 0; for (var i = 0; i < a.length; i++) if (a[i] !== b[i]) n++; return n; }
  // words: [{t,x0,y0,x1,y1}] (קואורדינטות של התמונה), W/H: מידות התמונה, exclude: ת"ז שלא נכללות (התלמידה/ההורים)
  function spParse(words, W, H, exclude) {
    exclude = exclude || [];
    var ws = [];
    words.forEach(function (w) { var t = spClean(w.t); if (t) ws.push({ t: t, x0: w.x0, y0: w.y0, x1: w.x1, y1: w.y1, cx: (w.x0 + w.x1) / 2, cy: (w.y0 + w.y1) / 2 }); });
    // שורות לפי גובה
    var hs = ws.map(function (w) { return w.y1 - w.y0; }).sort(function (a, b) { return a - b; }), mh = hs.length ? hs[Math.floor(hs.length / 2)] : 20;
    ws.sort(function (a, b) { return a.cy - b.cy; });
    var lines = [];
    ws.forEach(function (w) { var L = lines[lines.length - 1]; if (L && Math.abs(w.cy - L.cy) <= mh * 0.6) { L.w.push(w); L.cy = (L.cy * (L.w.length - 1) + w.cy) / L.w.length; } else lines.push({ cy: w.cy, w: [w] }); });
    var cands = [];
    lines.forEach(function (L) {
      var toks = L.w.sort(function (a, b) { return a.x0 - b.x0; }).filter(function (w) {
        var t = w.t.replace(/^[^\d]+|[^\d]+$/g, ''); return t !== '' && /^\d+$/.test(t) && !spDate(w.t);
      }).map(function (w) { return { d: w.t.replace(/\D/g, ''), w: w }; });
      var found = [];
      for (var i = 0; i < toks.length; i++) {
        var acc = '';
        for (var j = i; j < toks.length; j++) {
          if (j > i && toks[j].w.x0 - toks[j - 1].w.x1 > mh * 4) break;
          acc += toks[j].d; if (acc.length >= 9) break;
        }
        if (acc.length === 9) found.push({ s: acc, i: i, j: j, valid: idOk(acc) && !/^0+$/.test(acc) });
      }
      found.forEach(function (f) {
        var a = toks[f.i].w, b = toks[f.j].w;
        if (!f.valid && found.some(function (g) { return g.valid && !(g.j < f.i || g.i > f.j); })) return;   // מתחפפת עם תקינה
        cands.push({ s: f.s, valid: f.valid, x0: a.x0, x1: b.x1, y0: Math.min(a.y0, b.y0), y1: Math.max(a.y1, b.y1), cx: (a.x0 + b.x1) / 2, cy: (a.cy + b.cy) / 2 });
      });
    });
    var markers = [];
    ws.forEach(function (w) {
      if (!/מעמד/.test(w.t)) return;
      if (!markers.some(function (m) { return Math.abs(m.cy - w.cy) < H * 0.02 && Math.abs(m.cx - w.cx) < W * 0.25; })) markers.push(w);
    });
    var anyMarker = ws.filter(function (w) { return /מעמד|ישראלית|אזרחות/.test(w.t); });
    function hasStatus(c) { return anyMarker.some(function (m) { var dy = m.cy - c.cy; return dy >= -H * 0.012 && dy <= H * 0.085 && Math.abs(m.cx - c.cx) < W * 0.45; }); }
    var children = [], bad = [], seen = {}, skipped = 0;
    cands.forEach(function (c) {
      if (c.valid) {
        if (exclude.indexOf(c.s) >= 0) { if (!seen[c.s] && hasStatus(c)) { seen[c.s] = 1; skipped++; } return; }   // התלמידה עצמה/הורה: נספרת כבלוק אבל לא נשמרת
        if (seen[c.s] || !hasStatus(c)) return;
        seen[c.s] = 1;
        var inX = function (w) { return w.cx >= c.x0 - W * 0.05 && w.cx <= c.x0 + W * 0.42; };
        var nameWs = ws.filter(function (w) { return inX(w) && w.cy >= c.cy - H * 0.075 && w.cy <= c.cy + H * 0.012; }).map(function (w) { return { h: spHebWord(w.t), w: w }; }).filter(function (o) { return o.h && spIsNameWord(o.h); });
        var nl = []; nameWs.sort(function (a, b) { return a.w.cy - b.w.cy; }).forEach(function (o) { var L = nl[nl.length - 1]; if (L && Math.abs(o.w.cy - L.cy) <= H * 0.012) L.t.push(o); else nl.push({ cy: o.w.cy, t: [o] }); });
        if (nl.length >= 3) nl.pop();   // השורה הצמודה למספר הזהות היא שורת המין (גם אם נקראה משובשת)
        var strs = nl.map(function (L) { return L.t.sort(function (a, b) { return b.w.x1 - a.w.x1; }).map(function (o) { return o.h; }).join(' '); });
        var g = ''; ws.forEach(function (w) { if (g || !inX(w) || w.cy < c.cy - H * 0.06 || w.cy > c.cy + H * 0.03) return; var h = spHebWord(w.t); if (SP_MALE.test(h)) g = 'm'; else if (SP_FEM.test(h)) g = 'f'; });
        var dob = '', bd = 1e9, dw = null; ws.forEach(function (w) { if (!inX(w) || w.cy < c.cy - H * 0.012 || w.cy > c.cy + H * 0.07) return; var d = spDate(w.t); if (d && Math.abs(w.cy - c.cy) < bd) { bd = Math.abs(w.cy - c.cy); dob = d; dw = w; } });
        children.push({ idn: c.s, lines: strs, g: g, dob: dob, y: c.cy, x: c.cx, x0: c.x0 });
      } else if (hasStatus(c) && !cands.some(function (v) { return v.valid && Math.abs(v.cx - c.cx) < W * 0.05 && Math.abs(v.cy - c.cy) < H * 0.02; })) {
        bad.push({ s: c.s, x: c.cx, y: c.cy });
      }
    });
    var fam = {}; ws.forEach(function (w) { var h = spHebWord(w.t); if (h && spIsNameWord(h) && h.length >= 3) fam[h] = (fam[h] || 0) + 1; });
    children.sort(function (a, b) { return a.y - b.y || b.x - a.x; });
    return { fam: fam, children: children, bad: bad, skipped: skipped, markers: markers.length, anyValid: cands.filter(function (c) { return c.valid && exclude.indexOf(c.s) < 0; }).map(function (c) { return c.s; }) };
  }
  // מאחדת תוצאות של כמה ניסיונות קריאה (גרסאות עיבוד/עמודים) בהצבעה לכל שדה. ok = אפשר לשמור בלי התערבות.
  function spMerge(list) {
    var by = {}, order = [], M = 0, famAll = {}, SK = 0;
    function vote(o, k, v) { if (!v) return; o.v[k] = o.v[k] || {}; o.v[k][v] = (o.v[k][v] || 0) + 1; }
    function top(m) { var best = '', n = 0; for (var k in (m || {})) if (m[k] > n) { n = m[k]; best = k; } return best; }
    list.forEach(function (r) {
      M = Math.max(M, r.markers); SK = Math.max(SK, r.skipped || 0);
      for (var w in r.fam) famAll[w] = (famAll[w] || 0) + r.fam[w];
    });
    var famTop = '', fn_ = 0; for (var w in famAll) if (famAll[w] > fn_) { fn_ = famAll[w]; famTop = w; }
    if (fn_ < 3 * list.length) famTop = '';   // שם משפחה משותף מוכר רק אם חוזר מספיק (כותרת + בלוקים)
    list.forEach(function (r) {
      r.children.forEach(function (c) {
        var o = by[c.idn]; if (!o) { o = by[c.idn] = { idn: c.idn, v: {}, pos: { pi: c.pi || 0, x0: c.x0, y: c.y } }; order.push(c.idn); }
        var lines = c.lines.map(function (l) { return famTop ? l.split(' ').filter(function (x) { return x !== famTop; }).join(' ').trim() : l; }).filter(function (l) { return l; });
        if (famTop && c.lines.join(' ').split(' ').indexOf(famTop) < 0 && c.lines.length >= 2) lines = c.lines.slice(1);
        vote(o, 'fn', famTop ? lines.join(' ') : (c.lines.length >= 2 ? c.lines.slice(1).join(' ') : c.lines.join(' ')));
        if (!famTop && c.lines.length >= 2) vote(o, 'ln', c.lines[0]);
        vote(o, 'g', c.g); vote(o, 'dob', c.dob);
      });
    });
    var kids = order.map(function (k) { var o = by[k]; return { idn: k, ln: famTop || top(o.v.ln), fn: top(o.v.fn), g: top(o.v.g), dob: top(o.v.dob), pos: o.pos, dv: o.v.dob || {}, gv: o.v.g || {} }; });
    var bad = [];
    list.forEach(function (r) { r.bad.forEach(function (b) { if (!order.some(function (s) { return spHamming(s, b.s) <= 2 || spLev(s, b.s) <= 3; }) && bad.indexOf(b.s) < 0) bad.push(b.s); }); });
    return { children: kids, bad: bad, markers: M, skipped: SK, ok: kids.length > 0 && M > 0 && bad.length === 0 && kids.length + SK >= M };
  }
  // מאחדת תוצאות של עמודים שונים לאותה גרסת עיבוד
  function spCombine(list) {
    var o = { fam: {}, children: [], bad: [], skipped: 0, markers: 0, anyValid: [] };
    list.forEach(function (r) { o.children = o.children.concat(r.children); o.bad = o.bad.concat(r.bad); o.markers += r.markers; o.skipped += r.skipped || 0; o.anyValid = o.anyValid.concat(r.anyValid); for (var w in r.fam) o.fam[w] = (o.fam[w] || 0) + r.fam[w]; });
    return o;
  }
  /*SPACH:END*/
  // ===== קריאת ספח: הרצת OCR בדפדפן (ספריות מקומיות, בלי שירות חיצוני) + ממשק =====
  var SP_BASE = (document.currentScript && document.currentScript.src ? document.currentScript.src.replace(/app\.js(\?.*)?$/, '') : 'assets/');
  var spLoaded = {}, spWorker = null;
  function spLoad(src) {
    if (spLoaded[src]) return spLoaded[src];
    return spLoaded[src] = new Promise(function (res, rej) {
      var s = document.createElement('script'); s.src = SP_BASE + src; s.onload = res; s.onerror = function () { rej(new Error('טעינת ' + src + ' נכשלה')); }; document.head.appendChild(s);
    });
  }
  function spGetWorker(say) {
    if (spWorker) return spWorker;
    return spWorker = spLoad('vendor/tess/tesseract.min.js').then(function () {
      say('טוען את מנוע הקריאה (בפעם הראשונה לוקח כמה שניות)…');
      return window.Tesseract.createWorker('heb+eng', 1, {
        workerPath: SP_BASE + 'vendor/tess/worker.min.js', corePath: SP_BASE + 'vendor/tess/', langPath: SP_BASE + 'vendor/tess/lang/', gzip: false, workerBlobURL: false
      });
    }).then(function (w) { return w.setParameters({ tessedit_pageseg_mode: '11', preserve_interword_spaces: '1' }).then(function () { return w; }); });
  }
  function spFit(src, sw, sh, maxSide) {
    var k = Math.max(sw, sh) < maxSide * 0.8 ? maxSide * 0.8 / Math.max(sw, sh) : Math.min(1, maxSide / Math.max(sw, sh)), c = document.createElement('canvas'); c.width = Math.round(sw * k); c.height = Math.round(sh * k);
    var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(src, 0, 0, c.width, c.height); return c;
  }
  // קובץ (תמונה או PDF) → רשימת קנבסים (עמודים)
  function spCanvases(blob, mime, maxPages) {
    if (mime === 'application/pdf' || /\.pdf$/i.test(blob.name || '')) {
      return spLoad('vendor/pdf/pdf.min.js').then(function () {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = SP_BASE + 'vendor/pdf/pdf.worker.min.js';
        return blob.arrayBuffer();
      }).then(function (buf) { return window.pdfjsLib.getDocument({ data: buf, isEvalSupported: false }).promise; }).then(function (pdf) {
        var out = [], chain = Promise.resolve();
        for (var p = 1; p <= Math.min(pdf.numPages, maxPages || 4); p++) (function (n) {
          chain = chain.then(function () { return pdf.getPage(n); }).then(function (pg) {
            var v1 = pg.getViewport({ scale: 1 }), v = pg.getViewport({ scale: 2400 / Math.max(v1.width, v1.height) });
            var c = document.createElement('canvas'); c.width = Math.round(v.width); c.height = Math.round(v.height);
            return pg.render({ canvasContext: c.getContext('2d'), viewport: v }).promise.then(function () { out.push(c); });
          });
        })(p);
        return chain.then(function () { return out; });
      });
    }
    return createImageBitmap(blob).then(function (bm) { var c = spFit(bm, bm.width, bm.height, 2400); if (bm.close) bm.close(); return [c]; });
  }
  function spVariant(c, T) {
    var o = document.createElement('canvas'); o.width = c.width; o.height = c.height; var x = o.getContext('2d'); x.drawImage(c, 0, 0);
    var im = x.getImageData(0, 0, o.width, o.height), d = im.data;
    for (var i = 0; i < d.length; i += 4) { var l = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]; var v = T ? (l > T ? 255 : 0) : l; d[i] = d[i + 1] = d[i + 2] = v; }
    x.putImageData(im, 0, 0); return o;
  }
  function spWordsOf(data) {
    var out = [];
    function add(w) { if (w && w.text && w.bbox) out.push({ t: w.text, x0: w.bbox.x0, y0: w.bbox.y0, x1: w.bbox.x1, y1: w.bbox.y1 }); }
    if (data.words && data.words.length) data.words.forEach(add);
    else (data.blocks || []).forEach(function (b) { (b.paragraphs || []).forEach(function (p) { (p.lines || []).forEach(function (l) { (l.words || []).forEach(add); }); }); });
    return out;
  }
  // קוראת ספח: מחזירה {children, bad, ok}. say(טקסט) לעדכון התקדמות.
  function spRead(blobs, exclude, say) {
    var tried = [];
    return Promise.all(blobs.map(function (b) { return spCanvases(b, b.type); })).then(function (arr) { return [].concat.apply([], arr); }).then(function (pages) {
      return spGetWorker(say).then(function (w) {
        var variants = [110, 90, 0, 130], chain = Promise.resolve(), merged = null;
        variants.forEach(function (T, vi) {
          chain = chain.then(function () {
            if (merged && merged.ok && merged.children.every(function (k) { return k.dob; })) return;
            say('קורא את הספח… (שלב ' + (vi + 1) + ' מתוך ' + variants.length + ')');
            var per = [], c2 = Promise.resolve();
            pages.forEach(function (pg, pi) {
              c2 = c2.then(function () { var v = spVariant(pg, T); return w.recognize(v, {}, { blocks: true }); }).then(function (r) { var pr = spParse(spWordsOf(r.data), pg.width, pg.height, exclude); pr.children.forEach(function (c) { c.pi = pi; }); per.push(pr); });
            });
            return c2.then(function () { tried.push(spCombine(per)); merged = spMerge(tried); });
          });
        });
        return chain.then(function () { return spFill(w, pages, merged, say); });
      });
    });
  }
  // השלמת תאריך לידה ומין שחסרים: קריאה חוזרת של אזור הילד בלבד, בהגדלה
  function spFill(w, pages, merged, say) {
    var todo = merged.children.filter(function (k) { return k.pos && pages[k.pos.pi]; });
    if (!todo.length) return merged;
    say('בודקת תאריכי לידה ומין…');
    function add(m, v, n) { if (v) m[v] = (m[v] || 0) + (n || 1); }
    function top(m) { var best = '', n = 0; for (var k in m) if (m[k] > n) { n = m[k]; best = k; } return best; }
    var chain = w.setParameters({ tessedit_pageseg_mode: '6' });
    todo.forEach(function (k) {
      chain = chain.then(function () {
        var pg = pages[k.pos.pi], W = pg.width, H = pg.height;
        var x0 = Math.max(0, Math.round(k.pos.x0 - W * 0.05)), x1 = Math.min(W, Math.round(k.pos.x0 + W * 0.42)), y0 = Math.max(0, Math.round(k.pos.y - H * 0.065)), y1 = Math.min(H, Math.round(k.pos.y + H * 0.08));
        var cw = x1 - x0, ch = y1 - y0, sc = Math.min(3, 1800 / cw), cr = document.createElement('canvas'); cr.width = Math.round(cw * sc); cr.height = Math.round(ch * sc);
        var cx = cr.getContext('2d'); cx.fillStyle = '#fff'; cx.fillRect(0, 0, cr.width, cr.height); cx.drawImage(pg, x0, y0, cw, ch, 0, 0, cr.width, cr.height);
        var vs = [spVariant(cr, 110), spVariant(cr, 0), spVariant(cr, 140)], c2 = Promise.resolve(), hys = {}, boxes = [];
        vs.forEach(function (v) {
          c2 = c2.then(function () { return w.recognize(v, {}, { blocks: true }); }).then(function (r) {
            if (!r || !r.data) return;
            spWordsOf(r.data).forEach(function (o) {
              var t = spClean(o.t), d = spDate(t), hy = spHebYear(t), h = spHebWord(t);
              if (/\d[.\/\-]\d/.test(t) && t.replace(/\D/g, '').length >= 6 && o.x1 - o.x0 > 30) boxes.push({ v: v, o: o });
              if (d) add(k.dv, d, 1); if (hy) hys[hy] = 1;
              if (SP_MALE.test(h)) add(k.gv, 'm', 1); else if (SP_FEM.test(h)) add(k.gv, 'f', 1);
            });
          });
        });
        // קריאה צמודה של שורת התאריך עצמה (ספרות בלבד), בהגדלה
        c2 = c2.then(function () { return w.setParameters({ tessedit_pageseg_mode: '7', tessedit_char_whitelist: '0123456789.' }); });
        c2 = c2.then(function () {
          var seen = [], ch2 = Promise.resolve();
          boxes.forEach(function (b) {
            if (seen.some(function (s2) { return Math.abs(s2.y0 - b.o.y0) < 25 && Math.abs(s2.x0 - b.o.x0) < 60; })) return; seen.push(b.o);
            var pad = 12, bw = b.o.x1 - b.o.x0 + 2 * pad, bh = b.o.y1 - b.o.y0 + 2 * pad, k2 = Math.min(4, 110 / Math.max(10, b.o.y1 - b.o.y0));
            var src = b.v, t = document.createElement('canvas'); t.width = Math.round(bw * k2); t.height = Math.round(bh * k2);
            var tx = t.getContext('2d'); tx.fillStyle = '#fff'; tx.fillRect(0, 0, t.width, t.height); tx.drawImage(src, b.o.x0 - pad, b.o.y0 - pad, bw, bh, 0, 0, t.width, t.height);
            [0, 120, 150].forEach(function (T) { ch2 = ch2.then(function () { return w.recognize(T ? spVariant(t, T) : t, {}, { blocks: true }); }).then(function (r) { var tt = r && r.data && r.data.text ? r.data.text : ''; var d = spDate(tt.replace(/\s+/g, '')); if (d) add(k.dv, d, 1); }); });
          });
          return ch2;
        });
        c2 = c2.then(function () { return w.setParameters({ tessedit_pageseg_mode: '6', tessedit_char_whitelist: '' }); });
        return c2.then(function () {
          var hl = Object.keys(hys).map(Number), fixed = {};
          for (var d in k.dv) add(fixed, d, k.dv[d]);
          hl.forEach(function (hy) { for (var d in fixed) { var y = +d.slice(0, 4); if (y === hy - 3760 || y === hy - 3761) fixed[d] += 1; } });
          k.dob = top(fixed); k.g = top(k.gv) || k.g;
        });
      });
    });
    return chain.then(function () { return w.setParameters({ tessedit_pageseg_mode: '11' }); }).then(function () { return merged; });
  }
    window.__spach = { parse: spParse, merge: spMerge, read: spRead, tools: { load: spLoad, worker: spGetWorker, canvases: spCanvases, variant: spVariant, words: spWordsOf } };

  // ---- ממשק: אזור קריאת ספח בטופס תלמידה חדשה ובכרטיס ----
  function spEsc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function spInitBox(box) {
    var stat = box.querySelector('.spstat'), man = box.querySelector('.spman'), rowsEl = box.querySelector('.sprows'), hid = box.querySelector('.sphid') || document.createElement('div'), srcIn = box.querySelector('input[name=sp_src]');
    var form = box.closest('form') || document.querySelector('form[data-spform]');
    var mode = box.getAttribute('data-mode'), busy = false;
    function say(t, cls) { stat.className = 'spstat' + (cls ? ' ' + cls : ''); stat.textContent = t; }
    function exclude() {
      var ex = []; ['idn', 'f_id', 'm_id'].forEach(function (n) { var el = document.querySelector('form.dirty [name=' + n + ']'); if (el && el.value) ex.push(el.value.replace(/\D/g, '')); });
      (box.getAttribute('data-exclude') || '').split(',').forEach(function (x) { if (x) ex.push(x); }); return ex;
    }
    function rowHtml(i, k) {
      return '<tr class="sprow"><td><input name="sp[' + i + '][fn]" maxlength="60" placeholder="שם פרטי" value="' + spEsc(k.fn) + '" data-f="fn"></td>' +
        '<td><input name="sp[' + i + '][ln]" maxlength="60" placeholder="שם משפחה" value="' + spEsc(k.ln) + '" data-f="ln"></td>' +
        '<td><input name="sp[' + i + '][idn]" maxlength="9" inputmode="numeric" dir="ltr" placeholder="ת״ז" value="' + spEsc(k.idn) + '" data-f="idn"></td>' +
        '<td><input name="sp[' + i + '][dob]" type="date" dir="ltr" value="' + spEsc(k.dob) + '" data-f="dob"></td>' +
        '<td><select name="sp[' + i + '][g]" data-f="g"><option value="">—</option><option value="f"' + (k.g === 'f' ? ' selected' : '') + '>נקבה</option><option value="m"' + (k.g === 'm' ? ' selected' : '') + '>זכר</option></select></td>' +
        '<td><button type="button" class="btn sec" data-spdel>הסרה</button></td></tr>';
    }
    function renumber() {
      var n = 0; rowsEl.querySelectorAll('tr.sprow').forEach(function (tr) { tr.querySelectorAll('[data-f]').forEach(function (el) { el.name = 'sp[' + n + '][' + el.getAttribute('data-f') + ']'; }); n++; });
    }
    function showManual(rows, msg, cls, srcVal) {
      hid.textContent = ''; if (srcIn) srcIn.value = srcVal || 'manual';
      rowsEl.innerHTML = ''; var tb = document.createElement('table'); tb.innerHTML = '<tbody>' + (rows.length ? rows : [{ fn: '', ln: '', idn: '', dob: '', g: '' }]).map(function (k, i) { return rowHtml(i, k); }).join('') + '</tbody>';
      rowsEl.appendChild(tb); man.hidden = false; if (msg) say(msg, cls || 'er'); validateRows(false);
    }
    function validateRows(strict) {
      var ok = true;
      rowsEl.querySelectorAll('tr.sprow').forEach(function (tr) {
        var idn = tr.querySelector('[data-f=idn]'), fn = tr.querySelector('[data-f=fn]'), v = idn.value.replace(/\D/g, ''), any = v || fn.value.trim();
        var badId = any && !(v.length === 9 && idOk(v) && !/^0+$/.test(v)); var badFn = any && !fn.value.trim();
        if (strict || idn.classList.contains('bad') || v.length === 9) idn.classList.toggle('bad', !!badId);
        if (strict) fn.classList.toggle('bad', !!badFn);
        if (badId || badFn) ok = false;
      });
      return ok;
    }
    function applyResult(res) {
      var kids = res.children.map(function (k) { return k; });
      if (res.ok) {
        var names = kids.map(function (k) { return (k.fn + ' ' + k.ln).trim() || k.idn; }).join(', ');
        if (mode === 'card') {
          say('נקראו ' + kids.length + ' אחים/אחיות: ' + names + '. שומר…');
          var fd = new FormData(); fd.append('_t', box.getAttribute('data-t')); fd.append('student_id', box.getAttribute('data-sid')); fd.append('json', '1'); fd.append('src', 'ocr');
          kids.forEach(function (k, i) { ['idn', 'ln', 'fn', 'dob', 'g'].forEach(function (f) { fd.append('sp[' + i + '][' + f + ']', k[f]); }); });
          fetch('leads_save.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
            say(j.msg + ' אפשר לתקן כל פרט בטבלה.', j.bad && j.bad.length ? 'er' : 'ok'); setTimeout(function () { location.href = 'student.php?id=' + box.getAttribute('data-sid') + '&open=leads,docs'; }, 1500);
          }).catch(function () { showManual(kids, 'שגיאה בקריאת הנתונים, נא לשלוח צילום ברור יותר או להקליד ידנית.'); });
        } else {
          showManual(kids, 'נקראו ' + kids.length + ' אחים/אחיות. אפשר לתקן כל פרט לפני השמירה; הם יישמרו יחד עם התלמידה.', 'ok', 'ocr');
        }
        return;
      }
      var need = (res.markers || 0) - (res.skipped || 0);
      if (kids.length && !(res.bad && res.bad.length) && need > kids.length) showManual(kids, 'נקראו ' + kids.length + ' מתוך ' + need + ' אחים/אחיות שנראים בספח. אפשר להוסיף את החסרים ולשמור.', 'er');
      else showManual(kids, 'שגיאה בקריאת הנתונים, נא לשלוח צילום ברור יותר או להקליד ידנית.');
    }
    function run(blobs) {
      if (busy) return; busy = true; man.hidden = true; hid.textContent = '';
      say('קורא את הספח…');
      spRead(blobs, exclude(), function (t) { say(t); }).then(applyResult).catch(function (e) {
        if (window.console) console.error(e); showManual([], 'שגיאה בקריאת הנתונים, נא לשלוח צילום ברור יותר או להקליד ידנית.');
      }).then(function () { busy = false; });
    }
    var fin = box.querySelector('input[type=file][data-spfile]');
    if (fin) fin.addEventListener('change', function () { if (fin.files && fin.files.length) run(Array.prototype.slice.call(fin.files)); else { hid.textContent = ''; say(''); } });
    (mode === 'card' ? document.querySelectorAll('[data-spach]') : []).forEach(function (b) {
      b.addEventListener('click', function () {
        say('מוריד את הקובץ…');
        fetch(b.getAttribute('data-spach'), { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('http'); return r.blob(); }).then(function (bl) { run([bl.type ? bl : new Blob([bl], { type: b.getAttribute('data-mime') || '' })]); }).catch(function () { say('הורדת הקובץ נכשלה.', 'er'); });
      });
    });
    if (mode === 'card') {
      var ar = /[?&]autoread=([\d,]+)/.exec(location.search);
      if (ar) {
        try { history.replaceState(null, '', location.href.replace(/([?&])autoread=[\d,]+&?/, '$1').replace(/[?&]$/, '')); } catch (e) { }
        var urls = ar[1].split(',').map(function (id) { return 'file.php?id=' + id + '&dl=1'; });
        say('מוריד את הקבצים…');
        Promise.all(urls.map(function (u) { return fetch(u, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('http'); return r.blob(); }); })).then(function (bls) { run(bls); }).catch(function () { say('הורדת הקובץ נכשלה.', 'er'); });
      }
    }
    var opn = box.querySelector('[data-spopen]'); if (opn) opn.addEventListener('click', function () { showManual([], ''); opn.hidden = true; });
    var add = box.querySelector('[data-spadd]');
    if (add) add.addEventListener('click', function () {
      var tb = rowsEl.querySelector('tbody'); if (!tb) { showManual([], ''); return; }
      var tr = document.createElement('tbody'); tr.innerHTML = rowHtml(0, { fn: '', ln: '', idn: '', dob: '', g: '' }); tb.appendChild(tr.firstChild); renumber();
    });
    rowsEl.addEventListener('click', function (e) { var b = e.target.closest('[data-spdel]'); if (!b) return; b.closest('tr').remove(); renumber(); });
    rowsEl.addEventListener('input', function (e) { if (e.target.dataset.f === 'idn') e.target.value = e.target.value.replace(/\D/g, '').slice(0, 9); if (e.target.classList.contains('bad')) validateRows(false); });
    rowsEl.addEventListener('blur', function () { validateRows(true); }, true);
    // חסימת שליחה רק על שורות ידניות שהוקלדו ולא תקינות (שורה ריקה מתעלמים)
    var f2 = man.tagName === 'FORM' ? man : box.closest('form'); if (f2) f2.addEventListener('submit', function (e) {
      if (man.hidden) return;
      rowsEl.querySelectorAll('tr.sprow').forEach(function (tr) { var a = tr.querySelector('[data-f=idn]').value, b = tr.querySelector('[data-f=fn]').value; if (!a.trim() && !b.trim()) tr.remove(); }); renumber();
      if (!validateRows(true)) { e.preventDefault(); e.stopImmediatePropagation(); var first = rowsEl.querySelector('.bad'); if (first) { first.focus(); first.scrollIntoView({ block: 'center' }); } }
    }, true);
  }
  document.querySelectorAll('.spbox').forEach(spInitBox);
})();

/* תפריטי הניווט (ניהול / תחזוקה): פתיחת אחד סוגרת את האחר; לחיצה מחוץ לתפריט או Escape סוגרות */
(function () {
  var menus = function () { return document.querySelectorAll('header.top details.menu'); };
  document.addEventListener('toggle', function (e) {
    var t = e.target; if (!t || !t.classList || !t.classList.contains('menu') || !t.open) return;
    menus().forEach(function (m) { if (m !== t) m.open = false; });
  }, true);
  document.addEventListener('click', function (e) {
    menus().forEach(function (m) { if (m.open && !m.contains(e.target)) m.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') menus().forEach(function (m) { m.open = false; });
  });
})();

// תקציב: ייבוא תנועות מקובץ PDF (רשימת העברות / תנועות עו"ש). הקריאה נעשית בדפדפן (pdf.js), והשרת מקבל רק שורות מסודרות לתצוגה מקדימה.
(function () {
  var form = document.querySelector('form[data-bpdf]'); if (!form) return;
  var BASE = (document.currentScript && document.currentScript.src ? document.currentScript.src.replace(/app\.js(\?.*)?$/, '') : 'assets/');
  var loading = null;
  function load() {
    if (window.pdfjsLib) return Promise.resolve();
    return loading || (loading = new Promise(function (res, rej) {
      var s = document.createElement('script'); s.src = BASE + 'vendor/pdf/pdf.min.js'; s.onload = res; s.onerror = function () { rej(new Error('טעינת קורא ה-PDF נכשלה')); }; document.head.appendChild(s);
    }));
  }
  var HDR = [
    [/^תאריך( ביצוע| פעולה| חיוב| עסקה)?$/, 'd'], [/^(שם|מוטב|שם מוטב|שם המוטב|שם הספק|ספק)$/, 'n'], [/^(תיאור|תאור|פרטים|פירוט|הפעולה|פעולה|תיאור הפעולה)$/, 'e'],
    [/^(אסמכתה|אסמכתא|אסמ'|מס' אסמכתא)$/, 'r'], [/^סכום( הפעולה)?$/, 'a'], [/^(חובה|בחובה)$/, 'db'], [/^(זכות|בזכות)$/, 'cr'], [/^(חשבון|יתרה|תאריך ערך|ערך|פרטי חשבון)$/, 'x']
  ];
  function hdrKey(t) { t = t.replace(/[:‎‏‪-‮]/g, '').trim(); for (var i = 0; i < HDR.length; i++) if (HDR[i][0].test(t)) return HDR[i][1]; return null; }
  // פריטי טקסט של עמוד → שורות של "תאים" (פריטים סמוכים מאוחדים)
  function pageLines(items) {
    var it = items.filter(function (i) { return i.str && i.str.trim() !== ''; }).map(function (i) { return { s: i.str.replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, ''), x: i.transform[4], y: i.transform[5], w: i.width || 0, h: Math.abs(i.height || i.transform[3] || 10) }; });
    it.sort(function (a, b) { return b.y - a.y || b.x - a.x; });
    var lines = [];
    it.forEach(function (i) { var L = lines[lines.length - 1]; if (L && Math.abs(L.y - i.y) <= 3) L.items.push(i); else lines.push({ y: i.y, items: [i] }); });
    lines.forEach(function (L) {
      L.items.sort(function (a, b) { return (b.x + b.w) - (a.x + a.w); });
      var cells = [];
      L.items.forEach(function (i) {
        var c = cells[cells.length - 1];
        if (c && c.l - (i.x + i.w) <= Math.max(7, i.h * 0.6)) { c.s += ' ' + i.s.trim(); c.l = Math.min(c.l, i.x); }
        else cells.push({ s: i.s.trim(), r: i.x + i.w, l: i.x });
      });
      L.cells = cells;
    });
    return lines;
  }
  function col(cols, c) {   // העמודה שהתא נמצא בה: חפיפה, ואם אין – הקרובה ביותר
    var best = null, bo = 0;
    cols.forEach(function (k) { var o = Math.min(c.r, k.r + 6) - Math.max(c.l, k.l - 6); if (o > bo) { bo = o; best = k; } });
    if (best) return best;
    var bd = 1e9; cols.forEach(function (k) { var d = Math.abs((c.l + c.r) / 2 - (k.l + k.r) / 2); if (d < bd) { bd = d; best = k; } }); return best;
  }
  function amount(t) {
    if (!t) return null; t = String(t).trim(); var neg = /^\(.*\)$/.test(t) || /-\s*$/.test(t) || /^-/.test(t);
    var m = t.replace(/[^\d.]/g, ''); if (!/^\d+(\.\d+)?$/.test(m)) return null;
    return neg ? -parseFloat(m) : parseFloat(m);
  }
  function parse(pages) {
    var recs = [], cols = null, last = null, lastY = null;
    pages.forEach(function (lines) {
      last = null;
      lines.forEach(function (L) {
        var hs = L.cells.map(function (c) { return [c, hdrKey(c.s)]; }).filter(function (p) { return p[1]; });
        if (hs.length >= 3 && hs.some(function (p) { return p[1] === 'd'; })) { cols = hs.map(function (p) { return { k: p[1], l: p[0].l, r: p[0].r, seen: 0 }; }); last = null; return; }
        if (!cols) return;
        var f = {}; L.cells.forEach(function (c) { var k = col(cols, c); if (k) f[k.k] = (f[k.k] ? f[k.k] + ' ' : '') + c.s; });
        var dm = f.d && f.d.match(/(\d{1,2})[\/. ](\d{1,2})[\/. ](\d{4}|\d{2})/);
        if (dm) { last = { d: dm[0], n: f.n || '', e: f.e || '', r: f.r || '', a: f.a || '', db: f.db || '', cr: f.cr || '' }; lastY = L.y; recs.push(last); }
        else if (last && lastY - L.y <= 22 && !(f.a || f.db || f.cr)) { ['n', 'e', 'r'].forEach(function (k) { if (f[k]) last[k] = (last[k] ? last[k] + ' ' : '') + f[k]; }); lastY = L.y; }
        else last = null;
      });
    });
    var ledger = cols && cols.some(function (k) { return k.k === 'db' || k.k === 'cr'; });
    var out = [];
    recs.forEach(function (r) {
      var amt, inc = 0;
      if (ledger) { var db = amount(r.db), cr = amount(r.cr); if (cr !== null && cr !== 0) { amt = Math.abs(cr); inc = 1; } else if (db !== null && db !== 0) amt = Math.abs(db); else return; }
      else { var a = amount(r.a); if (a === null) return; amt = Math.abs(a); }
      var n = (r.n || '').trim(), e = (r.e || '').trim(); if (n === '') { n = e; e = ''; }
      out.push({ d: r.d, n: n, e: e, r: (r.r || '').trim(), a: amt, t: inc ? 'in' : 'out' });
    });
    return out;
  }
  function readPdf(file) {
    return load().then(function () {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = BASE + 'vendor/pdf/pdf.worker.min.js';
      return file.arrayBuffer();
    }).then(function (buf) { return window.pdfjsLib.getDocument({ data: buf, isEvalSupported: false }).promise; }).then(function (pdf) {
      var pages = [], chain = Promise.resolve();
      for (var p = 1; p <= Math.min(pdf.numPages, 60); p++) (function (n) {
        chain = chain.then(function () { return pdf.getPage(n); }).then(function (pg) { return pg.getTextContent(); }).then(function (tc) { pages.push(pageLines(tc.items)); });
      })(p);
      return chain.then(function () { return parse(pages); });
    });
  }
  var msg = document.getElementById('bpdf-msg');
  function say(t) { if (msg) msg.textContent = t; }
  form.addEventListener('submit', function (e) {
    var fi = form.querySelector('input[type=file]'), all = fi && fi.files ? Array.prototype.slice.call(fi.files) : [];
    var pdfs = all.filter(function (f) { return /\.pdf$/i.test(f.name); }), rest = all.filter(function (f) { return !/\.pdf$/i.test(f.name); });
    if (!pdfs.length) return;       // xlsx / csv בלבד – שליחה רגילה לשרת (כמה קבצים יחד)
    e.preventDefault(); var rows = [], chain = Promise.resolve();
    pdfs.forEach(function (f, i) {
      chain = chain.then(function () { say('קורא PDF ' + (i + 1) + ' מתוך ' + pdfs.length + '…'); return readPdf(f); }).then(function (r) { rows = rows.concat(r); });
    });
    chain.then(function () {
      if (!rows.length) { say('לא זוהו תנועות ב-' + (pdfs.length > 1 ? 'קבצי ה-PDF' : 'קובץ ה-PDF') + '. ודאי שאלה PDF של רשימת העברות או תנועות חשבון (עם עמודות תאריך וסכום/חובה/זכות).'); return; }
      form.querySelector('[name=act]').value = 'import'; form.querySelector('[name=rows]').value = JSON.stringify(rows);
      if (rest.length && window.DataTransfer) { var dt = new DataTransfer(); rest.forEach(function (f) { dt.items.add(f); }); fi.files = dt.files; } else fi.disabled = true;
      form.submit();
    }).catch(function (err) { say('קריאת ה-PDF נכשלה: ' + (err && err.message ? err.message : err)); });
  });
})();

// שמירה אוטומטית בטבלת תנועות התקציב: כל שינוי בקטגוריה / חשבונית / קבלה נשמר מיד בשרת
(function () {
  var form = document.querySelector('form.autosave'); if (!form) return;
  var st = form.querySelector('.asv'), base = st ? st.textContent : '', timer = null;
  function say(t, cls) { if (!st) return; st.textContent = t; st.className = 'asv ' + (cls || 'mu'); clearTimeout(timer); if (cls !== 'er') timer = setTimeout(function () { st.textContent = base; st.className = 'asv mu'; }, 6000); }
  form.addEventListener('submit', function (e) { e.preventDefault(); });
  function post(body) { return fetch(form.getAttribute('action') || location.href, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }); }
  function upload(inp) {
    var box = inp.closest('.bdu'), f = inp.files && inp.files[0]; if (!f) return;
    var fd = new FormData(); fd.set('_t', form.querySelector('[name=_t]').value); fd.set('act', 'doc_up'); fd.set('id', box.dataset.tx); fd.set('k', box.dataset.k); fd.set('file', f);
    say('מעלה את הקובץ…'); inp.disabled = true;
    post(fd).then(function (x) {
      inp.disabled = false; inp.value = ''; if (!x.ok || !x.j.ok) { say('ההעלאה נכשלה: ' + ((x.j && x.j.msg) || 'נסי שוב'), 'er'); return; }
      var t = document.createElement('span'); t.innerHTML = x.j.html; while (t.firstChild) box.insertBefore(t.firstChild, box.querySelector('.bdup'));
      var cb = box.closest('td').querySelector('input[type=checkbox]'); if (cb) cb.checked = true; say('✓ הקובץ הועלה ונשמר', 'ok');
    }).catch(function () { inp.disabled = false; say('ההעלאה נכשלה: אין חיבור לשרת.', 'er'); });
  }
  form.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.bdx'); if (!b) return; e.preventDefault();
    if (!window.confirm('להסיר את הקובץ?')) return;
    var fd = new FormData(); fd.set('_t', form.querySelector('[name=_t]').value); fd.set('act', 'doc_del'); fd.set('doc', b.dataset.doc);
    post(fd).then(function (x) { if (x.ok && x.j.ok) { b.closest('.bdf').remove(); say('✓ הקובץ הוסר', 'ok'); } else say('ההסרה נכשלה', 'er'); }).catch(function () { say('ההסרה נכשלה: אין חיבור לשרת.', 'er'); });
  });
  form.addEventListener('change', function (e) {
    var el = e.target, m = /^(cat|inv|rec|paid|unit)\[(\d+)\]$/.exec(el.name || '');
    if (el.type === 'file' && el.closest('.bdu')) { upload(el); return; }
    if (!m) return;
    var f = m[1] === 'cat' ? 'c' : (m[1] === 'unit' ? 'u' : m[1]), v = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value, row = el.closest('tr');
    var learn = form.querySelector('[name=learn]'), body = new URLSearchParams();
    body.set('_t', form.querySelector('[name=_t]').value); body.set('act', 'qsave'); body.set('id', m[2]); body.set('f', f); body.set('v', v); if (learn && learn.checked) body.set('learn', '1');
    if (m[1] === 'inv' || m[1] === 'rec') { var bu = el.closest('td') && el.closest('td').querySelector('.bdu'); if (bu) bu.classList.toggle('on', el.checked); }
    el.disabled = true; say('שומר…');
    fetch(form.getAttribute('action') || location.href, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (x) {
        el.disabled = false; if (!x.ok || !x.j.ok) { say('השמירה נכשלה: ' + ((x.j && x.j.msg) || 'נסי לרענן את הדף'), 'er'); return; }
        if (f === 'c' && row) row.classList.toggle('unm', v === '');
        say('✓ ' + x.j.msg + (x.j.applied ? ' (לרענון הרשימה: ' : ''), 'ok');
        if (x.j.applied) { var a = document.createElement('a'); a.href = location.href; a.textContent = 'רענון'; st.appendChild(a); st.appendChild(document.createTextNode(')')); }
      }).catch(function () { el.disabled = false; say('השמירה נכשלה: אין חיבור לשרת. נסי שוב.', 'er'); });
  });
})();

// רישום Service Worker – מאפשר "התקנה" של המערכת כאפליקציה בטלפון
// תקציב › לתשלום: זיהוי אוטומטי של חשבונית (PDF או תמונה) בדפדפן – ספק, מספר עוסק, תאריך, סכום, מספר חשבונית ופרטי בנק. הכול ניתן לתיקון לפני שמירה.
(function () {
  var forms = document.querySelectorAll('form[data-inv]'); if (!forms.length) return;
  Array.prototype.forEach.call(forms, function (form, idx) {
  var fi = form.querySelector('input[type=file]'), msg = form.querySelector('.inv-msg') || document.getElementById('inv-msg'), BASE = (document.currentScript && document.currentScript.src ? document.currentScript.src.replace(/app\.js(\?.*)?$/, '') : 'assets/');
  var ld = {}, wk = null;
  function say(t) { if (msg) msg.textContent = t; }
  function load(src) { return ld[src] || (ld[src] = new Promise(function (res, rej) { var s = document.createElement('script'); s.src = BASE + src; s.onload = res; s.onerror = function () { rej(new Error('טעינה נכשלה')); }; document.head.appendChild(s); })); }
  function worker() {
    return wk || (wk = load('vendor/tess/tesseract.min.js').then(function () {
      say('טוען את מנוע הקריאה (בפעם הראשונה לוקח כמה שניות)…');
      return window.Tesseract.createWorker('heb+eng', 1, { workerPath: BASE + 'vendor/tess/worker.min.js', corePath: BASE + 'vendor/tess/', langPath: BASE + 'vendor/tess/lang/', gzip: false, workerBlobURL: false });
    }).then(function (w) { return w.setParameters({ tessedit_pageseg_mode: '6', preserve_interword_spaces: '1' }).then(function () { return w; }); }));
  }
  function clean(t) { return t.replace(/[‎‏‪-‮⁦-⁩]/g, ''); }
  function pdfText(file) {
    return load('vendor/pdf/pdf.min.js').then(function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = BASE + 'vendor/pdf/pdf.worker.min.js'; return file.arrayBuffer(); })
      .then(function (b) { return window.pdfjsLib.getDocument({ data: b, isEvalSupported: false }).promise; }).then(function (pdf) {
        var out = [], chain = Promise.resolve();
        for (var p = 1; p <= Math.min(pdf.numPages, 3); p++) (function (n) {
          chain = chain.then(function () { return pdf.getPage(n); }).then(function (pg) { return pg.getTextContent().then(function (tc) { return { pg: pg, tc: tc }; }); }).then(function (o) {
            var it = o.tc.items.filter(function (i) { return i.str && i.str.trim() !== ''; }).map(function (i) { return { s: clean(i.str), x: i.transform[4], y: i.transform[5] }; });
            it.sort(function (a, b) { return Math.abs(a.y - b.y) > 3 ? b.y - a.y : b.x - a.x; });
            var lines = [], cur = null, cy = null;
            it.forEach(function (i) { if (cy === null || Math.abs(i.y - cy) > 3) { cur = []; lines.push(cur); cy = i.y; } cur.push(i.s); });
            out.push(lines.map(function (l) { return l.join(' '); }).join('\n'));
          });
        })(p);
        return chain.then(function () { return out.join('\n'); });
      });
  }
  function ocr(file) {
    var img = file.type && file.type.indexOf('image') === 0 ? createImageBitmap(file) : load('vendor/pdf/pdf.min.js').then(function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = BASE + 'vendor/pdf/pdf.worker.min.js'; return file.arrayBuffer(); }).then(function (b) { return window.pdfjsLib.getDocument({ data: b, isEvalSupported: false }).promise; }).then(function (pdf) { return pdf.getPage(1); }).then(function (pg) {
      var v1 = pg.getViewport({ scale: 1 }), v = pg.getViewport({ scale: 2200 / Math.max(v1.width, v1.height) }), c = document.createElement('canvas'); c.width = Math.round(v.width); c.height = Math.round(v.height);
      return pg.render({ canvasContext: c.getContext('2d'), viewport: v }).promise.then(function () { return c; });
    });
    return Promise.all([img, worker()]).then(function (r) {
      var src = r[0], k = Math.min(1, 2200 / Math.max(src.width, src.height)), c = document.createElement('canvas'); c.width = Math.round(src.width * k); c.height = Math.round(src.height * k);
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(src, 0, 0, c.width, c.height);
      say('מזהה טקסט מהתמונה…'); return r[1].recognize(c);
    }).then(function (res) { return clean(res.data.text || ''); });
  }
  function ocrCanvas(src) {
    return worker().then(function (w) { say('מזהה טקסט מהתמונה…'); return w.recognize(src); }).then(function (res) { return clean(res.data.text || ''); });
  }
  function num(s) { s = s.replace(/[^\d.,]/g, ''); if (/,\d{2}$/.test(s) && s.indexOf('.') < 0) s = s.replace(/\./g, '').replace(',', '.'); else s = s.replace(/,/g, ''); var n = parseFloat(s); return isNaN(n) ? null : n; }
  function amounts(l) { var m = l.match(/\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?|\d+\.\d{1,2}/g) || [], c = l.match(/(?:₪|ש"ח|שח|ש״ח|NIS)\s*\d+(?:\.\d{1,2})?|\d+(?:\.\d{1,2})?\s*(?:₪|ש"ח|שח|ש״ח|NIS)/g) || []; return m.concat(c).map(num).filter(function (n) { return n !== null && n > 0; }); }
  function iso(d, m, y) { y = +y; if (y < 100) y += 2000; d = +d; m = +m; if (m < 1 || m > 12 || d < 1 || d > 31 || y < 2000 || y > 2100) return ''; return y + '-' + ('0' + m).slice(-2) + '-' + ('0' + d).slice(-2); }
  function extract(t) {
    var lines = t.split(/\n/).map(function (l) { return l.replace(/\s+/g, ' ').trim(); }).filter(Boolean), r = {}, flat = lines.join('\n');
    var m = flat.match(/(?:עוסק(?: מורשה)?|ע\.?\s?מ\.?|ח\.?\s?פ\.?|מס'? ?עוסק|VAT|Tax ?ID)[^\d\n]{0,18}(\d{8,9})/i) || flat.match(/(\d{8,9})[^\d\n]{0,12}(?:עוסק|ע\.מ|ח\.פ)/);
    if (m) r.biz = m[1];
    m = flat.match(/(?:חשבונית(?: מס)?(?: ?\/ ?קבלה)?|קבלה|Invoice)[^\d\n]{0,14}(?:מס(?:'|פר)?\.?|No\.?|#)?\s*:?\s*(\d{3,12})/i); if (m && m[1] !== r.biz) r.ref = m[1];
    var ds = []; (flat.match(/\b\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}\b/g) || []).forEach(function (x) { var p = x.split(/[\/.\-]/), v = iso(p[0], p[1], p[2]); if (v) ds.push(v); });
    if (ds.length) r.date = ds[0]; if (ds.length > 1) { var due = lines.filter(function (l) { return /לתשלום עד|תאריך (?:פירעון|תשלום)|שוטף|Due/i.test(l); }); if (due.length) { var dm = due[0].match(/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/); if (dm) r.due = iso(dm[1], dm[2], dm[3]); } }
    var best = null, kw = /(?:סה"?כ|סך הכל|סכום|יתרה)[^\n]*(?:לתשלום|כולל|מע"?מ|לחיוב)|לתשלום|total|amount due|סה"?כ|סך הכל/i;
    lines.forEach(function (l, li) { if (kw.test(l) && !/לפני מע|לתשלום עד|תאריך/.test(l)) { var am = amounts(l); if (!am.length && lines[li + 1]) am = amounts(lines[li + 1]); if (!am.length && li && lines[li - 1]) am = amounts(lines[li - 1]); am.forEach(function (a) { if (best === null || a > best) best = a; }); } });
    if (best === null) { var all = []; lines.forEach(function (l) { all = all.concat(amounts(l)); }); if (all.length) best = Math.max.apply(null, all); }
    if (best !== null) r.total = best;
    var skip = /חשבונית|קבלה|מקור|העתק|עותק|תאריך|טלפון|טל[׳'.]|פקס|כתובת|עוסק|ח\.פ|דף|לכבוד|לקוח|www|@|http|invoice|receipt|original|סה"?כ|מע"?מ|לתשלום|תיאור|בנק|סניף|חשבון|פירוט|\d{3,}/i, sup = '', top = lines.slice(0, 14);
    top.forEach(function (l) { if (!sup && /בע["״'']?מ|ltd|inc\b|שותפות|עמותה|מלכ"ר/i.test(l) && l.length <= 70) sup = l.replace(/\s*(?:עוסק|ח\.?פ).*$/, '').trim(); });
    for (var i = 0; i < top.length && !sup; i++) { if (!skip.test(top[i]) && /[\u05d0-\u05eaA-Za-z]{2,}/.test(top[i]) && top[i].length <= 60) sup = top[i]; }
    if (sup) r.supplier = sup;
    m = flat.match(/בנק[^\d\n]{0,10}(\d{2,3})/); if (m) r.bank = m[1]; m = flat.match(/סניף[^\d\n]{0,8}(\d{3,4})/); if (m) r.branch = m[1]; m = flat.match(/(?:ח-ן|חשבון|ח\.ן|חן|Account)[^\d\n]{0,10}(\d{5,12})/i); if (m) r.account = m[1];
    return r;
  }
  function setv(n, v) { var el = form.elements[n]; if (el && v !== undefined && v !== '' && v !== null && (String(el.value).trim() === '' || el.getAttribute('data-auto'))) { el.value = v; el.setAttribute('data-auto', '1'); return true; } return false; }
  form.addEventListener('input', function (e) { if (e.isTrusted && e.target.removeAttribute) e.target.removeAttribute('data-auto'); });
  function clearAuto() { Array.prototype.forEach.call(form.querySelectorAll('[data-auto]'), function (el) { if (el.tagName === 'INPUT' || el.tagName === 'SELECT') el.value = ''; el.removeAttribute('data-auto'); }); }
  function suggest(r) {
    var fd = new FormData(); fd.append('_t', form.elements['_t'].value); fd.append('act', 'suggest'); fd.append('supplier', form.elements['supplier'].value); fd.append('biz_id', form.elements['biz_id'].value);
    return fetch(form.getAttribute('action') || location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (j) {
      if (!j || !j.ok) return; setv('category', j.category); setv('unit', j.unit); setv('bank', j.bank); setv('branch', j.branch); setv('account', j.account);
    }).catch(function () {});
  }
  if (idx === 0) window.__almaInv = { load: load, extract: extract, ocrCanvas: ocrCanvas, clean: clean, BASE: BASE, token: function () { return form.elements['_t'].value; }, action: function () { return form.getAttribute('action') || location.pathname; } };
  if (!fi) return;
  fi.addEventListener('change', function () {
    var f = fi.files && fi.files[0]; if (!f) return; say('קורא את החשבונית…');
    var isPdf = /pdf/i.test(f.type) || /\.pdf$/i.test(f.name);
    clearAuto();
    (isPdf ? pdfText(f) : Promise.resolve('')).then(function (t) { var r = extract(t); if (r.total !== undefined && r.biz && r.supplier) return r; return ocr(f).then(function (t2) { var o = extract(t2); Object.keys(o).forEach(function (k) { if (r[k] === undefined || r[k] === '') r[k] = o[k]; }); return r; }).catch(function () { return r; }); }).then(function (r) {
      var got = 0;
      got += setv('supplier', r.supplier) ? 1 : 0; got += setv('biz_id', r.biz) ? 1 : 0; got += setv('ref', r.ref) ? 1 : 0; got += setv('inv_date', r.date) ? 1 : 0; got += setv('due_date', r.due) ? 1 : 0; got += setv('total', r.total !== undefined ? r.total.toFixed(2) : '') ? 1 : 0;
      setv('bank', r.bank); setv('branch', r.branch); setv('account', r.account);
      return suggest(r).then(function () { say(got ? 'הפרטים זוהו אוטומטית – נא לבדוק ולתקן לפי הצורך, ואז לבחור אם שולמה.' : 'לא הצלחתי לזהות פרטים בקובץ. אפשר למלא ידנית.'); });
    }).catch(function () { say('הזיהוי האוטומטי נכשל. אפשר למלא ידנית.'); });
  });
  });
})();

// תקציב › לתשלום: שמירה אוטומטית של סימון למס"ב וסכום לתשלום, ופעולות על חשבונית
(function () {
  var f = document.querySelector('form.payq'); if (!f) return;
  var st = f.querySelector('.asv');
  function say(t, ok) { if (st) { st.textContent = t; st.className = 'asv ' + (ok ? 'ok' : 'er'); } }
  function post(id, k, v) {
    var fd = new FormData(); fd.append('_t', f.elements['_t'].value); fd.append('act', 'qs'); fd.append('id', id); fd.append('f', k); fd.append('v', v);
    return fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return { ok: false, msg: 'שגיאה' }; }); }).then(function (j) { say(j.ok ? 'נשמר ✓' : (j.msg || 'השמירה נכשלה'), j.ok); return j; }).catch(function () { say('השמירה נכשלה', false); });
  }
  f.addEventListener('change', function (e) {
    var el = e.target, m = /^(mv|pn)\[(\d+)\]$/.exec(el.name || ''); if (!m) return;
    post(m[2], m[1] === 'mv' ? 'masav' : 'pay_now', m[1] === 'mv' ? (el.checked ? '1' : '0') : el.value).then(function (j) { if (j && j.ok && m[1] === 'mv') setTimeout(function () { location.reload(); }, 400); });
  });
  var a = document.getElementById('payact');
  f.addEventListener('submit', function (e) { e.preventDefault(); });
  f.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.payb') : null; if (!b || !a) return;
    if (b.getAttribute('data-confirm') && !window.confirm(b.getAttribute('data-confirm'))) return;
    var id = b.getAttribute('data-id'), act = b.getAttribute('data-act'), pn = f.elements['pn[' + id + ']'];
    a.elements['act'].value = act; a.elements['id'].value = id; a.elements['amount'].value = pn ? pn.value : ''; a.submit();
  });
})();

// תקציב מול ביצוע: שמירה אוטומטית של תקציב שנתי לקטגוריה וחישוב מחדש של השורה
(function () {
  var f = document.querySelector('form.planf'); if (!f) return;
  var st = f.querySelector('.asv');
  function say(t, ok) { if (st) { st.textContent = t; st.className = 'asv ' + (ok ? 'ok' : 'er'); } }
  function fmt(n) { return '₪' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  f.addEventListener('submit', function (e) { e.preventDefault(); });
  f.addEventListener('change', function (e) {
    var el = e.target; if (el.name !== 'pl') return;
    var tr = el.closest('tr'), spent = parseFloat(tr.getAttribute('data-spent')) || 0, v = parseFloat(String(el.value).replace(/,/g, '')) || 0;
    var fd = new FormData(); fd.append('_t', f.elements['_t'].value); fd.append('act', 'set'); fd.append('y', f.getAttribute('data-y')); fd.append('unit', f.getAttribute('data-unit')); fd.append('cat', el.getAttribute('data-cat')); fd.append('amount', el.value);
    fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) { say(j.msg || 'השמירה נכשלה', false); return; }
      say('נשמר ✓', true);
      var pc = v > 0 ? spent / v * 100 : null, bar = tr.querySelector('.pl-bar'), left = tr.querySelector('.pl-left');
      tr.className = 'plr' + (pc === null ? '' : pc >= 100 ? ' over' : pc >= 80 ? ' warn' : '');
      if (left) left.textContent = v > 0 ? fmt(v - spent) : '—';
      if (bar) bar.innerHTML = pc === null ? '' : '<div class="bgb pl"><i class="w' + Math.max(1, Math.min(100, Math.round(pc))) + (pc >= 100 ? ' over' : pc >= 80 ? ' warn' : '') + '"></i><span class="n">' + Math.round(pc) + '%</span></div>';
    }).catch(function () { say('השמירה נכשלה', false); });
  });
})();

// שליחה בוואטסאפ: אחרי הכנת ההודעה פותחים את וואטסאפ אוטומטית
(function () {
  var a = document.getElementById('waopen'); if (!a || !a.getAttribute('data-auto')) return;
  setTimeout(function () { location.href = a.href; }, 500);
})();

// כניסה: מונע לחיצה כפולה על "כניסה" / "אישור" (שליחת קוד במייל לוקחת כמה שניות)
(function () {
  var f = document.querySelector('.card.login form'); if (!f) return;
  f.addEventListener('submit', function () { var b = f.querySelector('button:not(.sec)'); if (b) setTimeout(function () { b.disabled = true; }, 0); });
})();

// תנועות: כשנפתחת עריכה, השורה בעריכה נגללת למרכז המסך
(function () { var r = document.getElementById('edrow'); if (r && r.scrollIntoView) r.scrollIntoView({ block: 'center' }); })();

(function () { if ('serviceWorker' in navigator) window.addEventListener('load', function () { navigator.serviceWorker.register('/app/sw.js', { scope: '/app/' }).catch(function () {}); }); })();

// ייבוא טלפונים: "סימון הכול"
(function () { var a = document.getElementById('phall'); if (!a) return; a.addEventListener('change', function () { document.querySelectorAll('input.phc').forEach(function (c) { c.checked = a.checked; }); }); })();

// תקציב › לתשלום: קובץ אחד עם הרבה חשבוניות. הדפדפן קורא כל עמוד, מחלק לחשבוניות, ושומר כל חשבונית כקובץ PDF נפרד.
(function () {
  var go = document.getElementById('bulk-go'); if (!go) return;
  var fi = document.getElementById('bulk-file'), msg = document.getElementById('bulk-msg'), out = document.getElementById('bulk-out'), act = document.getElementById('bulk-act'), sum = document.getElementById('bulk-sum');
  var pages = [], groups = [], busy = false;
  function say(t) { msg.textContent = t; }
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt !== undefined) e.textContent = txt; return e; }
  function A() { return window.__almaInv; }
  function sizeCanvas(w, h, max) { var k = Math.min(1, max / Math.max(w, h)); var c = document.createElement('canvas'); c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k)); return c; }
  function toJpeg(c) { return new Promise(function (res) { c.toBlob(function (b) { b.arrayBuffer().then(function (ab) { res(new Uint8Array(ab)); }); }, 'image/jpeg', 0.8); }); }
  function thumb(c) { var t = sizeCanvas(c.width, c.height, 220); t.getContext('2d').drawImage(c, 0, 0, t.width, t.height); return t.toDataURL('image/jpeg', 0.6); }
  function pdfPageText(pg) {
    return pg.getTextContent().then(function (tc) {
      var it = tc.items.filter(function (i) { return i.str && i.str.trim() !== ''; }).map(function (i) { return { s: A().clean(i.str), x: i.transform[4], y: i.transform[5] }; });
      it.sort(function (a, b) { return Math.abs(a.y - b.y) > 3 ? b.y - a.y : b.x - a.x; });
      var lines = [], cur = null, cy = null;
      it.forEach(function (i) { if (cy === null || Math.abs(i.y - cy) > 3) { cur = []; lines.push(cur); cy = i.y; } cur.push(i.s); });
      return lines.map(function (l) { return l.join(' '); }).join('\n');
    });
  }
  // הוספת עמוד: JPEG לשמירה, תמונה קטנה לתצוגה, וטקסט לזיהוי (מ-PDF או ב-OCR לעמוד סרוק)
  function addPage(c, text) {
    var p = { w: c.width, h: c.height, thumb: thumb(c), text: text || '' };
    return toJpeg(c).then(function (u8) { p.jpg = u8; if (p.text.replace(/\s/g, '').length >= 25) return p; return A().ocrCanvas(c).then(function (t) { p.text = t; return p; }); }).then(function (pp) { pp.ext = A().extract(pp.text); pages.push(pp); });
  }
  function readFile(f, n, N) {
    var isPdf = /pdf/i.test(f.type) || /\.pdf$/i.test(f.name);
    if (!isPdf) { return createImageBitmap(f).then(function (b) { var c = sizeCanvas(b.width, b.height, 2000), x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height); say('קורא קובץ ' + n + ' מתוך ' + N + '…'); return addPage(c, ''); }); }
    return A().load('vendor/pdf/pdf.min.js').then(function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = A().BASE + 'vendor/pdf/pdf.worker.min.js'; return f.arrayBuffer(); })
      .then(function (b) { return window.pdfjsLib.getDocument({ data: b, isEvalSupported: false }).promise; }).then(function (pdf) {
        var chain = Promise.resolve();
        for (var i = 1; i <= pdf.numPages; i++) (function (no) {
          chain = chain.then(function () { say('קורא עמוד ' + no + ' מתוך ' + pdf.numPages + (N > 1 ? ' (קובץ ' + n + ')' : '') + '…'); return pdf.getPage(no); }).then(function (pg) {
            return pdfPageText(pg).then(function (t) {
              var v1 = pg.getViewport({ scale: 1 }), k = Math.min(3, 2000 / Math.max(v1.width, v1.height)), v = pg.getViewport({ scale: k }), c = document.createElement('canvas'); c.width = Math.round(v.width); c.height = Math.round(v.height);
              var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
              return pg.render({ canvasContext: x, viewport: v }).promise.then(function () { return addPage(c, t); });
            });
          });
        })(i);
        return chain;
      });
  }
  // חלוקה לחשבוניות: עמוד חדש פותח חשבונית אם יש בו מספר חשבונית אחר, עוסק אחר, או סכום כשלחשבונית הנוכחית כבר יש סכום. עמוד בלי סימנים מצטרף לקודם.
  function field(e) { return { supplier: e.supplier || '', biz: e.biz || '', ref: e.ref || '', date: e.date || '', due: e.due || '', total: e.total !== undefined ? String(e.total) : '' }; }
  function mergeV(a, b) { Object.keys(b).forEach(function (k) { if (a[k] === '' ) a[k] = b[k]; }); if (b.total && (!a.total || parseFloat(b.total) > parseFloat(a.total))) a.total = b.total; return a; }
  function split() {
    groups = []; var cur = null;
    pages.forEach(function (p, i) {
      var e = p.ext, cont = /(?:עמוד|דף|page)\s*[2-9]\b|\b[2-9]\s*(?:\/|מתוך|of)\s*\d/i.test(p.text);
      var start = i === 0 || (!cont && ((e.ref && e.ref !== cur.v.ref) || (e.biz && cur.v.biz && e.biz !== cur.v.biz) || (e.total !== undefined && cur.v.total && !e.ref && !e.biz)));
      if (start) { cur = { pages: [i], v: field(e), inc: true, state: 'unpaid', category: '', unit: '', descr: '', bank: '', branch: '', account: '', st: '' }; groups.push(cur); }
      else { cur.pages.push(i); mergeV(cur.v, field(e)); }
    });
  }
  function selectOf(srcId, val, key, g) { var s = document.createElement('select'); s.innerHTML = document.getElementById(srcId).innerHTML; s.value = val || ''; s.dataset.k = key; return s; }
  function inp(label, key, val, type, wide) { var l = el('label', wide ? 'wide' : ''); l.appendChild(document.createTextNode(label)); var i = el('input'); i.dataset.k = key; i.value = val || ''; if (type) i.type = type; if (key === 'total') i.setAttribute('inputmode', 'decimal'); l.appendChild(i); return l; }
  function syncDom() {
    Array.prototype.forEach.call(out.querySelectorAll('.bk'), function (row, gi) {
      var g = groups[gi]; if (!g) return; g.inc = row.querySelector('.bk-inc').checked;
      Array.prototype.forEach.call(row.querySelectorAll('[data-k]'), function (i) { var k = i.dataset.k; if (k === 'state' || k === 'category' || k === 'unit' || k === 'descr') g[k] = i.value; else g.v[k] = i.value; });
    });
  }
  function draw() {
    out.innerHTML = '';
    groups.forEach(function (g, gi) {
      var row = el('div', 'bk' + (g.st === 'ok' ? ' done' : '') + (g.st === 'err' ? ' bad' : '')), top = el('div', 'bk-top');
      var cb = el('label', 'chk'); var c = el('input', 'bk-inc'); c.type = 'checkbox'; c.checked = g.inc; c.disabled = g.st === 'ok'; cb.appendChild(c); cb.appendChild(document.createTextNode(' חשבונית ' + (gi + 1) + ' · עמוד' + (g.pages.length > 1 ? 'ים ' + (g.pages[0] + 1) + '–' + (g.pages[g.pages.length - 1] + 1) : ' ' + (g.pages[0] + 1)))); top.appendChild(cb);
      var st = el('span', 'bk-st ' + (g.st === 'ok' ? 'ok' : (g.st === 'err' ? 'er' : 'mu')), g.msg || ''); top.appendChild(st); row.appendChild(top);
      var body = el('div', 'bk-body'), th = el('img', 'bk-th'); th.src = pages[g.pages[0]].thumb; th.alt = 'תצוגה מקדימה'; body.appendChild(th);
      var fg = el('div', 'bk-f');
      fg.appendChild(inp('ספק', 'supplier', g.v.supplier)); fg.appendChild(inp('מספר עוסק', 'biz', g.v.biz)); fg.appendChild(inp('מספר חשבונית', 'ref', g.v.ref));
      fg.appendChild(inp('תאריך חשבונית', 'date', g.v.date, 'date')); fg.appendChild(inp('לתשלום עד', 'due', g.v.due, 'date')); fg.appendChild(inp('סכום כולל ₪', 'total', g.v.total));
      var lc = el('label'); lc.appendChild(document.createTextNode('קטגוריה')); lc.appendChild(selectOf('bulk-cats', g.category, 'category')); fg.appendChild(lc);
      var lu = el('label'); lu.appendChild(document.createTextNode('יחידה')); lu.appendChild(selectOf('bulk-units', g.unit, 'unit')); fg.appendChild(lu);
      var ls = el('label'); ls.appendChild(document.createTextNode('האם שולמה?')); var ss = document.createElement('select'); ss.dataset.k = 'state'; ss.innerHTML = '<option value="unpaid">לא שולמה (תישאר ב"לתשלום")</option><option value="paid">שולמה (תעבור להוצאות)</option>'; ss.value = g.state; ls.appendChild(ss); fg.appendChild(ls);
      fg.appendChild(inp('תיאור', 'descr', g.descr, '', true)); body.appendChild(fg); row.appendChild(body);
      var ac = el('div', 'bk-ac');
      if (gi > 0 && g.st !== 'ok') { var m = el('button', 'sec', 'חיבור לחשבונית הקודמת'); m.type = 'button'; m.dataset.op = 'merge'; m.dataset.g = gi; ac.appendChild(m); }
      if (g.pages.length > 1 && g.st !== 'ok') { var s = el('button', 'sec', 'פיצול לעמודים נפרדים'); s.type = 'button'; s.dataset.op = 'split'; s.dataset.g = gi; ac.appendChild(s); }
      row.appendChild(ac); out.appendChild(row);
    });
    act.hidden = !groups.length; var n = groups.filter(function (g) { return g.st !== 'ok'; }).length; sum.textContent = groups.length ? 'זוהו ' + groups.length + ' חשבוניות ב-' + pages.length + ' עמודים.' : '';
  }
  function suggestAll() {
    var chain = Promise.resolve();
    groups.forEach(function (g) { chain = chain.then(function () {
      var fd = new FormData(); fd.append('_t', A().token()); fd.append('act', 'suggest'); fd.append('supplier', g.v.supplier); fd.append('biz_id', g.v.biz);
      return fetch(A().action(), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j || !j.ok) return; if (!g.category) g.category = j.category || ''; if (!g.unit) g.unit = j.unit || ''; g.bank = j.bank || ''; g.branch = j.branch || ''; g.account = j.account || ''; if (!g.v.supplier && j.supplier) g.v.supplier = j.supplier;
      }).catch(function () {});
    }); });
    return chain;
  }
  // כתיבת PDF מתמונות JPEG (עמוד לכל תמונה), בלי ספריות חיצוניות
  function makePdf(imgs) {
    var enc = new TextEncoder(), parts = [], off = 0, xref = [];
    function put(x) { var u = typeof x === 'string' ? enc.encode(x) : x; parts.push(u); off += u.length; }
    function obj(n, head, stream) { xref[n] = off; put(n + ' 0 obj\n' + head + (stream ? '\nstream\n' : '\nendobj\n')); if (stream) { put(stream); put('\nendstream\nendobj\n'); } }
    put('%PDF-1.4\n'); var N = imgs.length, kids = [];
    for (var i = 0; i < N; i++) kids.push((3 + i * 3) + ' 0 R');
    obj(1, '<< /Type /Catalog /Pages 2 0 R >>'); obj(2, '<< /Type /Pages /Kids [' + kids.join(' ') + '] /Count ' + N + ' >>');
    imgs.forEach(function (im, i) {
      var pw = 595, ph = Math.round(pw * im.h / im.w * 100) / 100, b = 3 + i * 3, cs = 'q ' + pw + ' 0 0 ' + ph + ' 0 0 cm /Im0 Do Q';
      obj(b, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + pw + ' ' + ph + '] /Resources << /XObject << /Im0 ' + (b + 2) + ' 0 R >> >> /Contents ' + (b + 1) + ' 0 R >>');
      obj(b + 1, '<< /Length ' + cs.length + ' >>', enc.encode(cs));
      obj(b + 2, '<< /Type /XObject /Subtype /Image /Width ' + im.w + ' /Height ' + im.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + im.jpg.length + ' >>', im.jpg);
    });
    var xo = off, total = 3 + N * 3; put('xref\n0 ' + total + '\n0000000000 65535 f \n');
    for (var n = 1; n < total; n++) put(('0000000000' + xref[n]).slice(-10) + ' 00000 n \n');
    put('trailer\n<< /Size ' + total + ' /Root 1 0 R >>\nstartxref\n' + xo + '\n%%EOF');
    return new Blob(parts, { type: 'application/pdf' });
  }
  function saveOne(g) {
    var v = g.v, fd = new FormData();
    fd.append('_t', A().token()); fd.append('act', 'bulk_add'); fd.append('supplier', v.supplier); fd.append('biz_id', v.biz); fd.append('ref', v.ref); fd.append('inv_date', v.date); fd.append('due_date', v.due); fd.append('total', v.total);
    fd.append('category', g.category); fd.append('unit', g.unit); fd.append('descr', g.descr); fd.append('bank', g.bank); fd.append('branch', g.branch); fd.append('account', g.account); fd.append('state', g.state);
    fd.append('file', makePdf(g.pages.map(function (i) { return pages[i]; })), ((v.supplier || 'invoice').replace(/[^֐-׿A-Za-z0-9 _-]/g, '').trim() || 'invoice') + '.pdf');
    return fetch(A().action(), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }).then(function (x) {
      if (x.ok && x.j.ok) { g.st = 'ok'; g.msg = '✓ ' + x.j.msg; g.inc = false; } else { g.st = 'err'; g.msg = (x.j && x.j.msg) || 'השמירה נכשלה'; }
    }).catch(function () { g.st = 'err'; g.msg = 'אין חיבור לשרת'; });
  }
  go.addEventListener('click', function () {
    if (busy) return; var fs = fi.files ? Array.prototype.slice.call(fi.files) : []; if (!fs.length) { say('יש לבחור קובץ.'); return; }
    busy = true; go.disabled = true; pages = []; groups = []; out.innerHTML = ''; act.hidden = true;
    var chain = Promise.resolve(); fs.forEach(function (f, i) { chain = chain.then(function () { return readFile(f, i + 1, fs.length); }); });
    chain.then(function () { split(); say('מזהה ספקים וקטגוריות…'); return suggestAll(); }).then(function () { draw(); say(groups.length ? 'הפיצול הסתיים. יש לעבור על הפרטים, לתקן, ולשמור.' : 'לא נמצאו עמודים.'); })
      .catch(function (e) { say('הקריאה נכשלה: ' + (e && e.message ? e.message : 'שגיאה') + '. אפשר להעלות חשבונית אחת בכל פעם.'); }).then(function () { busy = false; go.disabled = false; });
  });
  out.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-op]') : null; if (!b) return; syncDom(); var gi = +b.dataset.g;
    if (b.dataset.op === 'merge') { var a = groups[gi - 1], c = groups[gi]; a.pages = a.pages.concat(c.pages); mergeV(a.v, c.v); groups.splice(gi, 1); }
    else { var g = groups[gi], ns = g.pages.map(function (pi) { return { pages: [pi], v: field(pages[pi].ext), inc: true, state: g.state, category: g.category, unit: g.unit, descr: g.descr, bank: g.bank, branch: g.branch, account: g.account, st: '' }; }); ns[0].v = mergeV(ns[0].v, {}); groups.splice.apply(groups, [gi, 1].concat(ns)); }
    draw();
  });
  document.getElementById('bulk-save').addEventListener('click', function () {
    if (busy) return; syncDom(); var todo = groups.filter(function (g) { return g.inc && g.st !== 'ok'; });
    if (!todo.length) { sum.textContent = 'לא סומנו חשבוניות לשמירה.'; return; }
    var bad = todo.filter(function (g) { return !g.v.supplier.trim() || !(parseFloat(String(g.v.total).replace(/,/g, '')) > 0); });
    if (bad.length) { bad.forEach(function (g) { g.st = 'err'; g.msg = 'חסר שם ספק או סכום'; }); draw(); sum.textContent = 'יש למלא ספק וסכום בחשבוניות המסומנות באדום.'; return; }
    busy = true; var chain = Promise.resolve(), n = 0;
    todo.forEach(function (g) { chain = chain.then(function () { sum.textContent = 'שומר ' + (++n) + ' מתוך ' + todo.length + '…'; return saveOne(g); }); });
    chain.then(function () { syncDomKeep(); draw(); var ok = groups.filter(function (g) { return g.st === 'ok'; }).length, er = groups.filter(function (g) { return g.st === 'err'; }).length; sum.textContent = 'נשמרו ' + ok + ' חשבוניות' + (er ? ', ' + er + ' לא נשמרו (מסומנות באדום)' : '') + '. ';
      if (ok) { var a = document.createElement('a'); a.href = location.pathname; a.textContent = 'רענון הרשימה'; sum.appendChild(a); } busy = false; });
  });
  function syncDomKeep() {}
  document.getElementById('bulk-clear').addEventListener('click', function () { pages = []; groups = []; out.innerHTML = ''; act.hidden = true; say(''); fi.value = ''; });
})();

// נדרים פלוס: חלון כרטיס האשראי המאובטח (אייפרם). הרישום והטעינה פעם אחת בלבד, והאישור נלקח מהשרת שלנו (Callback) ולא מהדפדפן.
(function () {
  var box = document.getElementById('ned-card'); if (!box) return;
  var cfg; try { cfg = JSON.parse(box.getAttribute('data-cfg')); } catch (e) { return; }
  var fr = document.getElementById('ned-frame'), btn = document.getElementById('ned-pay'), msg = document.getElementById('ned-msg'), sent = false, polls = 0;
  function say(t, cls) { msg.textContent = t; msg.className = cls || 'mu'; }
  function post(d) { fr.contentWindow.postMessage(d, '*'); }
  function poll() {
    fetch(cfg.poll, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (j.status === 'paid') { say('ההוראה הוקמה ואושרה ✓', 'ok'); var a = document.createElement('a'); a.href = cfg.back; a.textContent = ' חזרה לתיק'; msg.appendChild(a); return; }
      if (j.status === 'mismatch') { say('נדרים פלוס הקימו הוראה בסכום שונה מהמצופה. יש לבדוק בדף "נדרים פלוס". ' + (j.msg || ''), 'er'); return; }
      if (++polls < 40) setTimeout(poll, 2000); else say('ההוראה נשלחה, אבל עדיין לא התקבל אישור לשרת שלנו. אפשר לרענן את הדף בעוד רגע או לבדוק בדף "נדרים פלוס".', 'er');
    }).catch(function () { if (++polls < 40) setTimeout(poll, 3000); });
  }
  window.addEventListener('message', function (ev) {
    if (ev.origin !== cfg.origin || !ev.data) return;
    if (ev.data.Name === 'Height') fr.style.height = (parseInt(ev.data.Value, 10) + 15) + 'px';
    else if (ev.data.Name === 'TransactionResponse') {
      var v = ev.data.Value || {};
      if (v.Status === 'Error') { sent = false; btn.disabled = false; say('נדרים פלוס: ' + (v.Message || 'שגיאה'), 'er'); }
      else { say('ההוראה נשלחה, ממתין לאישור מהשרת…'); poll(); }
    }
  });
  fr.onload = function () { post({ Name: 'GetHeight' }); };
  fr.src = cfg.frame;
  btn.addEventListener('click', function (e) {
    if (sent) { e.preventDefault(); return; }
    sent = true; btn.disabled = true; say('שולח…'); post({ Name: 'FinishTransaction2', Value: cfg.value });
  });
})();

// עבודה במקביל: מציג מי עוד צופה בתיק/תלמידה עכשיו (פינג כל 40 שניות).
(function () {
  var box = document.getElementById('presence'); if (!box) return;
  function tick() {
    if (document.hidden) return;
    fetch(box.getAttribute('data-url'), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      box.textContent = j.text || ''; box.className = 'presence' + (j.text ? '' : ' hid');
    }).catch(function () {});
  }
  setInterval(tick, 40000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
})();

// דשבורד גבייה: סימון/ביטול חודש מעדכן מיד; סימון הכול / ניקוי.
(function () {
  var t = null;
  function go(f) { clearTimeout(t); t = setTimeout(function () { f.submit(); }, 350); }
  document.addEventListener('change', function (e) {
    var c = e.target;
    if (!c.matches || !c.matches('.dashf .mchip input')) return;
    go(c.closest('form'));
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-mset]') : null; if (!b) return;
    var on = b.getAttribute('data-mset') === 'all';
    var f = b.closest('form'); if (!f) return;
    f.querySelectorAll('.mchip input').forEach(function (c) { c.checked = on; });
    go(f);
  });
})();

// ===== טשטוש תאריך הנפקה בסריקות תעודת זהות (בדפדפן; הקובץ המקורי לא נשמר) =====
// מחפש בתמונה את השורה "תאריך הנפקה" (OCR מקומי), ממלא אותה בצבע אחיד שאי אפשר לשחזר ממנו, ומאפשר סימון ידני.
// הקובץ שנשמר מכיל סימון (alma-redacted:v1) והשרת מקבל סריקות זהות רק איתו.
(function () {
  var MARK = 'alma-redacted:v1', ID_KINDS = ['id', 'parent_id', 'spach'], FILL = '#2b2b2b';
  var done = (typeof WeakSet === 'function') ? new WeakSet() : null;
  function T() { return window.__spach && window.__spach.tools; }
  function norm(t) { return String(t || '').replace(/[^א-ת]/g, ''); }
  function isLabel(t) { return /הנפק|הונפק|הוצא/.test(norm(t)) || /^issue/i.test(String(t || '').replace(/[^A-Za-z]/g, '')); }
  var DATE_RE = /\d{1,2}\s*[.\/\-,]\s*\d{1,2}\s*[.\/\-,]\s*\d{2,4}/;
  function cy(b) { return (b.y0 + b.y1) / 2; }
  function hh(b) { return b.y1 - b.y0; }
  function gapX(a, b) { return Math.max(0, Math.max(a.x0, b.x0) - Math.min(a.x1, b.x1)); }
  function union(list, pad, W, H) {
    var x0 = 1e9, y0 = 1e9, x1 = -1, y1 = -1; list.forEach(function (b) { x0 = Math.min(x0, b.x0); y0 = Math.min(y0, b.y0); x1 = Math.max(x1, b.x1); y1 = Math.max(y1, b.y1); });
    var ph = (y1 - y0) * pad; x0 = Math.max(0, x0 - ph); y0 = Math.max(0, y0 - ph); x1 = Math.min(W, x1 + ph); y1 = Math.min(H, y1 + ph);
    return { x: Math.round(x0), y: Math.round(y0), w: Math.round(x1 - x0), h: Math.round(y1 - y0) };
  }
  // מילים → תיבות לטשטוש בעמוד אחד (התווית "תאריך הנפקה" + התאריך שלידה)
  function boxesFrom(words, W, H) {
    var out = [];
    words.filter(function (w) { return isLabel(w.t); }).forEach(function (L) {
      var lh = Math.max(hh(L), 8), best = null, bs = 1e9;
      words.forEach(function (D) {
        if (D === L || !(DATE_RE.test(D.t))) return;
        var dx = gapX(L, D), dy = Math.abs(cy(L) - cy(D)), s = null;
        if (dy < 0.9 * Math.max(lh, hh(D)) && dx <= 12 * lh) s = dx;
        else if (cy(D) > cy(L) && cy(D) - cy(L) <= 4.5 * lh && dx <= 2 * lh) s = (cy(D) - cy(L)) * 2 + dx;
        if (s !== null && s < bs) { bs = s; best = D; }
      });
      var part = [L];
      words.forEach(function (w) { if (w !== L && norm(w.t) === 'תאריך' && Math.abs(cy(w) - cy(L)) < 0.9 * lh && gapX(w, L) < 3 * lh) part.push(w); });
      if (best) part.push(best);
      else {   // לא נמצא תאריך ליד התווית: מסמנים את התווית ואת השורה שלידה (המשתמשת תאשר או תתקן)
        words.forEach(function (w) { if (w !== L && /\d/.test(w.t) && Math.abs(cy(w) - cy(L)) < 0.9 * lh && gapX(w, L) < 10 * lh) part.push(w); });
      }
      out.push(union(part, 0.35, W, H));
    });
    return out;
  }
  function overlapRatio(a, b) {
    var x = Math.max(0, Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x)), y = Math.max(0, Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y));
    return x * y / Math.min(a.w * a.h, b.w * b.h);
  }
  function dedupe(list) { var o = []; list.forEach(function (b) { if (!o.some(function (c) { return overlapRatio(b, c) > 0.5; })) o.push(b); }); return o; }
  function detect(pages, say) {
    var t = T(); if (!t) return Promise.reject(new Error('מנוע הקריאה לא נטען'));
    return t.worker(say || function () {}).then(function (w) {
      var res = pages.map(function () { return []; }), chain = Promise.resolve();
      pages.forEach(function (pg, pi) {
        [0, 110].forEach(function (th) {
          chain = chain.then(function () { say('מחפש את תאריך ההנפקה… (עמוד ' + (pi + 1) + ' מתוך ' + pages.length + ')'); return w.recognize(t.variant(pg, th), {}, { blocks: true }); })
            .then(function (r) { res[pi] = res[pi].concat(boxesFrom(t.words(r.data), pg.width, pg.height)); });
        });
      });
      return chain.then(function () { return res.map(dedupe); });
    });
  }
  // ---- כתיבת הקובץ המטושטש: JPEG (עמוד אחד מתמונה) או PDF (כמה עמודים / מקור PDF), עם סימון ----
  function paint(pg, boxes) {
    var c = document.createElement('canvas'); c.width = pg.width; c.height = pg.height; var x = c.getContext('2d'); x.drawImage(pg, 0, 0);
    x.fillStyle = FILL; boxes.forEach(function (b) { x.fillRect(b.x, b.y, b.w, b.h); }); return c;
  }
  function toJpegBytes(c) { return new Promise(function (res, rej) { c.toBlob(function (b) { b ? b.arrayBuffer().then(function (ab) { res(new Uint8Array(ab)); }) : rej(new Error('המרה נכשלה')); }, 'image/jpeg', 0.9); }); }
  function withComment(u8, text) {
    var enc = new TextEncoder().encode(text), len = enc.length + 2, seg = new Uint8Array(4 + enc.length); seg[0] = 0xFF; seg[1] = 0xFE; seg[2] = len >> 8; seg[3] = len & 255; seg.set(enc, 4);
    var o = new Uint8Array(u8.length + seg.length); o.set(u8.subarray(0, 2), 0); o.set(seg, 2); o.set(u8.subarray(2), 2 + seg.length); return o;
  }
  function buildPdf(jpgs, marker) {
    var enc = new TextEncoder(), parts = [], off = 0, offs = {}, n = jpgs.length, total = 4 + 3 * n;
    function put(x) { var b = typeof x === 'string' ? enc.encode(x) : x; parts.push(b); off += b.length; }
    put('%PDF-1.4\n');
    var kids = []; for (var i = 0; i < n; i++) kids.push((4 + 3 * i) + ' 0 R');
    offs[1] = off; put('1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n');
    offs[2] = off; put('2 0 obj\n<< /Type /Pages /Kids [' + kids.join(' ') + '] /Count ' + n + ' >>\nendobj\n');
    jpgs.forEach(function (j, i) {
      var pw = 595, ph = Math.round(595 * j.h / j.w * 100) / 100, pn = 4 + 3 * i, im = pn + 1, ct = pn + 2, content = 'q ' + pw + ' 0 0 ' + ph + ' 0 0 cm /Im0 Do Q';
      offs[pn] = off; put(pn + ' 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + pw + ' ' + ph + '] /Resources << /XObject << /Im0 ' + im + ' 0 R >> >> /Contents ' + ct + ' 0 R >>\nendobj\n');
      offs[im] = off; put(im + ' 0 obj\n<< /Type /XObject /Subtype /Image /Width ' + j.w + ' /Height ' + j.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + j.bytes.length + ' >>\nstream\n'); put(j.bytes); put('\nendstream\nendobj\n');
      offs[ct] = off; put(ct + ' 0 obj\n<< /Length ' + content.length + ' >>\nstream\n' + content + '\nendstream\nendobj\n');
    });
    offs[3] = off; put('3 0 obj\n<< /Producer (Alma) /Subject (' + marker + ') >>\nendobj\n');
    var xr = off; put('xref\n0 ' + (total) + '\n0000000000 65535 f \n');
    for (var k = 1; k < total; k++) put(('0000000000' + offs[k]).slice(-10) + ' 00000 n \n');
    put('trailer\n<< /Size ' + total + ' /Root 1 0 R /Info 3 0 R >>\nstartxref\n' + xr + '\n%%EOF\n');
    return new Blob(parts, { type: 'application/pdf' });
  }
  function render(pages, boxes, asPdf, none) {
    var marker = MARK + ';n=' + boxes.reduce(function (a, b) { return a + b.length; }, 0) + (none ? ';none' : '');
    return Promise.all(pages.map(function (pg, i) { var c = paint(pg, boxes[i]); return toJpegBytes(c).then(function (u8) { return { bytes: u8, w: c.width, h: c.height }; }); })).then(function (js) {
      if (!asPdf) return new Blob([withComment(js[0].bytes, marker)], { type: 'image/jpeg' });
      return buildPdf(js, marker);
    });
  }
  // ---- חלון האישור והסימון הידני ----
  function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
  function review(pages, boxes, title, info) {
    return new Promise(function (resolve) {
      var ov = el('div', 'idrm'), box = el('div', 'idrb'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true'); ov.appendChild(box);
      box.appendChild(el('h2', '', title));
      var msg = el('p', 'idrmsg', ''); box.appendChild(msg);
      box.appendChild(el('p', 'mu', 'האזור המסומן באדום יימלא בצבע אחיד שאי אפשר לשחזר, והקובץ המקורי לא יישמר. גרירה על התמונה מוסיפה אזור; לחיצה על אזור מסירה אותו.'));
      var holder = el('div', 'idrpg'); box.appendChild(holder); var cans = [];
      function draw(i) {
        var c = cans[i], x = c.getContext('2d'), pg = pages[i]; x.drawImage(pg, 0, 0);
        boxes[i].forEach(function (b) { x.fillStyle = 'rgba(214,40,40,.45)'; x.fillRect(b.x, b.y, b.w, b.h); x.strokeStyle = '#d62828'; x.lineWidth = Math.max(3, pg.width / 400); x.strokeRect(b.x, b.y, b.w, b.h); });
        if (c.__drag) { var d = c.__drag; x.fillStyle = 'rgba(214,40,40,.3)'; x.fillRect(Math.min(d.x0, d.x1), Math.min(d.y0, d.y1), Math.abs(d.x1 - d.x0), Math.abs(d.y1 - d.y0)); }
      }
      function total() { return boxes.reduce(function (a, b) { return a + b.length; }, 0); }
      function sync() {
        var n = total(); okB.disabled = n === 0;
        msg.className = 'idrmsg' + (n ? ' ok' : ' er');
        msg.textContent = n ? 'סומנו ' + n + ' אזורים לטשטוש. בדקי שהתאריך מכוסה ואז אשרי.' : (info || 'לא זוהתה שורת תאריך הנפקה. סמני אותה ידנית בגרירה, או לחצי "אין תאריך הנפקה בקובץ" אם אין כזו.');
      }
      pages.forEach(function (pg, i) {
        var c = document.createElement('canvas'); c.width = pg.width; c.height = pg.height; c.className = 'idrc'; cans.push(c); holder.appendChild(c); draw(i);
        function pt(e) { var r = c.getBoundingClientRect(); return { x: (e.clientX - r.left) * c.width / r.width, y: (e.clientY - r.top) * c.height / r.height }; }
        c.addEventListener('pointerdown', function (e) { var p = pt(e); c.setPointerCapture(e.pointerId); c.__drag = { x0: p.x, y0: p.y, x1: p.x, y1: p.y }; });
        c.addEventListener('pointermove', function (e) { if (!c.__drag) return; var p = pt(e); c.__drag.x1 = p.x; c.__drag.y1 = p.y; draw(i); });
        c.addEventListener('pointerup', function (e) {
          var d = c.__drag; c.__drag = null; if (!d) return; var p = pt(e); d.x1 = p.x; d.y1 = p.y;
          var w = Math.abs(d.x1 - d.x0), h = Math.abs(d.y1 - d.y0), minS = c.width / 60;
          if (w > minS && h > minS / 2) boxes[i].push({ x: Math.round(Math.min(d.x0, d.x1)), y: Math.round(Math.min(d.y0, d.y1)), w: Math.round(w), h: Math.round(h) });
          else { var k = -1; boxes[i].forEach(function (b, j) { if (p.x >= b.x && p.x <= b.x + b.w && p.y >= b.y && p.y <= b.y + b.h) k = j; }); if (k >= 0) boxes[i].splice(k, 1); }
          draw(i); sync();
        });
      });
      var bar = el('div', 'idrbar'), okB = el('button', '', 'אישור ושמירה'), noneB = el('button', 'sec', 'אין תאריך הנפקה בקובץ'), noB = el('button', 'sec', 'ביטול');
      [okB, noneB, noB].forEach(function (b) { b.type = 'button'; bar.appendChild(b); }); box.appendChild(bar);
      function close(v) { document.removeEventListener('keydown', key); ov.remove(); document.body.classList.remove('idr-open'); resolve(v); }
      function key(e) { if (e.key === 'Escape') close(null); }
      okB.addEventListener('click', function () { close({ none: false }); });
      noneB.addEventListener('click', function () {
        if (total() && !window.confirm('סימנת אזורים לטשטוש. להמשיך בלי לטשטש?')) return;
        boxes.forEach(function (b) { b.length = 0; }); close({ none: true });
      });
      noB.addEventListener('click', function () { close(null); });
      document.addEventListener('keydown', key); document.body.classList.add('idr-open'); document.body.appendChild(ov); sync(); okB.focus();
    });
  }
  // blob (תמונה או PDF) → Promise<{blob, name}> או null אם בוטל
  function run(blob, name, say) {
    say = say || function () {};
    var isPdf = blob.type === 'application/pdf' || /\.pdf$/i.test(name || '');
    var t = T(); if (!t) return Promise.reject(new Error('הכלי לא נטען'));
    say('פותח את הקובץ…');
    return t.canvases(blob, isPdf ? 'application/pdf' : (blob.type || 'image/jpeg'), 12).then(function (pages) {
      var boxes = pages.map(function () { return []; });
      return detect(pages, say).then(function (b) { boxes = b; return null; }, function () { return 'זיהוי אוטומטי לא זמין כרגע. סמני את אזור תאריך ההנפקה ידנית.'; })
        .then(function (info) {
          say('');
          return review(pages, boxes, 'בדיקת טשטוש תאריך הנפקה – ' + (name || ''), info).then(function (r) {
            if (!r) return null;
            var base = String(name || 'scan').replace(/\.[^.]*$/, '');
            return render(pages, boxes, isPdf || pages.length > 1, r.none).then(function (out) { return { blob: out, name: base + (out.type === 'application/pdf' ? '.pdf' : '.jpg') }; });
          });
        });
    });
  }
  window.__idr = { run: run, detect: detect, boxesFrom: boxesFrom };
  // ---- חסימת שליחת טופס עם סריקות זהות שלא טושטשו ----
  function kindOf(f, inp) { var k = inp.getAttribute('data-idredact'); if (k === 'kind') { var s = f.elements['kind']; k = s ? s.value : ''; } return k; }
  function pending(f) {
    return [].filter.call(f.querySelectorAll('input[type=file][data-idredact]'), function (inp) {
      if (ID_KINDS.indexOf(kindOf(f, inp)) < 0 || !inp.files || !inp.files.length) return false;
      return [].some.call(inp.files, function (x) { return !(done && done.has(x)); });
    });
  }
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f || !f.querySelectorAll || f.__idrBusy) return;
    var inputs = pending(f); if (!inputs.length) return;
    e.preventDefault(); e.stopImmediatePropagation(); f.__idrBusy = true;
    var st = f.querySelector('.idrst'); if (!st) { st = el('p', 'idrst mu'); st.setAttribute('aria-live', 'polite'); f.appendChild(st); }
    var say = function (t) { st.textContent = t; }, sub = e.submitter, ok = true, chain = Promise.resolve();
    inputs.forEach(function (inp) {
      chain = chain.then(function () {
        if (!ok) return;
        var files = [].slice.call(inp.files), out = [], c2 = Promise.resolve();
        files.forEach(function (file) {
          c2 = c2.then(function () {
            if (!ok) return;
            if (done && done.has(file)) { out.push(file); return; }
            return run(file, file.name, say).then(function (r) {
              if (!r) { ok = false; return; }
              var nf = new File([r.blob], r.name, { type: r.blob.type }); if (done) done.add(nf); out.push(nf);
            });
          });
        });
        return c2.then(function () { if (!ok) return; var dt = new DataTransfer(); out.forEach(function (x) { dt.items.add(x); }); inp.files = dt.files; });
      });
    });
    chain.then(function () {
      f.__idrBusy = false; say('');
      if (ok) { if (f.requestSubmit) f.requestSubmit(sub || undefined); else f.submit(); } else say('ההעלאה בוטלה: סריקות זהות נשמרות רק אחרי טשטוש תאריך ההנפקה.');
    }).catch(function (err) { f.__idrBusy = false; say('הטשטוש נכשל: ' + (err && err.message ? err.message : 'שגיאה') + '. נסי שוב.'); });
  }, true);
})();

// ===== כלי טשטוש לסריקות זהות קיימות (id_redact.php) =====
(function () {
  var b = document.getElementById('idr-start'); if (!b || !window.__idr) return;
  var stat = document.getElementById('idr-stat'), rows = [].slice.call(document.querySelectorAll('tr[data-fid]')), tok = document.querySelector('#idr-form input[name=_t]');
  function setS(tr, t, cls) { var c = tr.querySelector('.idr-s'); c.textContent = t; c.className = 'idr-s' + (cls ? ' ' + cls : ''); }
  b.addEventListener('click', function () {
    b.disabled = true; var chain = Promise.resolve(), okN = 0, skipN = 0;
    rows.forEach(function (tr, i) {
      chain = chain.then(function () {
        var id = tr.getAttribute('data-fid'), name = tr.getAttribute('data-name');
        stat.textContent = 'קובץ ' + (i + 1) + ' מתוך ' + rows.length + '…'; setS(tr, 'בטיפול…');
        return fetch('file.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('פתיחת הקובץ נכשלה'); return r.blob(); }).then(function (bl) {
          return window.__idr.run(bl, name, function (t) { stat.textContent = t; });
        }).then(function (r) {
          if (!r) { skipN++; setS(tr, 'דולג', 'mu'); return; }
          var fd = new FormData(); fd.append('_t', tok.value); fd.append('id', id); fd.append('f', r.blob, r.name);
          return fetch('file_redact.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (x) { return x.json().catch(function () { return { ok: false, msg: 'תשובה לא תקינה' }; }); }).then(function (j) {
            if (j.ok) { okN++; setS(tr, 'טושטש ✓', 'ok'); } else setS(tr, 'נכשל: ' + (j.msg || ''), 'er');
          });
        }).catch(function (e) { setS(tr, 'נכשל: ' + (e && e.message ? e.message : ''), 'er'); });
      });
    });
    chain.then(function () { stat.textContent = 'הסתיים: ' + okN + ' טושטשו' + (skipN ? ', ' + skipN + ' דולגו' : '') + '.'; b.disabled = false; });
  });
})();

// כפתור "חזרה לעמוד הקודם": מוצג כשיש עמוד קודם בהיסטוריית הדפדפן
(function () {
  var b = document.querySelector('[data-back]'); if (!b) return;
  var ok = false; ok = history.length > 1;   // (ה-Referer חסום במדיניות האבטחה, ולכן לא ניתן לבדוק מאיפה הגענו)
  if (!ok) return;
  b.hidden = false; b.addEventListener('click', function () { history.back(); });
})();

// קופת עלמא: הצגת שדות לפי מקור ההכנסה (שכר לימוד = בחירת תיק וחודש; אחר = שם)
(function () {
  var sel = document.getElementById('cashsrc'); if (!sel) return;
  function upd() { var t = sel.value === 'tuition'; document.querySelectorAll('.cs-tuition').forEach(function (e) { e.hidden = !t; }); document.querySelectorAll('.cs-other').forEach(function (e) { e.hidden = t; }); }
  sel.addEventListener('change', upd); upd();
})();

// העוזר החכם: חלון שיחה צף. הטקסט מוכנס כטקסט בלבד (בלי HTML), והקישורים רק לדפי האתר.
(function () {
  var root = document.getElementById('asst'); if (!root) return;
  var fab = document.getElementById('asstfab'), box = document.getElementById('asstbox'), log = document.getElementById('asstlog'), form = document.getElementById('asstf'), inp = document.getElementById('asstq');
  function open(on) { box.hidden = !on; fab.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) inp.focus(); }
  fab.addEventListener('click', function () { open(box.hidden); });
  document.getElementById('asstx').addEventListener('click', function () { open(false); fab.focus(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) { open(false); fab.focus(); } });
  function add(cls, text) { var p = document.createElement('p'); p.className = cls; text.split('\n').forEach(function (line, i) { if (i) p.appendChild(document.createElement('br')); p.appendChild(document.createTextNode(line)); }); log.appendChild(p); log.scrollTop = log.scrollHeight; return p; }
  form.addEventListener('submit', function (ev) {
    ev.preventDefault(); var q = inp.value.trim(); if (!q) return; add('asst-u', q); inp.value = '';
    var wait = add('asst-b mu', 'חושב…'); var fd = new FormData(); fd.append('q', q); fd.append('_t', root.getAttribute('data-t'));
    fetch(root.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      wait.remove(); add('asst-b', j.answer || 'לא הצלחתי לענות.');
      if (j.links && j.links.length) { var d = document.createElement('p'); d.className = 'asst-l'; j.links.forEach(function (l) { if (!/^[a-z_]+\.php(\?[^\s]*)?$/.test(l.page)) return; var a = document.createElement('a'); a.className = 'btn sec'; a.href = l.page; a.textContent = l.label; d.appendChild(a); d.appendChild(document.createTextNode(' ')); }); log.appendChild(d); log.scrollTop = log.scrollHeight; }
    }).catch(function () { wait.remove(); add('asst-b er', 'אירעה שגיאה. נסו שוב.'); });
  });
})();
