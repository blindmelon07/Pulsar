<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin client for the PayMongo Checkout API (amounts in centavos, PHP only). The secret key and webhook secret come
 * from PAYMONGO_SECRET_KEY / PAYMONGO_WEBHOOK_SECRET and never leave the server.
 */
class PayMongo
{
    private const BASE_URL = 'https://api.paymongo.com/v1';

    public function isConfigured(): bool
    {
        return filled(config('services.paymongo.secret_key'));
    }

    /**
     * @param  array{amount: int, name: string, description: string, reference: string, email: string|null, success_url: string, cancel_url: string, metadata: array<string, string>}  $checkout
     * @return array{id: string, checkout_url: string}
     */
    public function createCheckoutSession(array $checkout): array
    {
        $response = $this->client()->post('/checkout_sessions', ['data' => ['attributes' => array_filter([
            'line_items' => [[
                'currency' => 'PHP',
                'amount' => $checkout['amount'],
                'name' => $checkout['name'],
                'description' => $checkout['description'],
                'quantity' => 1,
            ]],
            'payment_method_types' => config('services.paymongo.payment_methods'),
            'description' => $checkout['description'],
            'reference_number' => $checkout['reference'],
            'success_url' => $checkout['success_url'],
            'cancel_url' => $checkout['cancel_url'],
            'send_email_receipt' => true,
            'show_description' => true,
            'show_line_items' => true,
            'billing' => $checkout['email'] !== null ? ['email' => $checkout['email']] : null,
            'metadata' => $checkout['metadata'],
        ], fn (mixed $value): bool => $value !== null)]])->throw();

        return [
            'id' => (string) $response->json('data.id'),
            'checkout_url' => (string) $response->json('data.attributes.checkout_url'),
        ];
    }

    /**
     * The id of the paid payment on a checkout session, or null while it is unpaid.
     */
    public function paidPaymentId(string $checkoutSessionId): ?string
    {
        $payments = $this->client()->get("/checkout_sessions/{$checkoutSessionId}")->throw()->json('data.attributes.payments', []);

        return self::firstPaidPaymentId(is_array($payments) ? $payments : []);
    }

    /**
     * @param  array<int, mixed>  $payments
     */
    public static function firstPaidPaymentId(array $payments): ?string
    {
        foreach ($payments as $payment) {
            if (data_get($payment, 'attributes.status') === 'paid') {
                return (string) data_get($payment, 'id');
            }
        }

        return null;
    }

    /**
     * Check the Paymongo-Signature header ("t=<timestamp>,te=<test sig>,li=<live sig>"): HMAC-SHA256 of
     * "<timestamp>.<raw body>" with the webhook secret, rejecting signatures older than five minutes.
     */
    public function hasValidSignature(?string $header, string $payload): bool
    {
        $secret = (string) config('services.paymongo.webhook_secret');

        if ($secret === '' || $header === null || $header === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = (int) ($parts['t'] ?? 0);
        if ($timestamp === 0 || abs(now()->getTimestamp() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach (['te', 'li'] as $key) {
            if (($parts[$key] ?? '') !== '' && hash_equals($expected, $parts[$key])) {
                return true;
            }
        }

        return false;
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('PayMongo is not configured. Set PAYMONGO_SECRET_KEY.');
        }

        return Http::baseUrl(self::BASE_URL)
            ->withBasicAuth((string) config('services.paymongo.secret_key'), '')
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }
}
