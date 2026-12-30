<?php

namespace App\Mail;

use App\Models\Platform\SignupRequest;
use App\Models\Platform\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Login details for an approved free trial. The password is temporary and must be changed at first sign-in. */
class TrialApproved extends Mailable
{
    public function __construct(public SignupRequest $req, public Tenant $tenant, public string $username, public string $password, public CarbonInterface $ends) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your TTMed free trial is ready');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.trial-approved', with: [
            'loginUrl' => 'https://' . $this->tenant->code . '.' . config('tenancy.domain', 'ttmed.app') . '/login',
        ]);
    }
}
