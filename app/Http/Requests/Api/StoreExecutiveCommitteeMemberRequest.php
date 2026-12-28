<?php

namespace App\Http\Requests\Api;

use App\Models\CommitteeTerm;
use App\Models\MemberType;
use App\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreExecutiveCommitteeMemberRequest extends FormRequest
{
    public const SIGNATURE_POST_MESSAGE = 'A signature can only be added for the President or Secretary General.';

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
            'committee_term_id' => ['required', 'integer', 'exists:committee_terms,id'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Member->value)],
            'member_type_id' => ['required', 'integer', 'exists:member_types,id'],
            'name' => ['required_without:user_id', 'nullable', 'string', 'max:255'],
            'profession' => ['nullable', 'string', 'max:255'],
            'institute' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'signature' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'served_from' => ['nullable', 'date'],
            'served_to' => ['nullable', 'date'],
            'show_in_archive' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Served dates must lie inside the term; only signing posts take a signature.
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

                $term = CommitteeTerm::findOrFail($this->integer('committee_term_id'));
                self::validateServedDates($validator, $term, $this->servedFrom($term), $this->servedTo($term));

                if ($this->hasFile('signature') && ! MemberType::findOrFail($this->integer('member_type_id'))->isSignatoryPost()) {
                    $validator->errors()->add('signature', self::SIGNATURE_POST_MESSAGE);
                }
            },
        ];
    }

    /**
     * Served-from date (Y-m-d), defaulting to the term's start.
     */
    public function servedFrom(CommitteeTerm $term): string
    {
        return $this->filled('served_from') ? date('Y-m-d', strtotime($this->input('served_from'))) : $term->starts_on->toDateString();
    }

    /**
     * Served-to date (Y-m-d), defaulting to the term's end.
     */
    public function servedTo(CommitteeTerm $term): string
    {
        return $this->filled('served_to') ? date('Y-m-d', strtotime($this->input('served_to'))) : $term->ends_on->toDateString();
    }

    /**
     * Add errors when the served dates fall outside the term or are out of order.
     */
    public static function validateServedDates(Validator $validator, CommitteeTerm $term, string $from, string $to): void
    {
        $start = $term->starts_on->toDateString();
        $end = $term->ends_on->toDateString();

        if ($from < $start || $from > $end) {
            $validator->errors()->add('served_from', "Served from must be within the term ({$start} to {$end}).");
        }
        if ($to < $start || $to > $end) {
            $validator->errors()->add('served_to', "Served to must be within the term ({$start} to {$end}).");
        } elseif ($to < $from) {
            $validator->errors()->add('served_to', 'Served to must be on or after served from.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signature.image' => 'The signature must be a JPG or PNG image.',
            'signature.mimes' => 'The signature must be a JPG or PNG image.',
        ];
    }
}
