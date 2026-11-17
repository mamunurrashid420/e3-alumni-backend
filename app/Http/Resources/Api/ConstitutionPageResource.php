<?php

namespace App\Http\Resources\Api;

use App\Services\ConstitutionHtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConstitutionPageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'content' => ConstitutionHtmlSanitizer::pointImagesAtCurrentUrl((string) $this->content),
            'sort_order' => $this->sort_order,
            'is_hidden' => $this->is_hidden,
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
