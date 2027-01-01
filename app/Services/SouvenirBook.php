<?php

namespace App\Services;

use App\Enums\EventRegistrationStatus;
use App\Enums\SubCommittee;
use App\Models\CommitteeTerm;
use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\EventRegistration;
use App\Models\EventTeamMember;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\SubCommitteeMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Everything printed in an event's souvenir book. Only approved registrations are in it.
 */
class SouvenirBook
{
    public function __construct(
        private readonly SiteSettings $settings,
        private readonly CertificateSignatories $signatories,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forEvent(Event $event): array
    {
        $date = $event->event_at->copy()->timezone('Asia/Dhaka')->toDateString();

        return [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'location' => $event->location,
                'event_at' => $event->event_at->toIso8601String(),
            ],
            'messages' => $this->messages(),
            'committees' => $this->committees($date),
            'groups' => $this->groups($event),
            'photos' => $event->photos->map(fn (EventPhoto $photo): ?string => $this->url($photo->path))->filter()->values()->all(),
            'pending_count' => $event->registrations()->where('status', EventRegistrationStatus::Pending)->count(),
        ];
    }

    /**
     * The President's and Secretary General's messages from Site Settings; one without text is left out.
     *
     * @return list<array<string, ?string>>
     */
    private function messages(): array
    {
        $today = now('Asia/Dhaka')->toDateString();
        $messages = [];

        foreach (['president' => MemberType::PRESIDENT, 'secretary_general' => MemberType::SECRETARY_GENERAL] as $role => $post) {
            $setting = fn (string $name): ?string => $this->settings->get("leadership.{$role}.{$name}");

            if (blank($setting('message_html'))) {
                continue;
            }

            $messages[] = [
                'name' => $setting('name'),
                'title' => $setting('title'),
                'html' => $setting('message_html'),
                'closing' => $setting('closing'),
                'photo' => $this->url($setting('photo')),
                'signature' => $this->signatories->signatureUrlFor($post, $today, $setting('name')),
            ];
        }

        return $messages;
    }

    /**
     * The executive and organising committees on the event date; the current ones when no term covers it.
     *
     * @return list<array{title: string, people: list<array<string, ?string>>}>
     */
    private function committees(string $date): array
    {
        $onDate = CommitteeTerm::query()->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->first();
        $term = $onDate ?? CommitteeTerm::current();

        if (! $term) {
            return [];
        }

        $executive = ExecutiveCommitteeMember::query()
            ->where('committee_term_id', $term->id)
            ->with(['user.memberProfile', 'memberType'])
            ->ordered();
        $onDate ? $executive->servingOn($date) : $term->applyRosterFilter($executive);

        $organising = $term->subCommitteeMembers()
            ->where('committee', SubCommittee::Organising)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $committees = [
            [
                'title' => 'Executive Committee',
                'people' => $executive->get()->map(fn (ExecutiveCommitteeMember $member): array => [
                    'name' => $member->displayName(),
                    'post' => $member->memberType?->name,
                    'photo' => $this->url($member->displayPhotoPath()),
                ])->all(),
            ],
            [
                'title' => SubCommittee::Organising->label(),
                'people' => $organising->map(fn (SubCommitteeMember $member): array => [
                    'name' => $member->name,
                    'post' => $member->designation,
                    'photo' => $this->url($member->photo),
                ])->all(),
            ],
        ];

        return array_values(array_filter($committees, fn (array $committee): bool => $committee['people'] !== []));
    }

    /**
     * Approved people by batch (oldest first), then those without a batch by what they registered as, guests last.
     *
     * @return list<array{heading: string, people: list<array<string, mixed>>}>
     */
    private function groups(Event $event): array
    {
        return $event->registrations()
            ->where('status', EventRegistrationStatus::Approved)
            ->with(['user.memberProfile', 'teamMembers'])
            ->get()
            ->groupBy(fn (EventRegistration $registration): string => $this->batch($registration->ssc_jsc) ?? $registration->participantTypeName())
            ->sortBy(fn (Collection $group, string $heading): string => $this->groupOrder($heading))
            ->map(fn (Collection $group, string $heading): array => [
                'heading' => $heading,
                'people' => $group
                    ->map(fn (EventRegistration $registration): array => $this->person($registration))
                    ->sortBy(fn (array $person): string => mb_strtolower((string) $person['name']))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * "SSC 2003" for a batch however it was typed ("SSC-2003" and "2003" are in old registrations), or null.
     */
    private function batch(?string $value): ?string
    {
        if (! preg_match('/^\s*(SSC|JSC)?[\s-]*(\d{4})\s*$/i', (string) $value, $match)) {
            return null;
        }

        return (strtoupper($match[1]) ?: 'SSC').' '.$match[2];
    }

    private function groupOrder(string $heading): string
    {
        return match (true) {
            (bool) preg_match('/^(SSC|JSC) (\d{4})$/', $heading, $match) => "1 {$match[2]} {$match[1]}",
            $heading === 'Member' => '2',
            $heading === 'Guest' => '4',
            default => '3 '.mb_strtolower($heading),
        };
    }

    /**
     * The client's eight souvenir details, with the account fallbacks of the Excel file, and the photo and team.
     *
     * @return array<string, mixed>
     */
    private function person(EventRegistration $registration): array
    {
        return [
            'id' => $registration->id,
            'name' => $registration->name ?? $registration->user?->name,
            'father_name' => $registration->father_name,
            'address' => $registration->address,
            'email' => $registration->email ?? $registration->user?->email,
            'phone' => $registration->phone ?? $registration->user?->phone,
            'occupation' => $registration->occupation,
            'workplace' => $registration->workplace,
            'team_name' => $registration->team_name,
            'institute_name' => $registration->institute_name,
            'team_members' => $registration->teamMembers->map(fn (EventTeamMember $member): string => $member->name)->all(),
            'photo' => $this->url($registration->photoPath()),
        ];
    }

    /**
     * Public URL of a picture, or null when there is none or its file is missing.
     */
    private function url(?string $path): ?string
    {
        $disk = Storage::disk('public');

        return $path && $disk->exists($path) ? $disk->url($path) : null;
    }
}
