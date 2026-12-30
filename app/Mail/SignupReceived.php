<?php

namespace App\Mail;

use App\Models\Platform\SignupRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells platform admins about a new free-trial sign-up or demo request. */
class SignupReceived extends Mailable
{
    public function __construct(public SignupRequest $req) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ['trial' => 'Free trial sign-up: ', 'demo' => 'Demo request: ', 'contact' => 'Website message from '][$this->req->type] . $this->req->displayName(),
            replyTo: [new Address($this->req->email, $this->req->contact_name)],
        );
    }

    public function content(): Content
    {
        $r = $this->req;
        $types = \App\Models\Platform\SignupRequest::CENTRE_TYPES;
        return new Content(view: 'mail.signup-received', with: [
            'url' => 'https://' . config('tenancy.platform_subdomain', 'platform') . '.' . config('tenancy.domain', 'ttmed.app') . '/platform/signups/' . $r->uuid,
            'rows' => [
                'Name' => $r->contact_name, 'Role' => $r->job_title, 'Email' => $r->email, 'Phone' => $r->phone,
                'Medical centre' => $r->centre_name, 'Type of practice' => $types[$r->centre_type] ?? $r->centre_type,
                'Web address wanted' => $r->subdomain ? $r->subdomain . '.' . config('tenancy.domain', 'ttmed.app') : null,
                'Doctors' => $r->doctors, 'Branches' => $r->branches, 'Area' => $r->city,
                'Current system' => $r->current_system, 'Best time to call' => $r->preferred_time,
                'Heard about us' => $r->heard_from, 'Message' => $r->message,
            ],
        ]);
    }
}
