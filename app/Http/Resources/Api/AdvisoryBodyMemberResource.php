<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class AdvisoryBodyMemberResource extends JsonResource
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
            'committee_term_id' => $this->committee_term_id,
            'name' => $this->name,
            'mobile_number' => $this->mobile_number,
            'designation' => $this->designation,
            'occupation' => $this->occupation,
            'photo' => $this->photo ? Storage::disk('public')->url($this->photo) : null,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
