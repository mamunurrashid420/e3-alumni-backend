<?php

namespace App\Http\Requests\Api;

use App\Enums\Gender;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Participant and fee-count rules shared by the member and guest event registration requests.
 */
trait ValidatesEventRegistration
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function registrationRules(): array
    {
        return [
            'father_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'ssc_jsc' => ['nullable', 'string', 'regex:/^(SSC|JSC) \d{4}$/'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'workplace' => ['nullable', 'string', 'max:255'],
            'team_name' => ['nullable', 'string', 'max:255'],
            'team_member_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'guest_details' => ['nullable', 'string', 'max:2000'],
            'counts' => ['nullable', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:50'],
            'payment_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            // Sent only by the pre-fee-list form; rejected so an open old tab can't lose its guests.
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
            'team_member_count' => 'total team members',
            'workplace' => 'institute / workplace',
            'counts.*' => 'count',
        ];
    }

    /**
     * The batch year must fall in the range the membership form accepts.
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
        ];
    }
}
