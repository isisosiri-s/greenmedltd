/* Shared form submit helper for every website form.
   gmSubmitForm(form) serialises the form to JSON, POSTs it to
   /form-handler.php and resolves only when the server answers
   {"status":"success"}. Otherwise it rejects with an Error whose message
   is the server's own message (or a generic fallback). */
(function () {
  var FALLBACK = 'Sorry — your message could not be sent. Please try again, or email us directly at support@greenmedltduk.com.';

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

  window.gmSubmitForm = function (form) {
    return fetch('/form-handler.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(toJSON(form))
    })
      .then(function (res) {
        return res.json().catch(function () { return {}; });
      }, function () {
        throw new Error(FALLBACK);
      })
      .then(function (data) {
        if (data && data.status === 'success') return data;
        throw new Error((data && data.message) || FALLBACK);
      });
  };
})();
