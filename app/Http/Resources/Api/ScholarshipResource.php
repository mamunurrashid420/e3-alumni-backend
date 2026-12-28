<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ScholarshipResource extends JsonResource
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
            'description' => $this->description,
            'category' => $this->category,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'has_admit_card' => (bool) $this->has_admit_card,
            'exam_title' => $this->exam_title,
            'exam_centre' => $this->exam_centre,
            'exam_year' => $this->exam_year,
            'exam_date' => $this->exam_date?->format('Y-m-d'),
            'exam_subjects' => $this->exam_subjects,
            'exam_instructions' => $this->exam_instructions,
            'results_published_on' => $this->results_published_on?->format('Y-m-d'),
            'convener_name' => $this->convener_name,
            // The bare signature image is for the admin form only; applicants get it drawn on their card.
            'convener_signature' => $this->when(
                (bool) $request->user()?->isSuperAdmin(),
                fn () => $this->convener_signature ? Storage::disk('public')->url($this->convener_signature) : null,
            ),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
