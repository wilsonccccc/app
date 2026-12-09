<?php

return [
    'url' => env('APP_URL'),

    /**
     * Font packs available on bio pages. Keys are stored in bio_pages.settings.
     * `family` is the CSS font-family value; `bunny` is the fonts.bunny.net family query.
     */
    'fonts' => [
        'inter' => ['label' => 'Inter', 'family' => "'Inter', system-ui, sans-serif", 'bunny' => 'inter:400,500,600,700'],
        'montserrat' => ['label' => 'Montserrat', 'family' => "'Montserrat', system-ui, sans-serif", 'bunny' => 'montserrat:400,500,600,700'],
        'oswald' => ['label' => 'Oswald', 'family' => "'Oswald', system-ui, sans-serif", 'bunny' => 'oswald:400,500,600,700'],
        'quicksand' => ['label' => 'Quicksand', 'family' => "'Quicksand', system-ui, sans-serif", 'bunny' => 'quicksand:400,500,600,700'],
        'playfair-display' => ['label' => 'Playfair Display', 'family' => "'Playfair Display', Georgia, serif", 'bunny' => 'playfair-display:400,500,600,700'],
        'roboto-slab' => ['label' => 'Roboto Slab', 'family' => "'Roboto Slab', Georgia, serif", 'bunny' => 'roboto-slab:400,500,600,700'],
        'libre-baskerville' => ['label' => 'Libre Baskerville', 'family' => "'Libre Baskerville', Georgia, serif", 'bunny' => 'libre-baskerville:400,700'],
        'space-mono' => ['label' => 'Space Mono', 'family' => "'Space Mono', monospace", 'bunny' => 'space-mono:400,700'],
    ],
];
