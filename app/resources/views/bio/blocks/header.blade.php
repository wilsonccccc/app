@php($size = $block->content['size'] ?? 'h2')
<div class="bio-header bio-header--{{ $size }}">{{ $block->content['text'] }}</div>
