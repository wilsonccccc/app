<x-mail::message>
# Follow-up Comment Failed to Publish

Your scheduled follow-up comment on **{{ $comment->account->name }}** ({{ ucfirst($comment->account->social) }}) failed to publish.

**Comment preview:**
> {{ Str::limit($comment->content, 150) }}

**Error:** {{ $error }}

<x-mail::button :url="$url">
View Posts
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
