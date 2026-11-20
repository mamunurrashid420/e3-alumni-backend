<?php

namespace App\Http\Requests\Api;

use App\Enums\SubCommittee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubCommitteeMemberRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'committee_term_id' => ['required', 'integer', 'exists:committee_terms,id'],
            'committee' => ['required', Rule::enum(SubCommittee::class)],
            ...self::detailRules(),
        ];
    }

    /**
     * Rules for the fields an admin may set on create and on update.
     *
     * @return array<string, array<mixed>>
     */
    public static function detailRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'village' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'ssc_batch' => ['nullable', 'integer', 'between:1900,2100'],
            'duties' => ['nullable', 'string', 'max:5000'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }
}
