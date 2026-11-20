<?php

namespace App\Http\Resources\Api;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Every field of a teacher, for the admin panel only. The public page uses PublicTeacherResource.
 *
 * @mixin Teacher
 */
class TeacherResource extends JsonResource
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
            'name' => $this->name,
            'name_bangla' => $this->name_bangla,
            'photo' => $this->photo ? Storage::disk('public')->url($this->photo) : null,
            'post' => $this->post,
            'class_teacher_of' => $this->class_teacher_of,
            'department' => $this->department,
            'highest_educational_degree' => $this->highest_educational_degree,
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'gender' => $this->gender?->value,
            'present_address' => $this->present_address,
            'permanent_address' => $this->permanent_address,
            'email' => $this->email,
            'mobile_number' => $this->mobile_number,
            't_shirt_size' => $this->t_shirt_size?->value,
            'blood_group' => $this->blood_group?->value,
            'membership_status' => $this->membership_status,
            'health_condition' => $this->health_condition,
            'is_current' => $this->is_current,
            'is_deceased' => $this->is_deceased,
            'remarks' => $this->remarks,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
