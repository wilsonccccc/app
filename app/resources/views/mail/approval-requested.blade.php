<x-mail::message>
# {{ $postCount > 1 ? $postCount.' posts are' : 'A post is' }} awaiting your approval

**{{ $requesterName }}** submitted {{ $postCount > 1 ? $postCount.' account variants' : 'a post' }} for your approval.

@if ($preview)
> {{ Str::limit($preview, 150) }}
@endif

<x-mail::button :url="$url">
Review {{ $postCount > 1 ? 'submission' : 'post' }}
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
