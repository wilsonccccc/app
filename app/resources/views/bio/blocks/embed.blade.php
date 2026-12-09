@php
    $embed = isset($block->content['url'])
        ? app(\App\Services\BioEmbedParser::class)->parse($block->content['url'])
        : null;
@endphp
@if($embed)
    <div class="bio-embed{{ $embed['aspect'] ? ' bio-embed-video' : '' }}">
        <iframe
            src="{{ $embed['src'] }}"
            @if($embed['height']) height="{{ $embed['height'] }}" @endif
            title="{{ ucfirst($embed['provider']) }} embed"
            loading="lazy"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; fullscreen; gyroscope; picture-in-picture"
            allowfullscreen
            referrerpolicy="strict-origin-when-cross-origin"
        ></iframe>
    </div>
@endif
