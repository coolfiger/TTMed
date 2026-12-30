<?php

namespace App\Livewire\Tenant\Auth;

use App\Models\Tenant\User;
use App\Notifications\Tenant\ResetPasswordNotification;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class ForgotPassword extends Component
{
    public string $email  = '';
    public bool   $sent   = false;
    public string $captchaToken = '';

    public function sendLink(TenantContext $tenantContext): void
    {
        $this->validate(['email' => 'required|email|max:150']);

        // A few requests per computer, and invisible reCAPTCHA, so the page can't be used to flood inboxes.
        $key = 'forgot:' . ($tenantContext->get()?->code ?? '-') . ':' . request()->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Too many requests. Please try again in a few minutes.');
            return;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 900);
        if (app(\App\Auth\LoginLockout::class)->captchaEnabled()
            && !app(\App\Platform\Recaptcha::class)->passes($this->captchaToken, request()->ip(), 'forgot_password')) {
            $this->captchaToken = '';
            $this->addError('email', 'We couldn\'t confirm this request came from a person. Please wait a moment and try again.');
            return;
        }
        $this->captchaToken = '';

        $user = User::on('tenant')->where('email', $this->email)->first();

        if ($user) {
            $token = Str::random(64);

            DB::connection('tenant')->table('password_reset_tokens')->upsert(
                ['email' => $user->email, 'token' => Hash::make($token), 'created_at' => now()],
                ['email'],
                ['token', 'created_at'],
            );

            $user->notify(new ResetPasswordNotification($token, $tenantContext->get()->code));
        }

        // Always show success to prevent email enumeration
        $this->sent = true;
    }

    public function render(): \Illuminate\View\View
    {
        $captcha = app(\App\Auth\LoginLockout::class)->captchaEnabled() && app(\App\Platform\Recaptcha::class)->configured();
        return view('livewire.tenant.auth.forgot-password', ['captchaKey' => $captcha ? app(\App\Platform\Recaptcha::class)->siteKey() : null]);
    }
}
