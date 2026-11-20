<?php

namespace App\Http\Requests\Api;

use App\Models\CommitteeTerm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCommitteeTermRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'copy_from_term_id' => ['nullable', 'integer', 'exists:committee_terms,id'],
            'copy_executive' => ['sometimes', 'boolean'],
            'copy_advisory' => ['sometimes', 'boolean'],
            'copy_sub_committees' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Terms may not overlap.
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

                $overlap = CommitteeTerm::overlapping($this->input('starts_on'), $this->input('ends_on'));
                if ($overlap) {
                    $validator->errors()->add('starts_on', "These dates overlap the {$overlap->label} term.");
                }
            },
        ];
    }
}
