<?php

namespace App\Livewire\Tenant\Settings;

use App\Jobs\RunTenantBackupJob;
use App\Services\AuditService;
use App\Services\BackupService;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app-workspace')]
class CentreSettings extends Component
{
    use WithFileUploads;
    // General
    public string $centreName = '';
    public string $centreAddress = '';
    public string $centrePhone = '';
    public string $centreEmail = '';
    public string $centreWebsite = '';
    public string $timezone         = 'America/Port_of_Spain';
    public string $currency         = 'TTD';
    public string $bloodGlucoseUnit = 'mmol_l';
    public string $taxLabel = 'VAT';
    public string $taxRate = '12.5';
    public bool $taxEnabled = false;

    // Email (SMTP2GO)

    // Backup schedule
    public string $backupFrequency = 'daily';
    public int    $backupHour      = 2;
    public int    $backupDay       = 0;
    public int    $backupRetain    = 7;

    public string  $activeTab       = 'general';
    public string  $testEmailTo     = '';

    // Sign-in security
    public int  $maxAttempts    = \App\Auth\LoginLockout::DEFAULT_ATTEMPTS;
    public int  $lockMinutes    = \App\Auth\LoginLockout::DEFAULT_MINUTES;
    public bool $loginRecaptcha = true;

    // Thank-you email after checkout
    public bool   $checkoutThanks       = true;
    public bool   $checkoutInvoice      = true;
    public bool   $checkoutPrescription = true;
    public bool   $checkoutInstructions = true;
    public string $checkoutMessage      = '';
    public ?string $testEmailStatus = null;
    public ?string $backupStatus    = null;

    // Queue screen
    public string $queueScreenTimezone    = 'America/Port_of_Spain';
    public string $queueScreenRssUrl      = '';
    public int    $queueScreenCallSeconds = 15;

    // Branding (white label): one logo for login pages, menu, browser tab and printed documents
    public        $logoFile       = null;
    public bool   $customLogo     = false;
    public bool   $hasLogo        = false;
    public string $brandingError  = '';

    public function mount(TenantContext $tenantContext): void
    {
        $settings = app(CentreSettingsService::class);

        $tenant              = $tenantContext->get();
        $this->backupFrequency = $tenant->backup_frequency ?? 'daily';
        $this->backupHour    = (int) ($tenant->backup_hour ?? 2);
        $this->backupDay     = (int) ($tenant->backup_day ?? 0);
        $this->backupRetain  = (int) ($tenant->backup_retain ?? 7);

        $this->centreName    = $settings->get('centre_name', '');
        $this->centreAddress = $settings->get('centre_address', '');
        $this->centrePhone   = $settings->get('centre_phone', '');
        $this->centreEmail   = $settings->get('centre_email', '');
        $this->centreWebsite = $settings->get('centre_website', '');
        $this->timezone         = $settings->get('timezone', 'America/Port_of_Spain');
        $this->currency         = $settings->get('currency', 'TTD');
        $this->bloodGlucoseUnit = $settings->get('blood_glucose_unit', 'mmol_l');
        $this->taxLabel      = $settings->get('tax_label', 'VAT');
        $this->taxRate       = $settings->get('tax_rate', '12.5');
        $this->taxEnabled    = (bool) $settings->get('tax_enabled', false);


        $lockout = app(\App\Auth\LoginLockout::class);
        $this->maxAttempts    = $lockout->maxAttempts();
        $this->lockMinutes    = $lockout->lockMinutes();
        $this->loginRecaptcha = $lockout->captchaEnabled();

        $this->checkoutThanks       = (bool) $settings->get('email.checkout_thanks', true);
        $this->checkoutInvoice      = (bool) $settings->get('email.checkout_attach_invoice', true);
        $this->checkoutPrescription = (bool) $settings->get('email.checkout_attach_prescription', true);
        $this->checkoutInstructions = (bool) $settings->get('email.checkout_include_instructions', true);
        $this->checkoutMessage      = (string) $settings->get('email.checkout_message', '');

        $branding = app(\App\Branding\Branding::class);
        $branding->active(); // brings an upload from the earlier Branding tab across, once
        $this->hasLogo    = $branding->hasUpload();
        $this->customLogo = (bool) $settings->get('branding.custom_logo', false) && $this->hasLogo;

        $this->queueScreenTimezone    = $settings->get('queue_screen_timezone', 'America/Port_of_Spain');
        $this->queueScreenRssUrl      = $settings->get('queue_screen_rss_url', '');
        $this->queueScreenCallSeconds = (int) $settings->get('queue_screen_call_seconds', 15);
    }

    public function updatedLogoFile(): void
    {
        $this->checkPermission('settings.manage');
        $this->brandingError = '';
        $this->validate(['logoFile' => 'required|file|max:' . \App\Branding\Branding::MAX_UPLOAD_KB . '|mimes:png,jpg,jpeg,webp'],
            ['logoFile.mimes' => 'Upload the logo as a PNG, JPG or WebP image.', 'logoFile.max' => 'The logo must be 4 MB or less.']);
        $path = $this->logoFile->getRealPath();
        try {
            app(\App\Branding\Branding::class)->store($path);
            $this->hasLogo = $this->customLogo = true;
            session()->flash('branding_saved', 'Logo saved and switched on. Your login page, menu, browser tab and printed documents now show it.');
        } catch (\App\Branding\BrandingException $e) {
            $this->brandingError = $e->getMessage();
        } finally {
            @unlink($path);
            $this->logoFile = null;
        }
    }

    public function updatedCustomLogo(bool $on): void
    {
        $this->checkPermission('settings.manage');
        $this->brandingError = '';
        try {
            app(\App\Branding\Branding::class)->setEnabled($on);
            session()->flash('branding_saved', $on ? 'Your logo is switched on.' : 'Switched back to the TTMed logo. Your uploaded logo is kept for later.');
        } catch (\App\Branding\BrandingException $e) {
            $this->customLogo = false;
            $this->brandingError = $e->getMessage();
        }
    }

    public function removeLogo(): void
    {
        $this->checkPermission('settings.manage');
        app(\App\Branding\Branding::class)->remove();
        $this->hasLogo = $this->customLogo = false;
        session()->flash('branding_saved', 'Logo removed. TTMed\'s logo is shown again.');
    }

    public function saveGeneral(): void
    {
        $this->validate([
            'centreName'       => 'required|string|max:200',
            'centreEmail'      => 'nullable|email|max:150',
            'timezone'         => 'required|string|max:60',
            'taxRate'          => 'required|numeric|min:0|max:100',
            'bloodGlucoseUnit' => 'required|in:mmol_l,mg_dl',
        ]);

        $settings = app(CentreSettingsService::class);
        $settings->setMany([
            'centre_name'        => $this->centreName,
            'centre_address'     => $this->centreAddress,
            'centre_phone'       => $this->centrePhone,
            'centre_email'       => $this->centreEmail,
            'centre_website'     => $this->centreWebsite,
            'timezone'           => $this->timezone,
            'currency'           => $this->currency,
            'tax_label'          => $this->taxLabel,
            'tax_rate'           => $this->taxRate,
            'blood_glucose_unit' => $this->bloodGlucoseUnit,
        ]);
        $settings->set('tax_enabled', $this->taxEnabled, 'boolean');

        app(AuditService::class)->logTenant('settings.general.updated');

        session()->flash('message', 'General settings saved.');
    }

    public function saveSecurity(): void
    {
        $this->checkPermission('settings.manage');
        $this->validate([
            'maxAttempts' => 'required|integer|between:3,10',
            'lockMinutes' => 'required|integer|between:1,60',
        ], [], ['maxAttempts' => 'number of attempts', 'lockMinutes' => 'lock time']);
        $s = app(CentreSettingsService::class);
        $old = ['max_attempts' => (int) $s->get('auth.max_attempts', 5), 'lock_minutes' => (int) $s->get('auth.lock_minutes', 5), 'recaptcha' => (bool) $s->get('auth.recaptcha', true)];
        $s->set('auth.max_attempts', (string) $this->maxAttempts, 'integer');
        $s->set('auth.lock_minutes', (string) $this->lockMinutes, 'integer');
        $s->set('auth.recaptcha', $this->loginRecaptcha ? '1' : '0', 'boolean');
        app(AuditService::class)->logTenant('settings.signin_security_updated', null, null, $old,
            ['max_attempts' => $this->maxAttempts, 'lock_minutes' => $this->lockMinutes, 'recaptcha' => $this->loginRecaptcha]);
        session()->flash('security_saved', 'Saved. The sign-in page uses these settings now.');
    }

    public function unlockUser(int $userId): void
    {
        $actor = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        abort_unless($actor && ($actor->hasPermission('users.manage') || $actor->hasPermission('settings.manage')), 403);
        $user = \App\Models\Tenant\User::on('tenant')->findOrFail($userId);
        app(\App\Auth\LoginLockout::class)->unlock($user);
        app(AuditService::class)->logTenant('auth.account_unlocked', 'User', $user->id, description: "Unlocked {$user->username}");
        session()->flash('security_saved', "{$user->name} can sign in again.");
    }

    public function saveCheckoutEmail(): void
    {
        $this->checkPermission('settings.manage');
        $this->validate(['checkoutMessage' => 'nullable|string|max:1000']);
        $s = app(CentreSettingsService::class);
        $s->set('email.checkout_thanks', $this->checkoutThanks ? '1' : '0', 'boolean');
        $s->set('email.checkout_attach_invoice', $this->checkoutInvoice ? '1' : '0', 'boolean');
        $s->set('email.checkout_attach_prescription', $this->checkoutPrescription ? '1' : '0', 'boolean');
        $s->set('email.checkout_include_instructions', $this->checkoutInstructions ? '1' : '0', 'boolean');
        $s->set('email.checkout_message', trim($this->checkoutMessage));
        app(AuditService::class)->logTenant('settings.checkout_email_updated', null, null, null,
            ['enabled' => $this->checkoutThanks, 'invoice' => $this->checkoutInvoice, 'prescription' => $this->checkoutPrescription, 'instructions' => $this->checkoutInstructions]);
        session()->flash('checkout_email_saved', 'Saved.');
    }

    /** Send a test message the way patient emails go: platform SMTP2GO, in this centre's name. */
    public function sendTestEmail(): void
    {
        $this->checkPermission('settings.manage');
        $this->validate(['testEmailTo' => 'required|email']);
        try {
            \Illuminate\Support\Facades\Mail::raw(
                'This is a test email from ' . ($this->centreName ?: 'your medical centre') . ' through TTMed. If you can read this, patient emails will reach their inbox.',
                fn ($m) => app(\App\Platform\PlatformMail::class)->asCentre($m)->to($this->testEmailTo)->subject('TTMed email test')
            );
            $this->testEmailStatus = 'success';
        } catch (\Throwable $e) {
            report($e);
            $this->testEmailStatus = 'error:The email could not be sent. Ask TTMed support to check the platform mail settings.';
        }
    }

    public function saveBackupSchedule(TenantContext $tenantContext): void
    {
        $this->checkPermission('settings.manage');

        $this->validate([
            'backupFrequency' => 'required|in:disabled,daily,weekly',
            'backupHour'      => 'required|integer|between:0,23',
            'backupDay'       => 'required|integer|between:0,6',
            'backupRetain'    => 'required|integer|between:1,30',
        ]);

        $tenantContext->get()->update([
            'backup_frequency' => $this->backupFrequency,
            'backup_hour'      => $this->backupHour,
            'backup_day'       => $this->backupDay,
            'backup_retain'    => $this->backupRetain,
        ]);

        app(AuditService::class)->logTenant('settings.backup.schedule_updated', 'Tenant', $tenantContext->get()->id);

        session()->flash('message', 'Backup schedule saved.');
    }

    public function triggerBackup(TenantContext $tenantContext): void
    {
        $this->checkPermission('settings.manage');

        RunTenantBackupJob::dispatch($tenantContext->get())->onQueue('backups');

        $this->backupStatus = 'queued';
    }

    public function saveQueueScreen(): void
    {
        $this->checkPermission('settings.manage');

        $this->validate([
            'queueScreenTimezone'    => 'required|string|max:60',
            'queueScreenRssUrl'      => 'nullable|url|max:500',
            'queueScreenCallSeconds' => 'required|integer|min:5|max:120',
        ]);

        app(CentreSettingsService::class)->setMany([
            'queue_screen_timezone'     => $this->queueScreenTimezone,
            'queue_screen_rss_url'      => $this->queueScreenRssUrl ?: '',
            'queue_screen_call_seconds' => (string) $this->queueScreenCallSeconds,
        ]);

        app(AuditService::class)->logTenant('settings.queue_screen.updated');

        session()->flash('message', 'Queue screen settings saved.');
    }

    private function checkPermission(string $perm): void
    {
        $user = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        if (!$user || !$user->hasPermission($perm)) {
            abort(403);
        }
    }

    public function render(TenantContext $tenantContext, BackupService $backupService): \Illuminate\View\View
    {
        $backups = $this->activeTab === 'backups'
            ? $backupService->listBackups($tenantContext->get())
            : [];

        return view('livewire.tenant.settings.centre-settings', [
            'timezones'      => \DateTimeZone::listIdentifiers(\DateTimeZone::AMERICA),
            'backups'        => $backups,
            'backupLastRun'  => $tenantContext->get()->backup_last_run_at,
            'lockedUsers'    => $this->activeTab === 'security'
                ? \App\Models\Tenant\User::on('tenant')->where('locked_until', '>', now())->orderBy('name')->get(['id', 'name', 'username', 'locked_until'])
                : collect(),
            'recaptchaReady' => app(\App\Platform\Recaptcha::class)->configured(),
        ]);
    }
}
