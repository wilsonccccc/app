<x-mail::message>
# {{ count($connected) === 1 ? 'An account was connected' : 'Accounts were connected' }}

Your client used the client link you sent them to connect {{ count($connected) === 1 ? 'this account' : 'these accounts' }} to **{{ $spaceName }}**:

@foreach ($connected as $item)
- **{{ $item['name'] }}** ({{ $item['platform'] }})
@endforeach

<x-mail::button :url="$url">
View accounts
</x-mail::button>

Didn't expect this? Remove the account and revoke the link from your accounts settings.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
