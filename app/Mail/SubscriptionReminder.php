<?php

namespace App\Mail;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a business owner that the trial or paid period is about to end, has ended, or that the account is now
 * read-only. Sent by `pulsar:subscription-reminders`.
 */
class SubscriptionReminder extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  'ending_soon'|'ended'|'read_only'  $kind
     */
    public function __construct(public Tenant $tenant, public string $kind) {}

    public function envelope(): Envelope
    {
        $summary = $this->tenant->subscriptionSummary();
        $what = $summary['status'] === 'trialing' ? 'free trial' : 'subscription';

        return new Envelope(subject: match ($this->kind) {
            'ending_soon' => "Your Pulsar {$what} ends in {$summary['days_left']} day".($summary['days_left'] === 1 ? '' : 's'),
            'ended' => 'Your Pulsar subscription has ended',
            default => 'Your Pulsar account is now read-only',
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.subscription-reminder', with: [
            'summary' => $this->tenant->subscriptionSummary(),
            'billingUrl' => $this->tenant->url('billing'),
        ]);
    }
}
