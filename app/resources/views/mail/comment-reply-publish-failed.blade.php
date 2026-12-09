<x-mail::message>
# Comment Reply Failed to Publish

Your reply on **{{ $reply->account->display_name }}** ({{ ucfirst($reply->account->social) }}) failed to publish.

**Reply preview:**
> {{ Str::limit($reply->content, 150) }}

**Error:** {{ $error }}

<x-mail::button :url="$url">
Open Inbox
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
