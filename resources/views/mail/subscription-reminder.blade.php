<x-mail::message>
# Hello, {{ $tenant->name }}

@if ($kind === 'ending_soon')
@if ($summary['status'] === 'trialing')
Your free trial of Pulsar ends on **{{ $summary['ends_at'] }}** ({{ $summary['days_left'] }} {{ $summary['days_left'] === 1 ? 'day' : 'days' }} left). Choose a plan to keep using everything without interruption. Days you pay for are added after the trial, so paying now loses nothing.
@else
Your **{{ $summary['plan_label'] }}** plan is paid until **{{ $summary['ends_at'] }}** ({{ $summary['days_left'] }} {{ $summary['days_left'] === 1 ? 'day' : 'days' }} left). Renew now and the new period starts when the current one ends.
@endif
@elseif ($kind === 'ended')
Your Pulsar {{ $summary['plan_label'] }} access ended on **{{ $summary['ends_at'] }}**. You can keep working until **{{ $summary['grace_ends_at'] }}**; after that the system becomes read-only until you renew.
@else
Your Pulsar account is now **read-only**. Your data is safe and you can still view it, but nothing can be recorded until you renew.
@endif

<x-mail::button :url="$billingUrl">
Open billing
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
