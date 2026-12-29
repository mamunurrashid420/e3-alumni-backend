<?php

namespace App\Http\Requests\Api;

use App\Enums\Gender;
use App\Models\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Participant, guest and team rules shared by the member and guest event registration requests.
 */
trait ValidatesEventRegistration
{
    /**
     * Rules for an uploaded picture, up to 10 MB.
     *
     * @var list<string>
     */
    protected const PHOTO_RULES = ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

    /**
     * The most people a team can have, leader included.
     */
    public const MAX_TEAM_SIZE = 50;

    protected function isCompetition(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event && $event->kind->isCompetition();
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function registrationRules(): array
    {
        $team = $this->isCompetition() ? 'required' : 'exclude';

        return [
            'father_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'ssc_jsc' => ['nullable', 'string', 'regex:/^(SSC|JSC) \d{4}$/'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'workplace' => ['nullable', 'string', 'max:255'],
            'team_name' => [$team, 'string', 'max:255'],
            'institute_name' => ['nullable', 'string', 'max:255'],
            // Everyone in the team, leader included; the other people are listed in team_members.
            'team_member_count' => [$team, 'integer', 'min:1', 'max:'.self::MAX_TEAM_SIZE],
            'team_members' => [$team === 'exclude' ? 'exclude' : 'nullable', 'array', 'max:'.(self::MAX_TEAM_SIZE - 1)],
            'team_members.*' => ['array'],
            'team_members.*.name' => ['required', 'string', 'max:255'],
            'team_members.*.phone' => ['required', 'string', 'max:50'],
            'team_members.*.father_name' => ['nullable', 'string', 'max:255'],
            'team_members.*.email' => ['nullable', 'email', 'max:255'],
            'team_photo' => [$team, ...self::PHOTO_RULES],
            'institute_photo' => [$team === 'exclude' ? 'exclude' : 'nullable', ...self::PHOTO_RULES],
            'notes' => ['nullable', 'string', 'max:1000'],
            'guest_details' => ['nullable', 'string', 'max:2000'],
            'guests' => ['nullable', 'integer', 'min:0', 'max:50'],
            'payment_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            // Sent only by older forms; rejected so an open old tab can't lose its guests.
            'counts' => ['prohibited'],
            'guest_count' => ['prohibited'],
            'participant_fee' => ['prohibited'],
            'total_fees' => ['prohibited'],
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $outdated = 'This page is out of date. Please reload it and try again.';

        return [
            'counts.prohibited' => $outdated,
            'guest_count.prohibited' => $outdated,
            'participant_fee.prohibited' => $outdated,
            'total_fees.prohibited' => $outdated,
        ];
    }

    /**
     * Field names used in validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ssc_jsc' => 'SSC/JSC batch',
            'participant_fee_id' => 'participant type',
            'photo' => 'participant photo',
            'team_member_count' => 'number of people in the team',
            'team_members.*.name' => 'team member name',
            'team_members.*.phone' => 'team member phone',
            'team_members.*.father_name' => "team member father's name",
            'team_members.*.email' => 'team member email',
            'workplace' => 'institute / workplace',
        ];
    }

    /**
     * The batch year must fall in the range the membership form accepts, and a team must list everyone
     * besides its leader.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $batch = $this->input('ssc_jsc');
                if (! is_string($batch) || $validator->errors()->has('ssc_jsc') || ! preg_match('/^(SSC|JSC) (\d{4})$/', $batch, $match)) {
                    return;
                }

                $year = (int) $match[2];
                $earliest = StoreMembershipApplicationRequest::EARLIEST_BATCH_YEAR;
                $latest = StoreMembershipApplicationRequest::LATEST_BATCH_YEAR;
                if ($year < $earliest || $year > $latest) {
                    $validator->errors()->add('ssc_jsc', "Choose an SSC/JSC batch between {$earliest} and {$latest}.");
                }
            },
            function (Validator $validator): void {
                if (! $this->isCompetition() || $validator->errors()->hasAny(['team_member_count', 'team_members'])) {
                    return;
                }

                $others = (int) $this->input('team_member_count') - 1;
                if (count((array) $this->input('team_members', [])) !== $others) {
                    $validator->errors()->add('team_members', 'Give the name and phone number of every team member besides the leader.');
                }
            },
        ];
    }
}
