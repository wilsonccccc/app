<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="index,follow">

    <title>{{ config('app.name') }}</title>
    <meta name="description"
        content="Schedule from a beautiful dashboard — or trigger posts via REST API, MCP, and your favorite automation tools. The social platform built for creators and developers.">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:locale" content="en_US">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="{{ config('app.name') }}">
    <meta property="og:description"
        content="Schedule from a beautiful dashboard — or trigger posts via REST API, MCP, and your favorite automation tools.">
    <meta property="og:image" content="{{ asset('images/opengraph.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Zilfu — Post everywhere. From anywhere.">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ config('app.name') }}">
    <meta name="twitter:description"
        content="Schedule from a beautiful dashboard — or trigger posts via REST API, MCP, and your favorite automation tools.">
    <meta name="twitter:image" content="{{ asset('images/opengraph.jpg') }}">

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="theme-color" content="#ff5a36">

    <script>
        (function() {
            try {
                var appearance = JSON.parse(localStorage.getItem('appearance') || '"light"');
                var dark = appearance === 'dark' || (appearance === 'system' &&
                    window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>

    @include('partials.telemetry-config')
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @inertiaHead
</head>

<body>
    @inertia

</body>

</html>
