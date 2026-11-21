<?php

namespace App\Exports;

use App\Models\EventRegistration;

/**
 * The client's "Souvenir Personal Information Details": the 8 fields printed in the event souvenir,
 * one row per registration.
 *
 * @extends AdminListExport<EventRegistration>
 */
class EventSouvenirExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(EventRegistration): mixed>
     */
    protected function columns(): array
    {
        return [
            'Name' => fn (EventRegistration $r): mixed => $r->name ?? $r->user?->name,
            "Father's Name" => fn (EventRegistration $r): mixed => $r->father_name,
            'SSC Batch' => fn (EventRegistration $r): mixed => $r->ssc_jsc,
            'Permanent Address' => fn (EventRegistration $r): mixed => $r->address,
            'E-mail' => fn (EventRegistration $r): mixed => $r->email ?? $r->user?->email,
            'Mobile number' => fn (EventRegistration $r): mixed => $r->phone ?? $r->user?->phone,
            'Occupation' => fn (EventRegistration $r): mixed => $r->occupation,
            'Institute / Workplace Name' => fn (EventRegistration $r): mixed => $r->workplace,
        ];
    }
}
