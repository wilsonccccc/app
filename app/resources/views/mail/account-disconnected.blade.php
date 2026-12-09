<x-mail::message>
# Reconnect your {{ ucfirst($account->social) }} account

Your **{{ $account->display_name }}** ({{ ucfirst($account->social) }}) account was disconnected — usually because access was revoked on {{ ucfirst($account->social) }}'s side, such as a password change, a permissions review, or the connection expiring.

Until you reconnect it, scheduled posts to this account won't publish, and its analytics and comments will stop updating.

<x-mail::button :url="$url">
Reconnect account
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
