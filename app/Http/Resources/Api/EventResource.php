<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class EventResource extends JsonResource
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
            'title' => $this->title,
            'card_title' => $this->card_title,
            'description' => $this->description,
            'short_description' => $this->short_description,
            'location' => $this->location,
            'event_at' => $this->event_at->toIso8601String(),
            'registration_opens_at' => $this->registration_opens_at->toIso8601String(),
            'registration_closes_at' => $this->registration_closes_at->toIso8601String(),
            'status' => $this->status?->value,
            'kind' => $this->kind?->value,
            'kind_label' => $this->kind?->label(),
            'is_competition' => (bool) $this->kind?->isCompetition(),
            'team_label' => $this->team_label,
            'fees' => EventFeeResource::collection($this->whenLoaded('fees')),
            'cover_photo' => $this->cover_photo ? Storage::disk('public')->url($this->cover_photo) : null,
            'photos' => EventPhotoResource::collection($this->whenLoaded('photos')),
            'registration_count' => $this->whenCounted('registrations'),
            'has_photo_card' => $this->photo_card_design !== null,
            // The signed-in member's own registration: its status and, once approved, the code in their card links.
            'my_registration' => $this->when(isset($this->my_registration), $this->my_registration),
            'is_registered' => $this->when(isset($this->is_registered), (bool) $this->is_registered),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
