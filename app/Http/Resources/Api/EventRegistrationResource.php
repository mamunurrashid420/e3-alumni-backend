<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class EventRegistrationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->user;

        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'status' => $this->status->value,
            'rejected_reason' => $this->rejected_reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'approval_sms_sent_at' => $this->approval_sms_sent_at?->toIso8601String(),
            'approval_email_sent_at' => $this->approval_email_sent_at?->toIso8601String(),
            'user_id' => $this->user_id,
            'participant_type' => $this->participantTypeName(),
            'photo_url' => $this->fileUrl($this->photoPath()),
            'name' => $this->name,
            'father_name' => $this->father_name,
            'gender' => $this->gender,
            'phone' => $this->phone,
            'address' => $this->address,
            'email' => $this->email,
            'workplace' => $this->workplace,
            'ssc_jsc' => $this->ssc_jsc,
            'occupation' => $this->occupation,
            'team_name' => $this->team_name,
            'institute_name' => $this->institute_name,
            'team_member_count' => $this->team_member_count,
            'team_members' => EventTeamMemberResource::collection($this->whenLoaded('teamMembers')),
            'team_photo_url' => $this->fileUrl($this->team_photo),
            'institute_photo_url' => $this->fileUrl($this->institute_photo),
            'registered_at' => $this->registered_at->toIso8601String(),
            'notes' => $this->notes,
            'guest_count' => (int) $this->guest_count,
            'guest_details' => $this->guest_details,
            'participant_fee' => $this->participant_fee !== null ? (float) $this->participant_fee : null,
            'total_fees' => $this->total_fees !== null ? (float) $this->total_fees : null,
            'fees' => EventRegistrationFeeResource::collection($this->whenLoaded('feeLines')),
            'payment_document_url' => $this->fileUrl($this->payment_document_path),
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'member_id' => $user->member_id,
            ] : null,
        ];
    }

    private function fileUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
