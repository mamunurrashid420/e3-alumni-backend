<?php

namespace App\Exports;

use App\Enums\EventFeeType;
use App\Models\Event;

/**
 * @extends AdminListExport<Event>
 */
class EventsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Event): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Event $r): mixed => $r->id,
            'Title' => fn (Event $r): mixed => $r->title,
            'Status' => fn (Event $r): mixed => $r->status,
            'Kind' => fn (Event $r): mixed => $r->kind?->label(),
            'Event At' => fn (Event $r): mixed => $r->event_at,
            'Location' => fn (Event $r): mixed => $r->location,
            'Member Fee' => fn (Event $r): mixed => $r->fees->firstWhere('type', EventFeeType::Member)?->amount,
            'Guest Fee' => fn (Event $r): mixed => $r->fees->firstWhere('type', EventFeeType::Guest)?->amount,
            'Registration Opens' => fn (Event $r): mixed => $r->registration_opens_at,
            'Registration Closes' => fn (Event $r): mixed => $r->registration_closes_at,
            'Registrations' => fn (Event $r): mixed => $r->registrations_count,
            'Short Description' => fn (Event $r): mixed => $r->short_description,
            'Description' => fn (Event $r): mixed => $r->description,
            'Cover Photo' => fn (Event $r): mixed => $this->fileUrl($r->cover_photo),
            'Created At' => fn (Event $r): mixed => $r->created_at,
        ];
    }
}
