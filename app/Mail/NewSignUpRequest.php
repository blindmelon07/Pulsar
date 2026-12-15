<?php

namespace App\Mail;

use App\Models\PendingSignUp;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells super admins (manual database mode) that a confirmed sign-up is waiting for its database and approval.
 */
class NewSignUpRequest extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PendingSignUp $pendingSignUp, public string $reviewUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "New sign-up waiting for approval: {$this->pendingSignUp->company_name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.new-sign-up-request');
    }
}
