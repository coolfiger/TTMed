<?php

namespace App\Mail;

use App\Models\Platform\SignupRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Thanks the person for their interest and says what happens next. */
class SignupThanks extends Mailable
{
    public function __construct(public SignupRequest $req) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->req->type) {
            'trial' => 'Thanks for signing up for a TTMed free trial',
            'contact' => 'Thanks for contacting TTMed',
            default => 'Thanks for your interest in TTMed',
        });

    }

    public function content(): Content
    {
        return new Content(view: 'mail.signup-thanks');
    }
}
