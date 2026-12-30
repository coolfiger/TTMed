// TTMed website — mobile navigation, current-year footer, and the free-trial and demo forms.
// No tracking. The forms load Google reCAPTCHA v3 (invisible) only on the pages that have them.
(function () {
  var btn = document.querySelector('.nav-toggle');
  var nav = document.getElementById('site-nav');
  if (btn && nav) {
    btn.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
  var y = document.getElementById('year');
  if (y) y.textContent = new Date().getFullYear();

  // Thank-you page: show the message for what was sent.
  var params = new URLSearchParams(location.search);
  var shown = document.querySelector('[data-thanks-' + (params.get('type') || 'trial') + ']');
  if (shown) {
    document.querySelectorAll('[data-thanks-trial],[data-thanks-demo],[data-thanks-contact]').forEach(function (el) { el.hidden = el !== shown; });
  }

  var forms = document.querySelectorAll('form[data-signup]');
  if (!forms.length) return;

  var siteKey = '';
  var captchaReady = null;

  function loadCaptcha(key) {
    if (!key || captchaReady) return captchaReady;
    siteKey = key;
    captchaReady = new Promise(function (resolve) {
      var s = document.createElement('script');
      s.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
      s.async = true;
      s.onload = function () { window.grecaptcha.ready(resolve); };
      s.onerror = function () { resolve(); };
      document.head.appendChild(s);
    });
    return captchaReady;
  }

  function token() {
    if (!captchaReady) return Promise.resolve('');
    return captchaReady.then(function () {
      if (!window.grecaptcha || !siteKey) return '';
      return window.grecaptcha.execute(siteKey, { action: 'signup' }).catch(function () { return ''; });
    });
  }

  function clearErrors(form) {
    form.querySelectorAll('.field-error').forEach(function (e) { e.textContent = ''; });
    form.querySelectorAll('.has-error').forEach(function (e) { e.classList.remove('has-error'); });
    var box = form.querySelector('.form-errors'); box.hidden = true; box.textContent = '';
  }

  function showErrors(form, errors) {
    var first = null;
    Object.keys(errors).forEach(function (name) {
      var slot = form.querySelector('[data-error-for="' + name + '"]');
      if (slot) { slot.textContent = errors[name][0]; var f = slot.closest('.field'); if (f) f.classList.add('has-error'); }
      var input = form.querySelector('[name="' + name + '"]');
      if (!first && input) first = input;
    });
    var box = form.querySelector('.form-errors');
    box.textContent = 'Please check the highlighted fields.';
    box.hidden = false;
    (first || box).focus();
  }

  forms.forEach(function (form) {
    form.querySelector('[name="started"]').value = String(Date.now());

    fetch(form.getAttribute('data-config'), { headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : {}; })
      .then(function (c) { loadCaptcha(c.recaptcha_site_key); })
      .catch(function () {});

    var err = params.get('error');
    if (err) { var box = form.querySelector('.form-errors'); box.textContent = err; box.hidden = false; }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      clearErrors(form);
      if (!form.checkValidity()) {
        var missing = {};
        form.querySelectorAll(':invalid').forEach(function (i) {
          if (i.name) missing[i.name] = [i.type === 'checkbox' ? 'Please tick this box to continue.' : (i.validity.valueMissing ? 'Please fill this in.' : 'Please check this.')];
        });
        showErrors(form, missing);
        return;
      }
      var button = form.querySelector('button[type="submit"]');
      button.disabled = true;
      token().then(function (t) {
        form.querySelector('[name="captcha_token"]').value = t || '';
        return fetch(form.action, {
          method: 'POST',
          headers: { Accept: 'application/json' },
          body: new URLSearchParams(new FormData(form)),
        });
      }).then(function (r) {
        return r.json().then(function (body) { return { status: r.status, body: body }; });
      }).then(function (res) {
        if (res.status === 200 && res.body.ok) {
          var done = form.parentNode.querySelector('.form-done');
          done.querySelector('p').textContent = res.body.message;
          form.hidden = true; done.hidden = false; done.setAttribute('tabindex', '-1'); done.focus();
          done.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else if (res.status === 422) {
          showErrors(form, res.body.errors || {});
          button.disabled = false;
        } else {
          throw new Error('unexpected');
        }
      }).catch(function () {
        // Couldn't reach the server the modern way: fall back to a normal form post so nothing is lost.
        form.submit();
      });
    });
  });
})();
