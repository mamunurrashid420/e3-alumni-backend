<?php

namespace App\Http\Resources\Api;

use App\Models\ExStudent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * An ex-student row exactly as typed (admin only), including the typed details that are hidden from the list
 * while the row is linked to a member.
 *
 * @mixin ExStudent
 */
class ExStudentResource extends JsonResource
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
            'user_id' => $this->user_id,
            'linked_member' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'member_id' => $this->user->member_id,
                'name' => $this->user->name,
            ] : null),
            'name' => $this->name,
            'name_bangla' => $this->name_bangla,
            'photo' => $this->photo ? Storage::disk('public')->url($this->photo) : null,
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'gender' => $this->gender?->value,
            'ssc_year' => $this->ssc_year,
            'jsc_year' => $this->jsc_year,
            'highest_educational_degree' => $this->highest_educational_degree,
            'present_address' => $this->present_address,
            'permanent_address' => $this->permanent_address,
            'email' => $this->email,
            'mobile_number' => $this->mobile_number,
            'profession' => $this->profession,
            'designation' => $this->designation,
            'institute_name' => $this->institute_name,
            't_shirt_size' => $this->t_shirt_size?->value,
            'blood_group' => $this->blood_group?->value,
            'health_condition' => $this->health_condition,
            'is_deceased' => $this->is_deceased,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
