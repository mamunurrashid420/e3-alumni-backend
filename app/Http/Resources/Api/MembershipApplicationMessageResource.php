<?php

namespace App\Http\Resources\Api;

use App\Models\MembershipApplicationMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MembershipApplicationMessage
 */
class MembershipApplicationMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'body' => $this->body,
            'sms_status' => $this->sms_status->value,
            'email_status' => $this->email_status->value,
            'sent_by' => $this->sender?->name,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
