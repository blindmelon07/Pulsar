<x-mail::message>
# Confirm your email

Hi {{ $pendingSignUp->name }}, thanks for signing up **{{ $pendingSignUp->company_name }}** for Pulsar.

@if ($manualApproval)
Click the button below to confirm your email. We will then prepare your workspace and email you as soon as it is ready, usually within one business day.
@else
Click the button below to confirm your email. We will then set up your workspace, which takes a few seconds.
@endif

<x-mail::button :url="$confirmUrl">
{{ $manualApproval ? 'Confirm my email' : 'Confirm and create my workspace' }}
</x-mail::button>

This link works for {{ $hours }} hours. If you did not sign up, you can ignore this email and nothing will be created.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
