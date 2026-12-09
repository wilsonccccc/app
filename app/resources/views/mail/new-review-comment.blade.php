<x-mail::message>
# New comment on a post review

**{{ $authorName }}** left a comment:

> {{ $body }}

<x-mail::button :url="$url">
View conversation
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
