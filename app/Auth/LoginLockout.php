<?php

namespace App\Auth;

use App\Models\Tenant\User;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sign-in lockout for a medical centre, set in Settings → Sign-in security.
 *
 * After N failed passwords for a username (5 by default) the account is locked for M minutes
 * (5 by default), from any computer. Unknown usernames are counted and locked the same way and
 * get the same messages, so the page never reveals which usernames exist. Counters are kept per
 * centre, so the same username at two centres never share a count.
 */
class LoginLockout
{
    public const DEFAULT_ATTEMPTS = 5;
    public const DEFAULT_MINUTES = 5;
    private const COUNT_WINDOW = 900; // failures older than 15 minutes stop counting

    public function __construct(private CentreSettingsService $settings, private TenantContext $tenants) {}

    public function maxAttempts(): int
    {
        return max(3, min(10, (int) $this->settings->get('auth.max_attempts', self::DEFAULT_ATTEMPTS)));
    }

    public function lockMinutes(): int
    {
        return max(1, min(60, (int) $this->settings->get('auth.lock_minutes', self::DEFAULT_MINUTES)));
    }

    public function captchaEnabled(): bool
    {
        return (bool) $this->settings->get('auth.recaptcha', true);
    }

    private function key(string $username): string
    {
        return 'login:' . ($this->tenants->get()?->code ?? '-') . ':' . mb_strtolower(trim($username));
    }

    /** Seconds left on a lock, or 0 when the account can sign in. */
    public function lockedFor(string $username, ?User $user): int
    {
        $until = Cache::get($this->key($username) . ':lock');
        $seconds = $until ? max(0, $until - time()) : 0;
        if ($user?->isLocked()) $seconds = max($seconds, (int) now()->diffInSeconds($user->locked_until, true));
        return (int) ceil($seconds);
    }

    /**
     * Record a failed password. Returns how many tries are left; 0 means the account is now locked.
     */
    public function fail(string $username, ?User $user): int
    {
        $key = $this->key($username);
        RateLimiter::hit($key, self::COUNT_WINDOW);
        $attempts = RateLimiter::attempts($key);
        $left = $this->maxAttempts() - $attempts;
        if ($user) {
            $user->login_attempts = $attempts;
            $user->save();
        }
        if ($left <= 0) {
            $seconds = $this->lockMinutes() * 60;
            Cache::put($key . ':lock', time() + $seconds, $seconds);
            RateLimiter::clear($key);
            if ($user) {
                $user->login_attempts = 0;
                $user->locked_until = now()->addSeconds($seconds);
                $user->save();
            }
            return 0;
        }
        return $left;
    }

    public function clear(string $username): void
    {
        RateLimiter::clear($this->key($username));
        Cache::forget($this->key($username) . ':lock');
    }

    /** An administrator lifting a lock early. */
    public function unlock(User $user): void
    {
        $this->clear($user->username);
        $user->login_attempts = 0;
        $user->locked_until = null;
        $user->save();
    }

    public function lockedMessage(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));
        return "This account is locked for {$minutes} more " . ($minutes === 1 ? 'minute' : 'minutes')
            . ' after too many failed sign-in attempts. Try again then, or ask your administrator to unlock it.';
    }
}
