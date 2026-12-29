<?php

namespace App\Services;

use App\Enums\SubCommittee;
use App\Models\CommitteeTerm;
use App\Models\EventRegistration;
use App\Models\SubCommitteeMember;

/**
 * The data printed on an event card: the participant, the event, and the three signatories in office on
 * the event date (Organising Committee Convener, Secretary General, President).
 *
 * The participant's photo comes back as a data URL so the admin browser can draw it into the PDF without a
 * cross-origin image request. Registrations with no linked member have no member id.
 */
class EventCard
{
    public function __construct(private readonly CertificateSignatories $signatories) {}

    /**
     * @return array<string, mixed>
     */
    public function forRegistration(EventRegistration $registration): array
    {
        $registration->loadMissing(['event', 'user.memberProfile']);
        $event = $registration->event;
        $member = $registration->user;
        $date = $event->event_at->copy()->timezone('Asia/Dhaka')->toDateString();

        return [
            'registration_id' => $registration->id,
            'registered_at' => $registration->registered_at?->toIso8601String(),
            'name' => $registration->name,
            'father_name' => $registration->father_name,
            'gender' => $registration->gender,
            'ssc_jsc' => $registration->ssc_jsc,
            'member_id' => $member?->member_id,
            'participant_type' => $registration->participantTypeName(),
            'photo' => RegistrationForm::dataUrl($registration->photoPath()),
            'event' => [
                'id' => $event->id,
                'heading' => filled($event->card_title) ? $event->card_title : $event->title,
                'location' => $event->location,
                'event_at' => $event->event_at->toIso8601String(),
            ],
            'signatories' => [
                'convener' => ['name' => $this->convenerOn($date)?->name, 'signature' => null],
                ...$this->signatories->forDate($date),
            ],
        ];
    }

    /**
     * The Organising Committee member designated exactly "Convener" (ignoring case and spaces) in the
     * committee term covering the date, first by list order. "Joint Convener" and the like do not count.
     */
    private function convenerOn(string $date): ?SubCommitteeMember
    {
        $term = CommitteeTerm::query()
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->first();

        if (! $term) {
            return null;
        }

        return SubCommitteeMember::query()
            ->where('committee_term_id', $term->id)
            ->where('committee', SubCommittee::Organising->value)
            ->whereRaw('LOWER(TRIM(designation)) = ?', ['convener'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }
}
