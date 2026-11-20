<?php

namespace App\Http\Resources\Api;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * The public face of a teacher: an allowlist. Parents, addresses, contacts, health and remarks never leave the
 * admin panel, so add a field here only if it is safe for anyone to see.
 *
 * @mixin Teacher
 */
class PublicTeacherResource extends JsonResource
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
            'is_deceased' => $this->is_deceased,
        ];
    }
}
