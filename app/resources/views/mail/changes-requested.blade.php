<x-mail::message>
# Changes requested on your post

Your post was sent back for changes before it can be published.

@if ($comment)
**Feedback:**
> {{ $comment }}
@endif

@if ($preview)
**Post:**
> {{ Str::limit($preview, 150) }}
@endif

<x-mail::button :url="$url">
Edit and resubmit
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
