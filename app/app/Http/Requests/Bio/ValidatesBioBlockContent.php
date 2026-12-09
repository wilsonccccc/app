<?php

namespace App\Http\Requests\Bio;

use App\Services\BioEmbedParser;
use Closure;
use Illuminate\Validation\Rule;

trait ValidatesBioBlockContent
{
    /** @return array<string, array<mixed>> */
    protected function contentRules(?string $type): array
    {
        return match ($type) {
            'link' => [
                'content.label' => ['required', 'string', 'max:255'],
                'content.url' => ['required', 'url', 'max:2048'],
            ],
            'header' => [
                'content.text' => ['required', 'string', 'max:255'],
                'content.size' => ['required', 'string', Rule::in(['h1', 'h2', 'h3'])],
            ],
            'text' => [
                'content.text' => ['required', 'string', 'max:5000'],
            ],
            'social_icons' => [
                'content.links' => ['required', 'array'],
                'content.links.*.platform' => ['required', 'string'],
                'content.links.*.url' => ['required', 'string', 'max:2048', function (string $attribute, mixed $value, Closure $fail): void {
                    $value = is_string($value) ? $value : '';
                    $isEmail = str_starts_with($value, 'mailto:') && filter_var(substr($value, 7), FILTER_VALIDATE_EMAIL) !== false;
                    $isUrl = preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false;

                    if (! $isEmail && ! $isUrl) {
                        $fail('Each social link must be a valid URL or email address.');
                    }
                }],
            ],
            'image' => [
                'content.path' => ['required', 'string', 'max:2048', 'regex:#^bio-blocks/'.$this->route('space')->id.'/[A-Za-z0-9-]+\.jpg$#'],
                'content.alt' => ['nullable', 'string', 'max:255'],
                'content.link_url' => ['nullable', 'url', 'max:2048'],
            ],
            'embed' => [
                'content.url' => ['required', 'url', 'max:2048', function (string $attribute, mixed $value, Closure $fail) {
                    if (! is_string($value) || ! app(BioEmbedParser::class)->parse($value)) {
                        $fail('This URL is not from a supported provider (YouTube, Vimeo, Spotify, SoundCloud).');
                    }
                }],
            ],
            default => [],
        };
    }
}
