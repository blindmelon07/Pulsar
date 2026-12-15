<x-mail::message>
# Payment received

Thank you! We received your payment for **{{ $tenant->name }}**.

<x-mail::table>
| | |
|:--|--:|
| Receipt no. | {{ $receiptNumber }} |
| Date paid | {{ $payment->paid_at?->toFormattedDateString() }} |
| Plan | {{ $payment->plan->label() }} ({{ $payment->months }} {{ $payment->months === 1 ? 'month' : 'months' }}) |
| Covers | {{ $payment->period_start?->toFormattedDateString() }} to {{ $payment->period_end?->toFormattedDateString() }} |
| Payment method | {{ $method }} |
@if ($payment->reference)
| Reference | {{ $payment->reference }} |
@endif
| **Amount** | **PHP {{ $amount }}** |
</x-mail::table>

Your {{ $payment->plan->label() }} plan is active until **{{ $payment->period_end?->toFormattedDateString() }}**.

<x-mail::button :url="$billingUrl">
View billing
</x-mail::button>

This is an acknowledgement of payment.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
