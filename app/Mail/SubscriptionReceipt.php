<?php

namespace App\Mail;

use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Acknowledgement of a subscription payment (PayMongo or recorded by a super admin), sent to the business owner.
 */
class SubscriptionReceipt extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public SubscriptionPayment $payment, public Tenant $tenant) {}

    public function receiptNumber(): string
    {
        return 'PULSAR-'.str_pad((string) $this->payment->id, 6, '0', STR_PAD_LEFT);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Payment received: Pulsar {$this->payment->plan->label()} plan ({$this->receiptNumber()})");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.subscription-receipt', with: [
            'receiptNumber' => $this->receiptNumber(),
            'amount' => number_format((float) Money::fromCents($this->payment->amount), 2),
            'method' => $this->payment->method === SubscriptionPayment::METHOD_PAYMONGO ? 'Online (PayMongo)' : 'Bank transfer / cash',
            'billingUrl' => $this->tenant->url('billing'),
        ]);
    }
}
