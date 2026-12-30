<?php

namespace App\Platform;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google reCAPTCHA v3 (invisible), with the keys and minimum score from Platform → Settings.
 * Used by the website forms and the medical centres' sign-in pages.
 */
class Recaptcha
{
    public function __construct(private PlatformSettings $settings) {}

    public function configured(): bool
    {
        return (bool) $this->settings->get('recaptcha.site_key') && $this->settings->has('recaptcha.secret');
    }

    public function siteKey(): string
    {
        return (string) $this->settings->get('recaptcha.site_key', '');
    }

    public function minScore(): float
    {
        return (float) $this->settings->get('recaptcha.min_score', '0.5');
    }

    /**
     * Score for a token. Null when reCAPTCHA isn't set up or Google can't be reached (don't lock
     * people out because of that); -1 when the check failed (no token, forged, wrong action).
     */
    public function score(string $token, ?string $ip, string $action): ?float
    {
        if (!$this->configured()) return null;
        if ($token === '') return -1.0;
        try {
            $res = Http::asForm()->timeout(8)->post('https://www.google.com/recaptcha/api/siteverify', array_filter([
                'secret' => $this->settings->get('recaptcha.secret'), 'response' => $token, 'remoteip' => $ip,
            ]))->json();
        } catch (\Throwable $e) {
            Log::warning('reCAPTCHA check could not be reached: ' . $e->getMessage());
            return null;
        }
        if (!($res['success'] ?? false) || ($res['action'] ?? '') !== $action) return -1.0;
        return round((float) ($res['score'] ?? 0), 2);
    }

    /** True when the token passes (or reCAPTCHA isn't in use). */
    public function passes(string $token, ?string $ip, string $action): bool
    {
        $s = $this->score($token, $ip, $action);
        return $s === null || $s >= $this->minScore();
    }
}
