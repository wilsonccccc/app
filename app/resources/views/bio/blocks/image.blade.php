@php
    $imageUrl = isset($block->content['path'])
        ? \Illuminate\Support\Facades\Storage::disk('s3')->url($block->content['path'])
        : null;
    $linkUrl = $block->content['link_url'] ?? null;
    $hasValidLink = $linkUrl && Str::startsWith($linkUrl, ['http://', 'https://']);
@endphp
@if($imageUrl)
    @if($hasValidLink)
        <a href="{{ $linkUrl }}" class="bio-image-link" target="_blank" rel="noopener">
            <img src="{{ $imageUrl }}" alt="{{ $block->content['alt'] ?? '' }}" class="bio-image" loading="lazy">
        </a>
    @else
        <img src="{{ $imageUrl }}" alt="{{ $block->content['alt'] ?? '' }}" class="bio-image" loading="lazy">
    @endif
@endif
