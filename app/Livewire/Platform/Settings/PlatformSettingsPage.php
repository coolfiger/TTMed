<?php

namespace App\Livewire\Platform\Settings;

use App\Models\Platform\SubscriptionPlan;
use App\Platform\PlatformMail;
use App\Platform\PlatformSettings;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Platform → Settings: outgoing mail (SMTP2GO), Google reCAPTCHA for the website forms,
 * and how free-trial sign-ups are handled. Super admins only. Secrets are write-only.
 */
#[Layout('layouts.platform')]
class PlatformSettingsPage extends Component
{
    // Mail
    public bool $mailEnabled = false;
    public string $mailHost = PlatformMail::DEFAULT_HOST;
    public int $mailPort = PlatformMail::DEFAULT_PORT;
    public string $mailEncryption = 'tls';
    public string $mailUsername = '';
    public string $mailPassword = '';
    public bool $hasMailPassword = false;
    public string $mailFromAddress = PlatformMail::DEFAULT_FROM;
    public string $mailFromName = 'TTMed';
    public string $testTo = '';

    // reCAPTCHA (v3, invisible)
    public string $recaptchaSiteKey = '';
    public string $recaptchaSecret = '';
    public bool $hasRecaptchaSecret = false;
    public string $recaptchaMinScore = '0.5';

    // Sign-ups
    public string $notifyEmails = '';
    public int $trialDays = 30;
    public string $trialPlanId = '';
    public string $websiteUrl = 'https://ttmed.app';
    public string $phones = PlatformSettings::DEFAULT_PHONES;

    public bool $apiEnabled = true;
    public string $saved = '';
    public string $mailResult = '';

    private function guard(): void
    {
        abort_unless(Auth::guard('platform')->user()?->isSuperAdmin(), 403);
    }

    public function mount(PlatformSettings $s): void
    {
        $this->guard();
        $this->mailEnabled = (bool) $s->get('mail.enabled', false);
        $this->apiEnabled = (string) $s->get('api.enabled', '1') !== '0';
        $this->mailHost = (string) $s->get('mail.host', PlatformMail::DEFAULT_HOST);
        $this->mailPort = (int) $s->get('mail.port', PlatformMail::DEFAULT_PORT);
        $this->mailEncryption = (string) $s->get('mail.encryption', 'tls');
        $this->mailUsername = (string) $s->get('mail.username', '');
        $this->hasMailPassword = $s->has('mail.password');
        $this->mailFromAddress = (string) $s->get('mail.from_address', PlatformMail::DEFAULT_FROM);
        $this->mailFromName = (string) $s->get('mail.from_name', 'TTMed');
        $this->recaptchaSiteKey = (string) $s->get('recaptcha.site_key', '');
        $this->hasRecaptchaSecret = $s->has('recaptcha.secret');
        $this->recaptchaMinScore = (string) $s->get('recaptcha.min_score', '0.5');
        $this->notifyEmails = (string) $s->get('signup.notify_emails', PlatformMail::DEFAULT_ENQUIRIES);
        $this->trialDays = (int) $s->get('signup.trial_days', 30);
        $this->trialPlanId = (string) $s->get('signup.plan_id', '');
        $this->websiteUrl = (string) $s->get('website.url', 'https://ttmed.app');
        $this->phones = $s->phones();
        $this->testTo = (string) Auth::guard('platform')->user()?->email;
    }

    public function saveMail(PlatformSettings $s, PlatformMail $mail, AuditService $audit): void
    {
        $this->guard();
        $this->reset('saved', 'mailResult');
        $this->validate([
            'mailHost' => 'required|string|max:150',
            'mailPort' => 'required|integer|in:25,465,587,2525,8025,80',
            'mailEncryption' => 'required|in:tls,ssl,none',
            'mailUsername' => 'nullable|string|max:150|required_if:mailEnabled,true',
            'mailPassword' => 'nullable|string|max:200',
            'mailFromAddress' => 'required|email|max:150',
            'mailFromName' => 'required|string|max:100',
        ], ['mailUsername.required_if' => 'Enter the SMTP2GO username to switch mail on.'], ['mailPort' => 'port']);
        if ($this->mailEnabled && !$this->hasMailPassword && $this->mailPassword === '') {
            $this->addError('mailPassword', 'Enter the SMTP2GO password to switch mail on.');
            return;
        }
        $s->set('mail.enabled', $this->mailEnabled, 'boolean');
        $s->set('mail.host', trim($this->mailHost));
        $s->set('mail.port', $this->mailPort, 'integer');
        $s->set('mail.encryption', $this->mailEncryption);
        $s->set('mail.username', trim($this->mailUsername));
        $s->set('mail.from_address', strtolower(trim($this->mailFromAddress)));
        $s->set('mail.from_name', trim($this->mailFromName));
        if ($this->mailPassword !== '') {
            $s->set('mail.password', $this->mailPassword, 'encrypted');
            $this->hasMailPassword = true;
            $this->mailPassword = '';
        }
        $mail->reload();
        $audit->logPlatform('platform.settings.mail_updated', null, null, null, null,
            ['enabled' => $this->mailEnabled, 'host' => $this->mailHost, 'port' => $this->mailPort, 'from' => $this->mailFromAddress], 'Updated platform mail settings');
        $this->saved = 'Mail settings saved.' . ($this->mailEnabled ? ' All TTMed email now goes through SMTP2GO.' : ' Platform mail is off; the server\'s .env settings are used.');
    }

    public function sendTest(PlatformMail $mail): void
    {
        $this->guard();
        $this->reset('saved', 'mailResult');
        $this->validate(['testTo' => 'required|email']);
        try {
            $mail->reload();
            Mail::raw("This is a test from TTMed platform settings.\n\nIf you can read this, email from TTMed is working through " . config('mail.mailers.smtp.host') . '.',
                fn ($m) => $m->to($this->testTo)->subject('TTMed mail test'));
            $this->mailResult = 'ok:Test email sent to ' . $this->testTo . '. Check the inbox and the SMTP2GO activity log.';
        } catch (\Throwable $e) {
            $this->mailResult = 'error:' . mb_strimwidth($e->getMessage(), 0, 300, '…');
        }
    }

    public function saveRecaptcha(PlatformSettings $s, AuditService $audit): void
    {
        $this->guard();
        $this->reset('saved', 'mailResult');
        $this->validate([
            'recaptchaSiteKey' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_\-]*$/',
            'recaptchaSecret' => 'nullable|string|max:100',
            'recaptchaMinScore' => 'required|numeric|between:0.1,0.9',
        ], [], ['recaptchaSiteKey' => 'site key', 'recaptchaMinScore' => 'minimum score']);
        $s->set('recaptcha.site_key', trim($this->recaptchaSiteKey));
        $s->set('recaptcha.min_score', (string) round((float) $this->recaptchaMinScore, 1));
        if ($this->recaptchaSecret !== '') {
            $s->set('recaptcha.secret', trim($this->recaptchaSecret), 'encrypted');
            $this->hasRecaptchaSecret = true;
            $this->recaptchaSecret = '';
        }
        $audit->logPlatform('platform.settings.recaptcha_updated', null, null, null, null, ['site_key_set' => $this->recaptchaSiteKey !== ''], 'Updated reCAPTCHA settings');
        $this->saved = 'reCAPTCHA settings saved.';
    }

    /** Emergency stop: the API refuses every request at every centre while this is off. */
    public function saveApi(PlatformSettings $s, AuditService $audit): void
    {
        $this->guard();
        $s->set('api.enabled', $this->apiEnabled ? '1' : '0');
        $audit->logPlatform('platform.api_' . ($this->apiEnabled ? 'enabled' : 'disabled'), 'PlatformSettings', null, null, null, null,
            'API ' . ($this->apiEnabled ? 'allowed' : 'stopped') . ' for all centres');
        $this->saved = $this->apiEnabled ? 'Centres can use the API (each centre still switches it on itself).' : 'The API is stopped for every centre.';
    }

    public function saveSignups(PlatformSettings $s, AuditService $audit): void
    {
        $this->guard();
        $this->reset('saved', 'mailResult');
        $this->validate([
            'notifyEmails' => ['nullable', 'string', 'max:500', function ($a, $v, $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $v, -1, PREG_SPLIT_NO_EMPTY) as $e) {
                    if (!filter_var($e, FILTER_VALIDATE_EMAIL)) $fail("\"{$e}\" is not an email address.");
                }
            }],
            'trialDays' => 'required|integer|between:1,365',
            'trialPlanId' => 'nullable|exists:platform.subscription_plans,id',
            'websiteUrl' => 'required|url:https|max:150',
            'phones' => 'required|string|max:150',
        ], [], ['trialPlanId' => 'trial plan', 'websiteUrl' => 'website address', 'phones' => 'phone numbers']);
        $s->set('signup.notify_emails', implode(', ', preg_split('/[\s,;]+/', trim($this->notifyEmails), -1, PREG_SPLIT_NO_EMPTY)));
        $s->set('signup.trial_days', $this->trialDays, 'integer');
        $s->set('signup.plan_id', $this->trialPlanId);
        $s->set('website.url', rtrim($this->websiteUrl, '/'));
        $s->set('contact.phones', trim($this->phones));
        $audit->logPlatform('platform.settings.signups_updated', null, null, null, null, ['trial_days' => $this->trialDays], 'Updated sign-up settings');
        $this->saved = 'Sign-up settings saved.';
    }

    public function render()
    {
        return view('livewire.platform.settings.platform-settings', [
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('monthly_price')->get(['id', 'name']),
            'recipients' => app(PlatformMail::class)->adminRecipients(),
        ]);
    }
}
