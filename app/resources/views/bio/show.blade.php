<!DOCTYPE html>
<html lang="en" style="{{ collect($cssVariables)->map(fn ($value, $name) => $name.': '.$value)->implode('; ') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $ogTitle }}</title>
    <meta name="description" content="{{ $ogDescription }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    @if($ogImage)
    <meta property="og:image" content="{{ $ogImage }}">
    @endif
    <meta property="og:type" content="profile">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta name="twitter:card" content="{{ $ogImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    @if($ogImage)
    <meta name="twitter:image" content="{{ $ogImage }}">
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="{{ $fontHref }}">
    @vite('resources/css/bio.css')
</head>
<body>
<div class="bio-surface">
    <div class="bio-container">
        <div class="bio-profile">
            @if($avatar)
                <img src="{{ $avatar }}" alt="{{ $bioPage->title ?? '' }}" class="bio-avatar">
            @endif
            @if($bioPage->title || $bioPage->description)
                <div class="bio-profile-info">
                    @if($bioPage->title)
                        <h1 class="bio-title">{{ $bioPage->title }}</h1>
                    @endif
                    @if($bioPage->description)
                        <p class="bio-description">{{ $bioPage->description }}</p>
                    @endif
                </div>
            @endif
        </div>

        @foreach($socialBlocks as $block)
            @include('bio.blocks.social_icons', ['block' => $block])
        @endforeach

        <div class="bio-blocks">
            @foreach($blocks as $block)
                @include('bio.blocks.' . $block->type->value, ['block' => $block])
            @endforeach
        </div>

        <footer class="bio-footer">
            <a href="https://zilfu.app" target="_blank" rel="noopener">zilfu.app</a>
        </footer>
    </div>
</div>
</body>
</html>
