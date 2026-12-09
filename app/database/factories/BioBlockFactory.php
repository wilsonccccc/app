<?php

namespace Database\Factories;

use App\Enums\BioBlockType;
use App\Models\BioPage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BioBlock>
 */
class BioBlockFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'bio_page_id' => BioPage::factory(),
            'type' => BioBlockType::Link,
            'content' => ['label' => fake()->word(), 'url' => fake()->url()],
            'sort_order' => 0,
            'is_visible' => true,
        ];
    }

    public function link(?string $label = null, ?string $url = null): static
    {
        return $this->state([
            'type' => BioBlockType::Link,
            'content' => [
                'label' => $label ?? fake()->word(),
                'url' => $url ?? fake()->url(),
            ],
        ]);
    }

    public function header(?string $text = null, string $size = 'h2'): static
    {
        return $this->state([
            'type' => BioBlockType::Header,
            'content' => ['text' => $text ?? fake()->sentence(3), 'size' => $size],
        ]);
    }

    public function socialIcons(array $links = []): static
    {
        return $this->state([
            'type' => BioBlockType::SocialIcons,
            'content' => [
                'links' => $links ?: [
                    ['platform' => 'threads', 'url' => 'https://threads.net/@test', 'account_id' => null],
                ],
            ],
        ]);
    }

    public function text(?string $text = null): static
    {
        return $this->state([
            'type' => BioBlockType::Text,
            'content' => ['text' => $text ?? fake()->paragraph()],
        ]);
    }

    public function image(?string $path = null, ?string $alt = null, ?string $linkUrl = null): static
    {
        return $this->state([
            'type' => BioBlockType::Image,
            'content' => [
                'path' => $path ?? 'bio-blocks/1/'.fake()->uuid().'.jpg',
                'alt' => $alt,
                'link_url' => $linkUrl,
            ],
        ]);
    }

    public function embed(string $url = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'): static
    {
        return $this->state([
            'type' => BioBlockType::Embed,
            'content' => ['url' => $url],
        ]);
    }

    public function hidden(): static
    {
        return $this->state(['is_visible' => false]);
    }
}
