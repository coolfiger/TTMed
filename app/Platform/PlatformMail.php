<?php

namespace App\Platform;

use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Mail\Message;

/**
 * All mail TTMed sends goes through one SMTP2GO account, set in Platform → Settings, and comes
 * from one address (noreply@ttmed.app). A centre's mail carries the centre's name as the sender
 * and the centre's own email as Reply-To, so replies reach the centre, not TTMed.
 *
 * Until the platform settings are saved, the MAIL_* values in .env are used (also SMTP2GO).
 */
class PlatformMail
{
    public const DEFAULT_HOST = 'mail.smtp2go.com';
    public const DEFAULT_PORT = 2525;
    public const DEFAULT_FROM = 'noreply@ttmed.app';

    /** Where website enquiries go until Platform → Settings says otherwise. */
    public const DEFAULT_ENQUIRIES = 'sales@chakraltd.com';

    public function __construct(private PlatformSettings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('mail.enabled', false)
            && $this->settings->has('mail.username') && $this->settings->has('mail.password');
    }

    /** Point Laravel's mailer at SMTP2GO with the platform settings. Runs before any mail is sent. */
    public function apply(): void
    {
        if (!$this->enabled()) return;
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $this->settings->get('mail.host', self::DEFAULT_HOST),
            'mail.mailers.smtp.port' => (int) $this->settings->get('mail.port', self::DEFAULT_PORT),
            'mail.mailers.smtp.encryption' => $this->settings->get('mail.encryption', 'tls') === 'none' ? null : $this->settings->get('mail.encryption', 'tls'),
            'mail.mailers.smtp.scheme' => (int) $this->settings->get('mail.port', self::DEFAULT_PORT) === 465 ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => $this->settings->get('mail.username'),
            'mail.mailers.smtp.password' => $this->settings->get('mail.password'),
            'mail.from.address' => $this->fromAddress(),
            'mail.from.name' => $this->settings->get('mail.from_name', 'TTMed'),
        ]);
    }

    /** Re-read settings into a mailer that is already built (after Platform → Settings is saved). */
    public function reload(): void
    {
        $this->settings->flush();
        $this->apply();
        app('mail.manager')->purge('smtp');
    }

    public function fromAddress(): string
    {
        return $this->settings->get('mail.from_address') ?: (config('mail.from.address') ?: self::DEFAULT_FROM);
    }

    /**
     * Sender for a medical centre's mail: noreply@ttmed.app, shown with the centre's name,
     * with replies going to the centre's own address.
     */
    public function asCentre(Message $message): Message
    {
        $settings = app(CentreSettingsService::class);
        $name = trim((string) $settings->get('centre_name', '')) ?: (app(TenantContext::class)->get()?->name ?? 'TTMed');
        $message->from($this->fromAddress(), $name);
        $reply = trim((string) $settings->get('centre_email', ''));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) $message->replyTo($reply, $name);
        return $message;
    }

    /**
     * Where website enquiries (free trials, demo requests, contact messages) go: the addresses
     * in Platform → Settings, or sales@chakraltd.com when none are saved.
     */
    public function adminRecipients(): array
    {
        $list = collect(preg_split('/[\s,;]+/', (string) $this->settings->get('signup.notify_emails', self::DEFAULT_ENQUIRIES)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();
        return $list ?: [self::DEFAULT_ENQUIRIES];
    }
}
