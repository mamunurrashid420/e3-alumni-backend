<?php

namespace App\Http\Resources\Api;

use App\Models\SubCommitteeMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A sub-committee row. Remarks are internal notes, so the key is present only for super admins.
 *
 * @mixin SubCommitteeMember
 */
class SubCommitteeMemberResource extends JsonResource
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
            'committee' => $this->committee->value,
            'name' => $this->name,
            'photo' => $this->photo ? Storage::disk('public')->url($this->photo) : null,
            'ssc_batch' => $this->ssc_batch,
            'village' => $this->village,
            'designation' => $this->designation,
            'mobile_number' => $this->mobile_number,
            'duties' => $this->duties,
            'occupation' => $this->occupation,
            'remarks' => $this->when($request->user()?->isSuperAdmin() === true, fn () => $this->remarks),
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
