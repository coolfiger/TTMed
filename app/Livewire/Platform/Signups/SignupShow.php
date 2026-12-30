<?php

namespace App\Livewire\Platform\Signups;

use App\Mail\SignupThanks;
use App\Models\Platform\SignupRequest;
use App\Models\Platform\SubscriptionPlan;
use App\Platform\PlatformSettings;
use App\Signups\SignupService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One sign-up: the details, notes, and approving a free trial (which creates the centre). */
#[Layout('layouts.platform')]
class SignupShow extends Component
{
    #[Locked] public int $signupId;

    public string $code = '';
    public string $planId = '';
    public int $days = 30;
    public string $username = '';
    public string $notes = '';
    public string $message = '';
    public string $error = '';
    public ?string $fallbackPassword = null;

    public function mount(string $uuid, PlatformSettings $settings, SignupService $svc): void
    {
        $req = SignupRequest::where('uuid', $uuid)->firstOrFail();
        $this->signupId = $req->id;
        $this->notes = (string) $req->admin_notes;
        $this->code = $svc->suggestCode($req);
        $this->username = SignupService::suggestUsername($req);
        $this->days = (int) $settings->get('signup.trial_days', 30);
        $this->planId = (string) ($settings->get('signup.plan_id') ?: SubscriptionPlan::where('is_active', true)->orderBy('monthly_price')->value('id'));
    }

    private function req(): SignupRequest
    {
        return SignupRequest::findOrFail($this->signupId);
    }

    private function admin()
    {
        return Auth::guard('platform')->user();
    }

    private function canApprove(): bool
    {
        return in_array($this->admin()?->role, ['super_admin', 'admin'], true);
    }

    public function approve(SignupService $svc): void
    {
        abort_unless($this->canApprove(), 403);
        $this->reset('message', 'error', 'fallbackPassword');
        $this->code = strtolower(trim($this->code));
        $this->validate([
            'code' => 'required|string|min:3|max:20|regex:/^[a-z0-9]+$/',
            'planId' => 'required|exists:platform.subscription_plans,id',
            'days' => 'required|integer|between:1,365',
            'username' => 'required|string|min:3|max:50|alpha_dash',
        ], ['code.regex' => 'Use lowercase letters and numbers only.'], ['code' => 'web address', 'planId' => 'plan', 'days' => 'trial length']);
        if ($svc->addressTaken($this->code)) {
            $this->addError('code', 'That web address is already taken.');
            return;
        }
        try {
            $r = $svc->approveTrial($this->req(), $this->admin(), $this->code, (int) $this->planId, $this->days, $this->username);
        } catch (\Throwable $e) {
            report($e);
            $this->error = 'The centre could not be created: ' . $e->getMessage();
            return;
        }
        $this->fallbackPassword = $r['password'];
        $this->message = $r['emailed']
            ? "Centre created. Login details were emailed to {$this->req()->email}."
            : 'Centre created, but the login email could not be sent. Give the person the details below by phone, and check Platform → Settings → Outgoing email.';
    }

    public function setStatus(string $status, SignupService $svc): void
    {
        abort_unless(in_array($status, ['new', 'contacted', 'rejected', 'spam'], true), 404);
        $this->reset('message', 'error');
        $req = $this->req();
        $wasSpam = $req->status === 'spam';
        $svc->setStatus($req, $this->admin(), $status);
        if ($wasSpam && $status === 'new') {
            try {
                Mail::to($req->email, $req->contact_name)->send(new SignupThanks($req));
            } catch (\Throwable $e) {
                report($e);
            }
            $this->message = 'Moved out of spam. The thank-you email has been sent.';
            return;
        }
        $this->message = 'Marked as ' . strtolower(SignupRequest::STATUSES[$status]) . '.';
    }

    public function saveNotes(): void
    {
        $this->validate(['notes' => 'nullable|string|max:5000']);
        $this->req()->update(['admin_notes' => $this->notes]);
        $this->message = 'Notes saved.';
    }

    public function render()
    {
        return view('livewire.platform.signups.signup-show', [
            'req' => $this->req()->load('tenant', 'handler'),
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('monthly_price')->get(['id', 'name']),
            'canApprove' => $this->canApprove(),
            'domain' => config('tenancy.domain', 'ttmed.app'),
        ]);
    }
}
