<?php

namespace App\Http\Resources\Api;

use App\Models\ExecutiveCommitteeMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin ExecutiveCommitteeMember
 */
class ExecutiveCommitteeMemberResource extends JsonResource
{
    /**
     * Display fields for everyone; raw typed fields and the signature only for super admins.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->displayPhotoPath();

        $data = [
            'id' => $this->id,
            'committee_term_id' => $this->committee_term_id,
            'user_id' => $this->user_id,
            'name' => $this->displayName(),
            'photo' => $photo ? Storage::disk('public')->url($photo) : null,
            'post' => $this->memberType ? ['id' => $this->memberType->id, 'name' => $this->memberType->name] : null,
            'member_id' => $this->user?->member_id,
            'profession' => $this->displayProfession(),
            'institute' => $this->displayInstitute(),
            'served_from' => $this->served_from->toDateString(),
            'served_to' => $this->served_to->toDateString(),
            'show_in_archive' => $this->show_in_archive,
            'sort_order' => $this->sort_order,
        ];

        if ($request->user()?->isSuperAdmin()) {
            $data += [
                'typed_name' => $this->name,
                'typed_profession' => $this->profession,
                'typed_institute' => $this->institute,
                'typed_photo' => $this->photo ? Storage::disk('public')->url($this->photo) : null,
                'signature' => $this->signature ? Storage::disk('public')->url($this->signature) : null,
            ];
        }

        return $data;
    }
}
