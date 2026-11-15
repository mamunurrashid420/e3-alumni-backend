<?php

namespace App\Http\Requests\Api;

use App\Models\CommitteeTerm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCommitteeTermRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:100'],
            'starts_on' => ['sometimes', 'required', 'date'],
            'ends_on' => ['sometimes', 'required', 'date'],
        ];
    }

    /**
     * The resulting dates must be in order and must not overlap another term.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var CommitteeTerm $term */
                $term = $this->route('committeeTerm');
                [$startsOn, $endsOn] = $this->resultingDates($term);

                if ($endsOn < $startsOn) {
                    $validator->errors()->add('ends_on', 'The end date must be on or after the start date.');

                    return;
                }

                $overlap = CommitteeTerm::overlapping($startsOn, $endsOn, $term->id);
                if ($overlap) {
                    $validator->errors()->add('starts_on', "These dates overlap the {$overlap->label} term.");
                }
            },
        ];
    }

    /**
     * The term's start and end dates (Y-m-d) after this update.
     *
     * @return array{0: string, 1: string}
     */
    public function resultingDates(CommitteeTerm $term): array
    {
        return [
            $this->filled('starts_on') ? date('Y-m-d', strtotime($this->input('starts_on'))) : $term->starts_on->toDateString(),
            $this->filled('ends_on') ? date('Y-m-d', strtotime($this->input('ends_on'))) : $term->ends_on->toDateString(),
        ];
    }
}
