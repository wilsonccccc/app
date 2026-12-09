<?php

namespace App\Http\Resources;

use App\Enums\BioBlockType;
use App\Services\BioEmbedParser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class BioBlockResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'content' => $this->content,
            'sort_order' => $this->sort_order,
            'is_visible' => $this->is_visible,
            'image_url' => $this->when(
                $this->type === BioBlockType::Image && isset($this->content['path']),
                fn () => Storage::disk('s3')->url($this->content['path']),
            ),
            'embed' => $this->when(
                $this->type === BioBlockType::Embed && isset($this->content['url']),
                fn () => app(BioEmbedParser::class)->parse($this->content['url']),
            ),
        ];
    }
}
