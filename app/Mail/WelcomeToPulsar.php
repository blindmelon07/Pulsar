<?php

namespace App\Mail;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the owner right after sign-up: their sign-in address, the trial end date and first steps.
 */
class WelcomeToPulsar extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Tenant $tenant, public string $ownerName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Welcome to Pulsar, {$this->tenant->name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.welcome', with: [
            'loginUrl' => $this->tenant->url('login'),
            'address' => rtrim((string) preg_replace('#^https?://#', '', $this->tenant->url()), '/'),
            'trialEndsAt' => $this->tenant->trial_ends_at?->toFormattedDateString(),
            'trialDays' => (int) config('pulsar.billing.trial_days'),
        ]);
    }
}
