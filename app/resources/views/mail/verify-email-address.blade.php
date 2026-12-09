<x-mail::message>
# Confirm your email

Click the button below to confirm your email address and start for free. No credit card required.

<x-mail::button :url="$url">
Confirm email
</x-mail::button>

This link expires in {{ $minutes }} minutes. If it has, sign in to {{ config('app.name') }} and ask for a new one.

If you didn't create an account, you can safely ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
