/* Shared form helper for every website form (contact, proposal, product
   quote, homepage enquiry — English and Russian pages).

   gmForm(form, onSuccess)                 – bind a form's submit event
   gmHandleSubmit(event, form, onSuccess)  – same, for inline onsubmit=""

   Flow: validate in the browser → mark invalid fields inline (red border +
   message under the field, focus first) → POST to /form-handler.php
   (JSON, or multipart when the form carries files) → success only on
   {"status":"success"}. Server field errors ({"fields":{"email":"…"}}) are
   shown under those fields; anything else (rate limit, send failure)
   appears in a red box above the submit button.

   Every form that contains a hidden name="_form" input is picked up
   automatically: native browser bubbles are switched off, errors clear as
   soon as the visitor edits a field, textareas get a character counter,
   and <input type="file" data-gm-files> becomes a drop zone with a file list.
   Add data-gm-theme="dark" on a form that sits on a dark background. */
(function () {
  /* Cloudflare Turnstile (optional bot check). Leave empty to disable.
     To enable: put the public site key here AND TURNSTILE_SECRET_KEY in
     mail-config.php on the server. */
  var TURNSTILE_SITE_KEY = '';

  // Language follows <html lang="…">; the server answers in the same language.
  var LANG = /^ru/i.test(document.documentElement.lang || '') ? 'ru' : 'en';
  var ENDPOINT = '/form-handler.php' + (LANG === 'ru' ? '?lang=ru' : '');
  var I18N = {
    en: {
      fallback: 'Sorry — your message could not be sent. Please try again, or email us directly at support@greenmedltduk.com.',
      sending:  'SENDING…',
      required: 'This field is required.',
      select:   'Please select an option.',
      emailReq: 'Please enter your email address.',
      email:    'Please enter a valid email address.',
      phone:    'Please enter a valid phone number (10–15 digits).',
      consent:  'Please accept the Privacy Policy to continue.',
      verify:   'Please wait a moment for the security check to finish, then try again.',
      drop:     'Choose files or drag them here',
      remove:   'Remove',
      fileType: '“{name}” is not an allowed file type.',
      fileMax:  'You can attach up to {max} files.',
      fileSize: 'Files must be {max} MB in total or less.'
    },
    ru: {
      fallback: 'Извините — не удалось отправить сообщение. Попробуйте ещё раз или напишите нам напрямую на support@greenmedltduk.com.',
      sending:  'ОТПРАВКА…',
      required: 'Это поле обязательно для заполнения.',
      select:   'Пожалуйста, выберите вариант.',
      emailReq: 'Пожалуйста, введите адрес электронной почты.',
      email:    'Пожалуйста, введите корректный адрес электронной почты.',
      phone:    'Пожалуйста, введите корректный номер телефона (10–15 цифр).',
      consent:  'Пожалуйста, примите Политику конфиденциальности, чтобы продолжить.',
      verify:   'Пожалуйста, подождите завершения проверки безопасности и попробуйте снова.',
      drop:     'Выберите файлы или перетащите их сюда',
      remove:   'Удалить',
      fileType: 'Файл «{name}» имеет недопустимый формат.',
      fileMax:  'Можно прикрепить не более {max} файлов.',
      fileSize: 'Общий размер файлов не должен превышать {max} МБ.'
    }
  };
  var MSG = I18N[LANG];
  var FALLBACK = MSG.fallback;
  var DEFAULT_MAXLEN = 5000;           // matches form-handler.php
  var uid = 0;

  function fmt(s, vars) {
    return s.replace(/\{(\w+)\}/g, function (m, k) { return vars[k] != null ? vars[k] : m; });
  }

  /* ── Styles (injected once) ───────────────────────────────────── */
  var EASE = 'cubic-bezier(.34,1.56,.64,1)';
  var css =
    '.gm-invalid{border-color:#C0392B !important;box-shadow:inset 0 0 0 1px #C0392B !important;}' +
    '.gm-err{margin:0.375rem 0 0;font-family:"IBM Plex Sans",sans-serif;font-size:0.8125rem;line-height:1.5;font-weight:400;' +
      'color:#C0392B;text-transform:none;letter-spacing:0;opacity:0;transform:translateY(-2px);' +
      'transition:opacity .22s ' + EASE + ',transform .22s ' + EASE + ';}' +
    '.gm-err.gm-show{opacity:1;transform:none;}' +
    '.consent-check .gm-err{padding-left:28px;}' +
    '.gm-invalid-check .check-icon{color:#C0392B !important;}' +
    '.gm-invalid-check input[type=checkbox]{outline:2px solid #C0392B;outline-offset:1px;}' +
    '.gm-form-err{margin:0 0 1rem;padding:0.75rem 1rem;border:1px solid rgba(192,57,43,.35);border-left:3px solid #C0392B;' +
      'background:rgba(192,57,43,.06);color:#C0392B;font-family:"IBM Plex Sans",sans-serif;font-size:0.875rem;line-height:1.6;' +
      'text-transform:none;letter-spacing:0;}' +
    /* character counter */
    '.gm-count{margin:0.25rem 0 0;text-align:right;font-family:"IBM Plex Mono",monospace;font-size:0.6875rem;letter-spacing:0.04em;' +
      'color:#8A8A8A;text-transform:none;}' +
    '.gm-count.gm-near{color:#B7791F;}.gm-count.gm-full{color:#C0392B;}' +
    /* file drop zone */
    '.gm-file-input{position:absolute !important;width:1px;height:1px;opacity:0;overflow:hidden;clip:rect(0 0 0 0);}' +
    '.gm-drop{display:flex;align-items:center;gap:0.875rem;width:100%;padding:1rem 1.125rem;cursor:pointer;text-align:left;' +
      'background:#FFFFFF;border:1px dashed rgba(97,154,24,.55);color:#4A4A4A;font-family:"IBM Plex Sans",sans-serif;' +
      'font-size:0.9375rem;font-weight:400;line-height:1.5;text-transform:none;letter-spacing:0;' +
      'box-shadow:0 1px 2px rgba(25,60,4,.04),0 4px 14px -6px rgba(25,60,4,.10);' +
      'transition:transform .25s ' + EASE + ',opacity .2s ease;}' +
    '.gm-drop:hover{transform:translateY(-1px);}' +
    '.gm-drop:active{transform:translateY(0) scale(.995);}' +
    '.gm-drop:focus-visible{outline:2px solid #7EB828;outline-offset:2px;}' +
    '.gm-drop.gm-over{transform:scale(1.01);}' +
    '.gm-drop.gm-over,.gm-drop:hover{background:#F4FBDF;}' +
    '.gm-drop svg{flex-shrink:0;color:#619A18;}' +
    '.gm-drop-hint{display:block;margin-top:0.125rem;font-family:"IBM Plex Mono",monospace;font-size:0.6875rem;letter-spacing:0.04em;color:#8A8A8A;}' +
    '.gm-files{list-style:none;margin:0.5rem 0 0;padding:0;}' +
    '.gm-files li{display:flex;align-items:center;justify-content:space-between;gap:0.75rem;padding:0.5rem 0.75rem;margin-top:0.375rem;' +
      'background:#F7F8F2;border:1px solid #E8E8E8;font-family:"IBM Plex Sans",sans-serif;font-size:0.8125rem;color:#1C1C1C;' +
      'opacity:0;transform:translateY(-3px);transition:opacity .2s ease,transform .25s ' + EASE + ';}' +
    '.gm-files li.gm-show{opacity:1;transform:none;}' +
    '.gm-files .gm-fname{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}' +
    '.gm-files .gm-fsize{flex-shrink:0;margin-left:auto;font-family:"IBM Plex Mono",monospace;font-size:0.6875rem;color:#8A8A8A;}' +
    '.gm-files button{flex-shrink:0;width:26px;height:26px;display:flex;align-items:center;justify-content:center;border:0;' +
      'background:transparent;color:#8A8A8A;cursor:pointer;font-size:1.125rem;line-height:1;transition:transform .2s ' + EASE + ',opacity .2s;}' +
    '.gm-files button:hover{transform:scale(1.15);color:#C0392B;}' +
    '.gm-files button:active{transform:scale(.92);}' +
    '.gm-files button:focus-visible{outline:2px solid #7EB828;outline-offset:1px;}' +
    '.gm-turnstile{margin:0 0 1rem;}' +
    /* dark sections */
    '[data-gm-theme=dark] .gm-invalid{border-color:#FF8A80 !important;box-shadow:inset 0 0 0 1px #FF8A80 !important;}' +
    '[data-gm-theme=dark] .gm-err{color:#FF8A80 !important;}' +
    '[data-gm-theme=dark] .gm-invalid-check input[type=checkbox]{outline-color:#FF8A80;}' +
    '[data-gm-theme=dark] .gm-invalid-check .check-icon{color:#FF8A80 !important;}' +
    '[data-gm-theme=dark] .gm-form-err{color:#FFB4AB;border-color:rgba(255,138,128,.4);border-left-color:#FF8A80;background:rgba(255,138,128,.08);}' +
    '[data-gm-theme=dark] .gm-count{color:rgba(247,248,242,.45);}' +
    '[data-gm-theme=dark] .gm-count.gm-near{color:#F6C76B;}[data-gm-theme=dark] .gm-count.gm-full{color:#FF8A80;}';
  var style = document.createElement('style');
  style.textContent = css;
  document.head.appendChild(style);

  /* ── Helpers ──────────────────────────────────────────────────── */
  function isCheckbox(el) { return el.type === 'checkbox'; }
  function isFile(el) { return el.type === 'file'; }

  function checkContainer(el) {
    return el.closest('.consent-check') || el.parentElement;
  }

  /* Element that gets the red border, and element the message goes after. */
  function boxOf(el) { return el._gmBox || el; }
  function anchorOf(el) { return el._gmAnchor || el._gmCount || el; }

  function fieldByName(form, name) {
    return form.querySelector('[name="' + name + '"]') || form.querySelector('[name="' + name + '[]"]');
  }

  function clearField(el) {
    var target = isCheckbox(el) ? checkContainer(el) : boxOf(el);
    target.classList.remove('gm-invalid', 'gm-invalid-check');
    el.removeAttribute('aria-invalid');
    if (el._gmErr) {
      el._gmErr.parentNode && el._gmErr.parentNode.removeChild(el._gmErr);
      el._gmErr = null;
      el.removeAttribute('aria-describedby');
    }
  }

  function clearAll(form) {
    Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid]'), clearField);
    var box = form.querySelector('.gm-form-err');
    if (box) box.parentNode.removeChild(box);
  }

  function markField(el, message) {
    clearField(el);
    var p = document.createElement('p');
    p.className = 'gm-err';
    p.id = 'gm-err-' + (++uid);
    p.textContent = message;

    if (isCheckbox(el)) {
      var c = checkContainer(el);
      c.classList.add('gm-invalid-check');
      if (c.classList.contains('consent-check')) c.appendChild(p);
      else c.parentNode.insertBefore(p, c.nextSibling);
    } else {
      boxOf(el).classList.add('gm-invalid');
      var a = anchorOf(el);
      a.parentNode.insertBefore(p, a.nextSibling);
    }
    el.setAttribute('aria-invalid', 'true');
    el.setAttribute('aria-describedby', p.id);
    el._gmErr = p;
    requestAnimationFrame(function () { p.classList.add('gm-show'); });
  }

  function showFormError(form, message) {
    var box = form.querySelector('.gm-form-err');
    if (!box) {
      box = document.createElement('div');
      box.className = 'gm-form-err';
      box.setAttribute('role', 'alert');
      var btn = form.querySelector('[type="submit"]');
      var anchor = btn;
      // keep the box out of button rows (e.g. Send / Cancel side by side)
      if (btn && btn.parentElement !== form && btn.parentElement.children.length > 1) anchor = btn.parentElement;
      if (anchor) anchor.parentNode.insertBefore(box, anchor);
      else form.appendChild(box);
    }
    box.textContent = message;
    box.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function focusFirst(el) {
    var target = isCheckbox(el) ? checkContainer(el) : boxOf(el);
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    var f = el._gmBox || el;
    try { f.focus({ preventScroll: true }); } catch (e) { f.focus(); }
  }

  /* ── Character counter for textareas ──────────────────────────── */
  function setupCounter(ta) {
    if (ta._gmCount) return;
    var max = parseInt(ta.getAttribute('maxlength'), 10);
    if (!max) { max = DEFAULT_MAXLEN; ta.setAttribute('maxlength', String(max)); }
    var c = document.createElement('p');
    c.className = 'gm-count';
    c.setAttribute('aria-live', 'polite');
    ta.parentNode.insertBefore(c, ta.nextSibling);
    ta._gmCount = c;
    var update = function () {
      var n = ta.value.length;
      c.textContent = n + ' / ' + max;
      c.classList.toggle('gm-near', n >= max * 0.9 && n < max);
      c.classList.toggle('gm-full', n >= max);
    };
    ta.addEventListener('input', update);
    ta.form && ta.form.addEventListener('reset', function () { setTimeout(update, 0); });
    update();
  }

  /* ── File drop zone ───────────────────────────────────────────── */
  function fileSize(bytes) {
    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
  }
  function allowedExts(input) {
    return (input.getAttribute('accept') || '').split(',').map(function (s) { return s.trim().toLowerCase(); }).filter(Boolean);
  }

  function setupFiles(input) {
    if (input._gmBox) return;
    input._gmList = [];
    input.classList.add('gm-file-input');
    input.tabIndex = -1;

    var drop = document.createElement('button');
    drop.type = 'button';
    drop.className = 'gm-drop';
    drop.innerHTML =
      '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>' +
      '<span><span class="gm-drop-label"></span><span class="gm-drop-hint"></span></span>';
    drop.querySelector('.gm-drop-label').textContent = MSG.drop;
    drop.querySelector('.gm-drop-hint').textContent = input.getAttribute('data-hint') || '';
    var label = input.id && document.querySelector('label[for="' + input.id + '"]');
    if (label) {
      label.id = label.id || 'gm-lbl-' + (++uid);
      drop.setAttribute('aria-labelledby', label.id + ' ' + (drop.id = 'gm-drop-' + uid));
      label.addEventListener('click', function (e) { e.preventDefault(); drop.focus(); });
    }

    var list = document.createElement('ul');
    list.className = 'gm-files';
    input.parentNode.insertBefore(drop, input.nextSibling);
    drop.parentNode.insertBefore(list, drop.nextSibling);
    input._gmBox = drop;
    input._gmAnchor = list;

    function sync() {
      try {
        var dt = new DataTransfer();
        input._gmList.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
      } catch (e) { /* very old browsers: FormData falls back to _gmList below */ }
      list.innerHTML = '';
      input._gmList.forEach(function (f, i) {
        var li = document.createElement('li');
        var n = document.createElement('span'); n.className = 'gm-fname'; n.textContent = f.name;
        var s = document.createElement('span'); s.className = 'gm-fsize'; s.textContent = fileSize(f.size);
        var b = document.createElement('button'); b.type = 'button'; b.setAttribute('aria-label', MSG.remove + ': ' + f.name); b.innerHTML = '&times;';
        b.addEventListener('click', function () {
          input._gmList.splice(i, 1); sync(); clearField(input); drop.focus();
        });
        li.appendChild(n); li.appendChild(s); li.appendChild(b);
        list.appendChild(li);
        requestAnimationFrame(function () { li.classList.add('gm-show'); });
      });
    }
    function add(files) {
      var exts = allowedExts(input), rejected = '';
      Array.prototype.forEach.call(files, function (f) {
        var name = f.name.toLowerCase();
        if (exts.length && !exts.some(function (x) { return name.slice(-x.length) === x; })) {
          rejected = rejected || fmt(MSG.fileType, { name: f.name });
          return; // never keep a disallowed file in the list
        }
        var dup = input._gmList.some(function (x) { return x.name === f.name && x.size === f.size; });
        if (!dup) input._gmList.push(f);
      });
      sync();
      clearField(input);
      var msg = rejected || checkFiles(input);
      if (msg) markField(input, msg);
    }

    drop.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () {
      if (input._gmSyncing) return;
      var picked = Array.prototype.slice.call(input.files || []);
      add(picked);
    });
    ['dragenter', 'dragover'].forEach(function (t) {
      drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('gm-over'); });
    });
    ['dragleave', 'drop'].forEach(function (t) {
      drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('gm-over'); });
    });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer) add(e.dataTransfer.files); });
    input.form && input.form.addEventListener('reset', function () { input._gmList = []; setTimeout(sync, 0); });
  }

  function checkFiles(input) {
    var files = input._gmList || Array.prototype.slice.call(input.files || []);
    var maxFiles = parseInt(input.getAttribute('data-max-files'), 10) || 3;
    var maxMb = parseFloat(input.getAttribute('data-max-total-mb')) || 10;
    var exts = allowedExts(input);
    if (files.length > maxFiles) return fmt(MSG.fileMax, { max: maxFiles });
    var total = 0;
    for (var i = 0; i < files.length; i++) {
      var name = files[i].name.toLowerCase();
      var ok = !exts.length || exts.some(function (x) { return name.slice(-x.length) === x; });
      if (!ok) return fmt(MSG.fileType, { name: files[i].name });
      total += files[i].size;
    }
    if (total > maxMb * 1048576) return fmt(MSG.fileSize, { max: maxMb });
    return '';
  }

  /* ── Validation (mirrors form-handler.php) ────────────────────── */
  function validate(form) {
    var first = null;
    var fields = form.querySelectorAll('input, select, textarea');
    Array.prototype.forEach.call(fields, function (el) {
      if (el.type === 'hidden' || el.name === 'website' || el.disabled || !el.name) return;
      if (el.name === 'cf-turnstile-response') return;
      var v = (el.value || '').trim();
      var msg = '';

      if (isFile(el)) {
        msg = checkFiles(el);
      } else if (isCheckbox(el)) {
        if (el.required && !el.checked) msg = MSG.consent;
      } else if (el.required && !v) {
        msg = el.tagName === 'SELECT' ? MSG.select : (el.type === 'email' ? MSG.emailReq : MSG.required);
      } else if (v && el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
        msg = MSG.email;
      } else if (v && el.type === 'tel') {
        var digits = v.replace(/\D/g, '').length;
        if (!/^[0-9+\s().\-\/]+$/.test(v) || digits < 10 || digits > 15) msg = MSG.phone;
      }

      if (msg) {
        markField(el, msg);
        if (!first) first = el;
      }
    });
    if (first) focusFirst(first);
    return !first;
  }

  /* ── Cloudflare Turnstile (only when a site key is set) ───────── */
  var tsLoading = null;
  function loadTurnstile() {
    if (tsLoading) return tsLoading;
    tsLoading = new Promise(function (resolve) {
      window.gmTurnstileReady = resolve;
      var s = document.createElement('script');
      s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=gmTurnstileReady';
      s.async = true; s.defer = true;
      document.head.appendChild(s);
    });
    return tsLoading;
  }
  function setupTurnstile(form) {
    if (!TURNSTILE_SITE_KEY || form._gmTs) return;
    var holder = document.createElement('div');
    holder.className = 'gm-turnstile';
    var btn = form.querySelector('[type="submit"]');
    var anchor = btn && btn.parentElement !== form && btn.parentElement.children.length > 1 ? btn.parentElement : btn;
    if (anchor) anchor.parentNode.insertBefore(holder, anchor); else form.appendChild(holder);
    form._gmTs = { holder: holder, id: null };
    loadTurnstile().then(function () {
      form._gmTs.id = window.turnstile.render(holder, {
        sitekey: TURNSTILE_SITE_KEY,
        appearance: 'interaction-only',
        language: LANG
      });
    });
  }
  function turnstileToken(form) {
    if (!form._gmTs) return 'n/a';
    var i = form.querySelector('[name="cf-turnstile-response"]');
    return i ? i.value : '';
  }
  function resetTurnstile(form) {
    if (form._gmTs && form._gmTs.id != null && window.turnstile) window.turnstile.reset(form._gmTs.id);
  }

  /* ── Submit ───────────────────────────────────────────────────── */
  function toJSON(form) {
    var out = {};
    new FormData(form).forEach(function (value, key) {
      if (typeof value !== 'string') return;
      if (key.slice(-2) === '[]') {
        key = key.slice(0, -2);
        (out[key] = out[key] || []).push(value);
      } else {
        out[key] = value;
      }
    });
    return out;
  }

  function post(form) {
    var elapsed = String(Date.now() - (form._gmStart || 0));
    var fileInput = form.querySelector('input[type="file"]');
    var body, headers = { 'Accept': 'application/json' };

    if (fileInput) {
      body = new FormData(form);
      // browsers without DataTransfer support: send the tracked list instead
      if (fileInput._gmList && (!fileInput.files || fileInput.files.length !== fileInput._gmList.length)) {
        body.delete(fileInput.name);
        fileInput._gmList.forEach(function (f) { body.append(fileInput.name, f, f.name); });
      }
      body.append('_elapsed', elapsed);
    } else {
      var data = toJSON(form);
      data._elapsed = elapsed;
      body = JSON.stringify(data);
      headers['Content-Type'] = 'application/json';
    }

    return fetch(ENDPOINT, { method: 'POST', headers: headers, credentials: 'same-origin', body: body })
      .then(function (res) {
        return res.json().catch(function () { return {}; });
      }, function () {
        return { message: FALLBACK };
      })
      .then(function (data) {
        if (data && data.status === 'success') return data;
        var err = new Error((data && data.message) || FALLBACK);
        err.fields = (data && data.fields) || null;
        throw err;
      });
  }

  function handleSubmit(event, form, onSuccess) {
    if (event) event.preventDefault();
    if (form._gmBusy) return;
    clearAll(form);
    if (!validate(form)) return;
    if (!turnstileToken(form)) { showFormError(form, MSG.verify); return; }

    var btn = form.querySelector('[type="submit"]');
    var label = btn ? btn.innerHTML : '';
    form._gmBusy = true;
    if (btn) { btn.disabled = true; btn.textContent = MSG.sending; }

    post(form)
      .then(function () {
        if (typeof onSuccess === 'function') onSuccess(form);
      })
      .catch(function (err) {
        var first = null, loose = [];
        if (err.fields) {
          Object.keys(err.fields).forEach(function (name) {
            var el = fieldByName(form, name);
            if (el && el.type !== 'hidden') { markField(el, err.fields[name]); if (!first) first = el; }
            else loose.push(err.fields[name]);       // e.g. hidden product reference
          });
        }
        if (loose.length) showFormError(form, loose.join(' '));
        else if (!first) showFormError(form, err.message || FALLBACK);
        if (first) focusFirst(first);
      })
      .then(function () {
        form._gmBusy = false;
        resetTurnstile(form);                       // tokens are single-use
        if (btn) { btn.disabled = false; btn.innerHTML = label; }
      });
  }

  /* ── Auto-setup for every site form ───────────────────────────── */
  function setup(form) {
    if (form._gmReady) return;
    form._gmReady = true;
    form._gmStart = Date.now();                   // time-trap: bots submit instantly
    form.noValidate = true;                       // our messages, not browser bubbles
    var clear = function (e) {
      if (e.target && e.target.getAttribute('aria-invalid') && !isFile(e.target)) clearField(e.target);
    };
    form.addEventListener('input', clear);
    form.addEventListener('change', clear);
    form.addEventListener('reset', function () { clearAll(form); });
    Array.prototype.forEach.call(form.querySelectorAll('textarea'), setupCounter);
    Array.prototype.forEach.call(form.querySelectorAll('input[type="file"][data-gm-files]'), setupFiles);
    setupTurnstile(form);
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('form'), function (f) {
      if (f.querySelector('input[name="_form"]')) setup(f);
    });
  }
  init();
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);

  window.gmHandleSubmit = function (event, form, onSuccess) {
    setup(form);
    handleSubmit(event, form, onSuccess);
  };
  window.gmForm = function (form, onSuccess) {
    setup(form);
    form.addEventListener('submit', function (e) { handleSubmit(e, form, onSuccess); });
  };
  // kept for compatibility with older callers
  window.gmSubmitForm = post;
})();
