<x-mail::message>
# Welcome to Pulsar, {{ $ownerName }}!

**{{ $tenant->name }}** is ready. Your business has its own private workspace at:

**{{ $address }}**

Sign in there with the email you signed up with. Share that address with your staff once you have added them as users.

<x-mail::button :url="$loginUrl">
Sign in to {{ $tenant->name }}
</x-mail::button>

You are on a free {{ $trialDays }}-day trial with every feature unlocked{{ $trialEndsAt ? ", until {$trialEndsAt}" : '' }}. Choose a plan any time from **Billing**; paid time starts after the trial, so paying early loses nothing.

**Good first steps**

1. Fill in your company details, TIN and logo under **Company settings**.
2. Add your products, or adjust the starter units and warehouse.
3. Add your staff under **Users** and give each one a role.
4. Open the **POS** and make your first sale.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
