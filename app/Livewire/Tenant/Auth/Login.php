<?php

namespace App\Livewire\Tenant\Auth;

use App\Auth\LoginLockout;
use App\Models\Tenant\User;
use App\Platform\Recaptcha;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.guest')]
class Login extends Component
{
    public string $username  = '';
    public string $password  = '';
    public bool   $remember  = false;
    public string $mfaCode   = '';
    public bool   $showMfa   = false;
    private ?User $pendingUser = null;

    /** Set by the page's reCAPTCHA script just before sign-in. */
    public string $captchaToken = '';

    public function authenticate(TenantContext $tenantContext, AuditService $audit, LoginLockout $lockout, Recaptcha $recaptcha): void
    {
        $this->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
        ]);

        // Slows down anyone trying many usernames from one computer.
        $ipKey = 'login-ip:' . ($tenantContext->get()?->code ?? '-') . ':' . request()->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 30)) {
            throw ValidationException::withMessages([
                'username' => 'Too many sign-in attempts from this computer. Please try again in ' . ceil(RateLimiter::availableIn($ipKey) / 60) . ' minutes.',
            ]);
        }

        if ($lockout->captchaEnabled() && !$recaptcha->passes($this->captchaToken, request()->ip(), 'login')) {
            RateLimiter::hit($ipKey, 600);
            $this->captchaToken = '';
            throw ValidationException::withMessages([
                'username' => 'We couldn\'t confirm this sign-in came from a person. Please wait a moment and try again.',
            ]);
        }
        $this->captchaToken = '';

        $user = User::on('tenant')->where('username', $this->username)->first();

        if ($seconds = $lockout->lockedFor($this->username, $user)) {
            throw ValidationException::withMessages(['username' => $lockout->lockedMessage($seconds)]);
        }

        if (! $user || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($ipKey, 600);
            $left = $lockout->fail($this->username, $user);
            if ($left === 0) {
                if ($user) $audit->logTenant('auth.account_locked', 'User', $user->id, description: 'Locked for ' . $lockout->lockMinutes() . ' minutes after ' . $lockout->maxAttempts() . ' failed sign-ins from ' . request()->ip());
                throw ValidationException::withMessages(['username' => $lockout->lockedMessage($lockout->lockMinutes() * 60)]);
            }
            throw ValidationException::withMessages([
                'username' => 'These credentials do not match our records.' . ($left <= 2
                    ? " {$left} " . ($left === 1 ? 'attempt' : 'attempts') . ' left before the account is locked for ' . $lockout->lockMinutes() . ' minutes.'
                    : ''),
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'username' => 'Your account has been deactivated.',
            ]);
        }

        $lockout->clear($this->username);

        if ($user->mfa_enabled) {
            $this->showMfa   = true;
            session(['mfa_pending_user' => $user->id]);
            return;
        }

        $this->completeLogin($user, $tenantContext, $audit);
    }

    public function verifyMfa(TenantContext $tenantContext, AuditService $audit): void
    {
        $this->validate(['mfaCode' => 'required|digits:6']);

        $userId = session('mfa_pending_user');
        $user   = User::on('tenant')->find($userId);

        if (! $user) {
            $this->showMfa = false;
            return;
        }

        $google2fa = app(\PragmaRX\Google2FA\Google2FA::class);

        $lockout = app(LoginLockout::class);
        if ($seconds = $lockout->lockedFor($user->username, $user)) {
            $this->showMfa = false;
            session()->forget('mfa_pending_user');
            throw ValidationException::withMessages(['username' => $lockout->lockedMessage($seconds)]);
        }

        if (! $google2fa->verifyKey($user->mfa_secret, $this->mfaCode)) {
            if ($lockout->fail($user->username, $user) === 0) {
                $this->showMfa = false;
                session()->forget('mfa_pending_user');
                $audit->logTenant('auth.account_locked', 'User', $user->id, description: 'Locked after failed verification codes from ' . request()->ip());
                throw ValidationException::withMessages(['username' => $lockout->lockedMessage($lockout->lockMinutes() * 60)]);
            }
            throw ValidationException::withMessages([
                'mfaCode' => 'Invalid verification code.',
            ]);
        }
        $lockout->clear($user->username);

        session()->forget('mfa_pending_user');
        $this->completeLogin($user, $tenantContext, $audit);
    }

    private function completeLogin(User $user, TenantContext $tenantContext, AuditService $audit): void
    {
        $user->resetLoginAttempts();

        session([
            'tenant_id'   => $tenantContext->id(),
            'tenant_uuid' => $tenantContext->uuid(),
        ]);

        Auth::guard('tenant')->login($user, $this->remember);

        session()->regenerate();

        $audit->logTenant('auth.login', 'User', $user->id, description: 'Login from ' . request()->ip());

        if ($user->must_change_password) {
            $this->redirectRoute('tenant.password.change');
            return;
        }

        $this->redirectIntended(route('tenant.dashboard'));
    }

    public function render(): \Illuminate\View\View
    {
        $useCaptcha = app(LoginLockout::class)->captchaEnabled() && app(Recaptcha::class)->configured();
        return view('livewire.tenant.auth.login', ['captchaKey' => $useCaptcha ? app(Recaptcha::class)->siteKey() : null]);
    }
}
