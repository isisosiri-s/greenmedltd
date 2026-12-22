/* Shared form helper for every website form (contact, proposal, product
   quote, homepage enquiry).

   gmForm(form, onSuccess)                 – bind a form's submit event
   gmHandleSubmit(event, form, onSuccess)  – same, for inline onsubmit=""

   Flow: validate in the browser → mark invalid fields inline (red border +
   message under the field, focus first) → POST JSON to /form-handler.php →
   success only on {"status":"success"}. Server field errors
   ({"fields":{"email":"…"}}) are shown under those fields; anything else
   (rate limit, send failure) appears in a red box above the submit button.

   Every form that contains a hidden name="_form" input is picked up
   automatically: native browser bubbles are switched off and errors clear
   as soon as the visitor edits the field or the form is reset.
   Add data-gm-theme="dark" on a form that sits on a dark background. */
(function () {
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
      consent:  'Please accept the Privacy Policy to continue.'
    },
    ru: {
      fallback: 'Извините — не удалось отправить сообщение. Попробуйте ещё раз или напишите нам напрямую на support@greenmedltduk.com.',
      sending:  'ОТПРАВКА…',
      required: 'Это поле обязательно для заполнения.',
      select:   'Пожалуйста, выберите вариант.',
      emailReq: 'Пожалуйста, введите адрес электронной почты.',
      email:    'Пожалуйста, введите корректный адрес электронной почты.',
      phone:    'Пожалуйста, введите корректный номер телефона (10–15 цифр).',
      consent:  'Пожалуйста, примите Политику конфиденциальности, чтобы продолжить.'
    }
  };
  var MSG = I18N[LANG];
  var FALLBACK = MSG.fallback;
  var uid = 0;

  /* ── Styles (injected once) ───────────────────────────────────── */
  var css =
    '.gm-invalid{border-color:#C0392B !important;box-shadow:inset 0 0 0 1px #C0392B !important;}' +
    '.gm-err{margin:0.375rem 0 0;font-family:"IBM Plex Sans",sans-serif;font-size:0.8125rem;line-height:1.5;font-weight:400;' +
      'color:#C0392B;text-transform:none;letter-spacing:0;opacity:0;transform:translateY(-2px);' +
      'transition:opacity .22s cubic-bezier(.34,1.56,.64,1),transform .22s cubic-bezier(.34,1.56,.64,1);}' +
    '.gm-err.gm-show{opacity:1;transform:none;}' +
    '.consent-check .gm-err{padding-left:28px;}' +
    '.gm-invalid-check label{color:#C0392B !important;}' +
    '.gm-invalid-check .check-icon{color:#C0392B !important;}' +
    '.gm-invalid-check input[type=checkbox]{outline:2px solid #C0392B;outline-offset:1px;}' +
    '.gm-form-err{margin:0 0 1rem;padding:0.75rem 1rem;border:1px solid rgba(192,57,43,.35);border-left:3px solid #C0392B;' +
      'background:rgba(192,57,43,.06);color:#C0392B;font-family:"IBM Plex Sans",sans-serif;font-size:0.875rem;line-height:1.6;' +
      'text-transform:none;letter-spacing:0;}' +
    '[data-gm-theme=dark] .gm-invalid{border-color:#FF8A80 !important;box-shadow:inset 0 0 0 1px #FF8A80 !important;}' +
    '[data-gm-theme=dark] .gm-err,[data-gm-theme=dark] .gm-invalid-check label{color:#FF8A80 !important;}' +
    '[data-gm-theme=dark] .gm-invalid-check input[type=checkbox]{outline-color:#FF8A80;}' +
    '[data-gm-theme=dark] .gm-form-err{color:#FFB4AB;border-color:rgba(255,138,128,.4);border-left-color:#FF8A80;background:rgba(255,138,128,.08);}';
  var style = document.createElement('style');
  style.textContent = css;
  document.head.appendChild(style);

  /* ── Helpers ──────────────────────────────────────────────────── */
  function isCheckbox(el) { return el.type === 'checkbox'; }

  function checkContainer(el) {
    return el.closest('.consent-check') || el.parentElement;
  }

  function fieldByName(form, name) {
    return form.querySelector('[name="' + name + '"]') || form.querySelector('[name="' + name + '[]"]');
  }

  function clearField(el) {
    var target = isCheckbox(el) ? checkContainer(el) : el;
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
      el.classList.add('gm-invalid');
      el.parentNode.insertBefore(p, el.nextSibling);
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
    var target = isCheckbox(el) ? checkContainer(el) : el;
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
  }

  /* ── Validation (mirrors form-handler.php) ────────────────────── */
  function validate(form) {
    var first = null;
    var fields = form.querySelectorAll('input, select, textarea');
    Array.prototype.forEach.call(fields, function (el) {
      if (el.type === 'hidden' || el.name === 'website' || el.disabled || !el.name) return;
      var v = (el.value || '').trim();
      var msg = '';

      if (isCheckbox(el)) {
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
    return fetch(ENDPOINT, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(toJSON(form))
    })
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
        if (btn) { btn.disabled = false; btn.innerHTML = label; }
      });
  }

  /* ── Auto-setup for every site form ───────────────────────────── */
  function setup(form) {
    if (form._gmReady) return;
    form._gmReady = true;
    form.noValidate = true;                       // our messages, not browser bubbles
    var clear = function (e) { if (e.target && e.target.getAttribute('aria-invalid')) clearField(e.target); };
    form.addEventListener('input', clear);
    form.addEventListener('change', clear);
    form.addEventListener('reset', function () { clearAll(form); });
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
  // kept for compatibility (Russian pages / older callers)
  window.gmSubmitForm = post;
})();
