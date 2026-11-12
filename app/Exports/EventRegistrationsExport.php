<?php

namespace App\Exports;

use App\Models\EventRegistration;

/**
 * @extends AdminListExport<EventRegistration>
 */
class EventRegistrationsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(EventRegistration): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (EventRegistration $r): mixed => $r->id,
            'Name' => fn (EventRegistration $r): mixed => $r->name ?? $r->user?->name,
            'Member ID' => fn (EventRegistration $r): mixed => $r->user?->member_id,
            'Email' => fn (EventRegistration $r): mixed => $r->user?->email,
            'Phone' => fn (EventRegistration $r): mixed => $r->phone ?? $r->user?->phone,
            'Address' => fn (EventRegistration $r): mixed => $r->address,
            'SSC Batch' => fn (EventRegistration $r): mixed => $r->ssc_jsc,
            'Guests' => fn (EventRegistration $r): mixed => $r->guest_count,
            'Guest Details' => fn (EventRegistration $r): mixed => $r->guest_details,
            'Fee' => fn (EventRegistration $r): mixed => $r->participant_fee,
            'Total Fees' => fn (EventRegistration $r): mixed => $r->total_fees,
            'Payment Document' => fn (EventRegistration $r): mixed => $this->fileUrl($r->payment_document_path),
            'Notes' => fn (EventRegistration $r): mixed => $r->notes,
            'Registered At' => fn (EventRegistration $r): mixed => $r->registered_at,
        ];
    }
}
