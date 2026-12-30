{{--
    Invisible Google reCAPTCHA v3 for a form. Pass $captchaKey (the site key, or null when it
    isn't in use). window.ttmedCaptcha(action) resolves to a token, or '' if reCAPTCHA isn't
    loaded, so the form still works when Google is unreachable (the server then decides).
--}}
@if($captchaKey)
    @once
    <script src="https://www.google.com/recaptcha/api.js?render={{ urlencode($captchaKey) }}" async defer></script>
    <style>.grecaptcha-badge { visibility: hidden; }</style>
    <script>
        window.ttmedCaptcha = function (action) {
            return new Promise(function (resolve) {
                if (!window.grecaptcha) return resolve('');
                window.grecaptcha.ready(function () {
                    window.grecaptcha.execute(@js($captchaKey), { action: action }).then(resolve, function () { resolve(''); });
                });
            });
        };
    </script>
    @endonce
    <p class="mt-4 text-[11px] leading-snug text-slate-400">Protected by reCAPTCHA. The Google <a href="https://policies.google.com/privacy" class="underline" target="_blank" rel="noopener">Privacy Policy</a> and <a href="https://policies.google.com/terms" class="underline" target="_blank" rel="noopener">Terms of Service</a> apply.</p>
@endif
