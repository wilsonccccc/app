<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MediaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'url' => $this->url,
            'name' => $this->name,
            'mime' => $this->mime,
            'width' => $this->width,
            'height' => $this->height,
            'size' => $this->size,
            /** Seconds, for video we could measure; null for everything else. */
            'duration' => $this->metadata['duration'] ?? null,
            'alt' => $this->alt,
            'order' => $this->order,
        ];
    }
}
