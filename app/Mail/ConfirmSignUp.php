<?php

namespace App\Mail;

use App\Models\PendingSignUp;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The link that finishes a sign-up: the business and its database are created only when it is opened.
 */
class ConfirmSignUp extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public PendingSignUp $pendingSignUp, public string $confirmUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Confirm your email to create {$this->pendingSignUp->company_name} on Pulsar");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.confirm-sign-up', with: [
            'hours' => (int) config('pulsar.sign_up.link_hours'),
            'manualApproval' => config('pulsar.tenant_databases') === 'manual',
        ]);
    }
}
