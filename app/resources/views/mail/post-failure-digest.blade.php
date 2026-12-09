<x-mail::message>
# {{ $total }} {{ $total === 1 ? 'post needs' : 'posts need' }} your attention

These posts could not be published. We group new failures into one email every 15 minutes so you can review them together.

@foreach ($groups->take(20) as $group)
## {{ $group['count'] }} {{ $group['count'] === 1 ? 'post' : 'posts' }} — {{ $group['account'] }} ({{ $group['platform'] }})

Space: {{ $group['space'] }}

{{ Str::limit($group['error'], 500) }}

@endforeach
@if ($groups->count() > 20)
There are {{ $groups->count() - 20 }} more groups of failures. View your failed posts for the full list.
@endif

Open the Errors tab and select the space listed above to review or reschedule the affected posts.

<x-mail::button :url="$url">
View Failed Posts
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
