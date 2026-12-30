<?php

namespace App\Signups;

use App\Mail\SignupReceived;
use App\Mail\SignupThanks;
use App\Mail\TrialApproved;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\SignupRequest;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPlan;
use App\Models\Platform\Tenant;
use App\Platform\PlatformMail;
use App\Platform\PlatformSettings;
use App\Services\AuditService;
use App\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Free-trial sign-ups and demo requests from the website.
 *
 * Every genuine submission is saved before any email is attempted, so a mail problem never
 * loses a lead. Bots get the same "thank you" as people (so they learn nothing), but their
 * submissions are kept aside as spam and nobody is emailed.
 */
class SignupService
{
    /** Addresses that can't be a centre's web address. */
    public const RESERVED = ['platform', 'www', 'api', 'app', 'admin', 'mail', 'smtp', 'ftp', 'demo', 'test', 'staging', 'dev',
        'support', 'help', 'status', 'docs', 'blog', 'ns1', 'ns2', 'webmail', 'cpanel', 'hestia', 'ttmed', 'login', 'signup'];

    public function __construct(private PlatformSettings $settings, private PlatformMail $mail) {}

    /**
     * Check and save a submission from the website.
     *
     * @return array{request: ?SignupRequest, spam: bool}
     * @throws ValidationException when a person left something out or typed it wrong
     */
    public function submit(array $input, ?string $ip, ?string $userAgent): array
    {
        $type = in_array($input['type'] ?? '', ['demo', 'contact'], true) ? $input['type'] : 'trial';

        // Bot traps first, before validation tells a bot which fields it got wrong.
        $trap = trim((string) ($input['company_website'] ?? '')) !== '';
        $started = (int) ($input['started'] ?? 0);
        $tooFast = $started > 0 && (now()->getTimestampMs() - $started) < 2500;
        $score = $this->captchaScore((string) ($input['captcha_token'] ?? ''), $ip);
        $minScore = (float) $this->settings->get('recaptcha.min_score', '0.5');
        $spam = $trap || $tooFast || ($score !== null && $score < $minScore) || $score === -1.0;

        $data = Validator::make($input, $this->rules($type), $this->messages(), $this->names())->validate();

        $data = array_map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : $v, $data);
        $data['email'] = strtolower($data['email']);
        if (!empty($data['subdomain'])) $data['subdomain'] = strtolower($data['subdomain']);

        // The same person pressing submit twice gets one record.
        $recent = SignupRequest::where('email', $data['email'])->where('type', $type)->where('created_at', '>', now()->subDay())->latest('id')->first();
        if ($recent) return ['request' => $recent, 'spam' => $recent->status === 'spam'];

        $req = SignupRequest::create($data + [
            'type' => $type,
            'status' => $spam ? 'spam' : 'new',
            'captcha_score' => $score !== null && $score >= 0 ? $score : null,
            'ip_address' => $ip,
            'user_agent' => mb_substr((string) $userAgent, 0, 255),
            'admin_notes' => $spam ? 'Held as spam: ' . implode(', ', array_filter([
                $trap ? 'hidden trap field filled' : null,
                $tooFast ? 'sent within 2.5 seconds of opening the page' : null,
                $score === -1.0 ? 'reCAPTCHA check failed' : null,
                $score !== null && $score >= 0 && $score < $minScore ? "reCAPTCHA score {$score} is under {$minScore}" : null,
            ])) . '.' : null,
        ]);

        if (!$spam) {
            $this->send(fn () => Mail::to($this->mail->adminRecipients())->send(new SignupReceived($req)), 'admin alert', $req);
            $this->send(fn () => Mail::to($req->email, $req->contact_name)->send(new SignupThanks($req)), 'thank-you', $req);
        }
        return ['request' => $req, 'spam' => $spam];
    }

    private function rules(string $type): array
    {
        $common = [
            'contact_name' => 'required|string|min:2|max:150',
            'email' => 'required|email:rfc|max:150',
            'phone' => 'required|string|max:30|regex:/^[0-9+()\-.\s]{7,30}$/',
            'job_title' => 'nullable|string|max:100',
            'centre_name' => 'required|string|min:2|max:150',
            'centre_type' => 'nullable|in:' . implode(',', array_keys(SignupRequest::CENTRE_TYPES)),
            'doctors' => 'nullable|integer|between:1,500',
            'branches' => 'nullable|integer|between:1,100',
            'city' => 'nullable|string|max:100',
            'current_system' => 'nullable|string|max:150',
            'heard_from' => 'nullable|string|max:100',
            'message' => 'nullable|string|max:2000',
        ];
        if ($type === 'contact') {
            return array_merge($common, [
                'phone' => 'nullable|string|max:30|regex:/^[0-9+()\-.\s]{7,30}$/',
                'centre_name' => 'nullable|string|max:150',
                'message' => 'required|string|min:5|max:2000',
            ]);
        }
        return $type === 'trial'
            ? $common + ['subdomain' => ['nullable', 'string', 'min:3', 'max:20', 'regex:/^[a-z0-9]+$/i', function ($a, $v, $fail) {
                if ($v && $this->addressTaken(strtolower($v))) $fail('That web address is already taken. Try another, or leave it blank and we\'ll choose one with you.');
            }], 'agree' => 'accepted']
            : $common + ['preferred_time' => 'nullable|string|max:150'];
    }

    private function messages(): array
    {
        return [
            'email.required' => 'Please enter your email address. We send your login details there.',
            'email.email' => 'Please check your email address.',
            'phone.regex' => 'Please enter a phone number we can reach you on.',
            'subdomain.regex' => 'Use letters and numbers only for the web address, no spaces or dashes.',
            'agree.accepted' => 'Please confirm you agree to be contacted about your trial.',
            'message.required' => 'Please write your message.',
        ];
    }

    private function names(): array
    {
        return ['contact_name' => 'your name', 'centre_name' => 'medical centre name', 'subdomain' => 'web address', 'doctors' => 'number of doctors', 'branches' => 'number of branches'];
    }

    public function addressTaken(string $code): bool
    {
        return in_array($code, self::RESERVED, true) || Tenant::where('code', $code)->exists();
    }

    /**
     * reCAPTCHA v3 score. Null when reCAPTCHA isn't set up yet (forms still work, marked as unchecked);
     * -1 when the check failed (missing or forged token, wrong site or action).
     */
    public function captchaScore(string $token, ?string $ip): ?float
    {
        $secret = $this->settings->get('recaptcha.secret');
        if (!$secret || !$this->settings->get('recaptcha.site_key')) return null;
        if ($token === '') return -1.0;
        try {
            $res = Http::asForm()->timeout(8)->post('https://www.google.com/recaptcha/api/siteverify', array_filter([
                'secret' => $secret, 'response' => $token, 'remoteip' => $ip,
            ]))->json();
        } catch (\Throwable $e) {
            Log::warning('reCAPTCHA check could not be reached: ' . $e->getMessage());
            return null; // Google unreachable: don't lose real people; the record shows it was unchecked
        }
        if (!($res['success'] ?? false) || ($res['action'] ?? '') !== 'signup') return -1.0;
        return round((float) ($res['score'] ?? 0), 2);
    }

    /**
     * Approve a free trial: create the medical centre, its admin login and a trial subscription,
     * then email the login details.
     *
     * @return array{tenant: Tenant, username: string, emailed: bool}
     */
    public function approveTrial(SignupRequest $req, PlatformUser $admin, string $code, int $planId, int $days, string $username): array
    {
        if (!$req->isOpen() && $req->status !== 'spam') throw new \RuntimeException('This sign-up has already been dealt with.');
        $code = strtolower($code);
        if ($this->addressTaken($code)) throw new \RuntimeException('That web address is already taken.');
        $plan = SubscriptionPlan::findOrFail($planId);
        $password = self::temporaryPassword();

        $tenant = Tenant::create([
            'code' => $code, 'name' => $req->centre_name, 'status' => 'trial',
            'contact_name' => $req->contact_name, 'contact_email' => $req->email, 'contact_phone' => $req->phone,
        ]);
        app(TenantProvisioningService::class)->provision($tenant, [
            'name' => $req->contact_name, 'username' => $username, 'email' => $req->email,
            'password' => $password, 'branchName' => $req->centre_name,
        ]);
        $ends = today()->addDays($days);
        Subscription::create([
            'tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => 'monthly',
            'starts_at' => today(), 'expires_at' => $ends, 'amount' => 0, 'notes' => "Free trial from website sign-up #{$req->id}",
        ]);
        $req->update(['status' => 'approved', 'tenant_id' => $tenant->id, 'handled_by' => $admin->id, 'handled_at' => now()]);

        $emailed = $this->send(fn () => Mail::to($req->email, $req->contact_name)
            ->send(new TrialApproved($req, $tenant, $username, $password, $ends)), 'login details', $req);
        app(AuditService::class)->logPlatform('signup.trial_approved', 'SignupRequest', $req->id, $tenant->id, null,
            ['code' => $code, 'plan' => $plan->name, 'days' => $days, 'emailed' => $emailed], "Approved free trial for {$req->centre_name}");

        return ['tenant' => $tenant, 'username' => $username, 'emailed' => $emailed, 'password' => $emailed ? null : $password];
    }

    public function setStatus(SignupRequest $req, PlatformUser $admin, string $status, ?string $note = null): void
    {
        if (!array_key_exists($status, SignupRequest::STATUSES) || $status === 'approved') throw new \InvalidArgumentException('Unknown status.');
        $old = $req->status;
        $req->update(['status' => $status, 'handled_by' => $admin->id, 'handled_at' => now(),
            'admin_notes' => $note !== null ? $note : $req->admin_notes]);
        app(AuditService::class)->logPlatform('signup.status_changed', 'SignupRequest', $req->id, null, ['status' => $old], ['status' => $status]);
    }

    /** A web address suggestion from the centre's name. */
    public function suggestCode(SignupRequest $req): string
    {
        $base = $req->subdomain ?: Str::of($req->centre_name)->lower()->replaceMatches('/\b(medical|centre|center|clinic|health|the|ltd|limited|and)\b/', '')->replaceMatches('/[^a-z0-9]/', '')->limit(16, '')->toString();
        $base = $base !== '' && strlen($base) >= 3 ? $base : 'centre';
        $code = $base;
        for ($i = 2; $this->addressTaken($code); $i++) $code = Str::limit($base, 17, '') . $i;
        return $code;
    }

    public static function suggestUsername(SignupRequest $req): string
    {
        $u = Str::of($req->contact_name)->ascii()->lower()->replaceMatches('/[^a-z ]/', '')->trim()->explode(' ')->filter()->values();
        $name = $u->count() > 1 ? $u->first()[0] . $u->last() : ($u->first() ?? 'admin');
        return Str::limit($name, 30, '') ?: 'admin';
    }

    /** Readable temporary password: no look-alike characters, changed at first sign-in. */
    public static function temporaryPassword(): string
    {
        $alpha = 'abcdefghjkmnpqrstuvwxyz';
        $up = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $num = '23456789';
        $p = '';
        for ($i = 0; $i < 4; $i++) $p .= $alpha[random_int(0, strlen($alpha) - 1)];
        for ($i = 0; $i < 3; $i++) $p .= $up[random_int(0, strlen($up) - 1)];
        for ($i = 0; $i < 4; $i++) $p .= $num[random_int(0, strlen($num) - 1)];
        return str_shuffle($p) . '!';
    }

    private function send(callable $fn, string $what, SignupRequest $req): bool
    {
        try {
            $fn();
            return true;
        } catch (\Throwable $e) {
            Log::error("Sign-up #{$req->id}: {$what} email failed: " . $e->getMessage());
            return false;
        }
    }
}
