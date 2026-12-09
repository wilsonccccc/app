<a href="{{ Str::startsWith($block->content['url'], ['http://', 'https://']) ? $block->content['url'] : '#' }}" class="bio-link" target="_blank" rel="noopener">
    {{ $block->content['label'] }}
</a>
