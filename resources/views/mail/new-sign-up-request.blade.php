<x-mail::message>
# New sign-up waiting for approval

**{{ $pendingSignUp->company_name }}** ({{ $pendingSignUp->subdomain }}) confirmed their email. The owner is {{ $pendingSignUp->name }}, {{ $pendingSignUp->email }}.

To finish it, create an empty MySQL database and user in your hosting control panel, then approve the request with that database's name, user and password.

<x-mail::button :url="$reviewUrl">
Review sign-up requests
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
