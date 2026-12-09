<x-mail::message>
# Your post was approved

Good news — your post has been approved@if ($publishNow) and is publishing now@elseif ($scheduledAt) and is scheduled for **{{ $scheduledAt->format('M d, Y \a\t H:i T') }}**@endif.

@if ($preview)
> {{ Str::limit($preview, 150) }}
@endif

<x-mail::button :url="$url">
View post
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
