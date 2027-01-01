<?php

namespace App\Exports;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventRegistrationFee;
use App\Models\EventTeamMember;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends AdminListExport<EventRegistration>
 */
class EventRegistrationsExport extends AdminListExport
{
    /**
     * @param  Builder<EventRegistration>  $query
     */
    public function __construct(Builder $query, protected Event $event)
    {
        parent::__construct($query);
    }

    /**
     * @return array<string, \Closure(EventRegistration): mixed>
     */
    protected function columns(): array
    {
        $feeCounts = [];
        foreach ($this->event->fees as $fee) {
            $feeCounts["{$fee->name} count"] = fn (EventRegistration $r): int => (int) $r->feeLines
                ->where('event_fee_id', $fee->id)
                ->sum('count');
        }

        // "Institute" has its own columns below, and two columns with one heading would overwrite each other.
        $label = $this->event->team_label ?? 'Team';
        $team = $label === 'Institute' ? 'Team' : $label;

        return [
            'ID' => fn (EventRegistration $r): mixed => $r->id,
            'Status' => fn (EventRegistration $r): string => ucfirst(strtolower($r->status->value)),
            'Participant Type' => fn (EventRegistration $r): string => $r->participantTypeName(),
            'Name' => fn (EventRegistration $r): mixed => $r->name ?? $r->user?->name,
            'Member ID' => fn (EventRegistration $r): mixed => $r->user?->member_id,
            'Email' => fn (EventRegistration $r): mixed => $r->email ?? $r->user?->email,
            'Phone' => fn (EventRegistration $r): mixed => $r->phone ?? $r->user?->phone,
            "Father's Name" => fn (EventRegistration $r): mixed => $r->father_name,
            'Gender' => fn (EventRegistration $r): mixed => $r->gender,
            'Permanent Address' => fn (EventRegistration $r): mixed => $r->address,
            'SSC/JSC Batch' => fn (EventRegistration $r): mixed => $r->ssc_jsc,
            'Occupation' => fn (EventRegistration $r): mixed => $r->occupation,
            'Workplace' => fn (EventRegistration $r): mixed => $r->workplace,
            'Photo' => fn (EventRegistration $r): mixed => $this->fileUrl($r->photoPath()),
            "{$team} Name" => fn (EventRegistration $r): mixed => $r->team_name,
            'Institute' => fn (EventRegistration $r): mixed => $r->institute_name,
            "People in {$team}" => fn (EventRegistration $r): mixed => $r->team_member_count,
            "{$team} Members" => fn (EventRegistration $r): string => $r->teamMembers
                ->map(fn (EventTeamMember $m): string => implode(', ', array_filter([
                    "{$m->name} ({$m->phone})",
                    $m->father_name ? "father: {$m->father_name}" : null,
                    $m->email,
                ])))
                ->implode('; '),
            "{$team} Photo" => fn (EventRegistration $r): mixed => $this->fileUrl($r->team_photo),
            'Institute Photo' => fn (EventRegistration $r): mixed => $this->fileUrl($r->institute_photo),
            ...$feeCounts,
            'Fee Breakdown' => fn (EventRegistration $r): string => $r->feeLines
                ->map(fn (EventRegistrationFee $line): string => "{$line->name} ×{$line->count} @ {$line->amount}")
                ->implode('; '),
            'Total Fees' => fn (EventRegistration $r): mixed => $r->total_fees,
            'Guest Details' => fn (EventRegistration $r): mixed => $r->guest_details,
            'Payment Document' => fn (EventRegistration $r): mixed => $this->fileUrl($r->payment_document_path),
            'Notes' => fn (EventRegistration $r): mixed => $r->notes,
            'Registered At' => fn (EventRegistration $r): mixed => $r->registered_at,
        ];
    }
}
