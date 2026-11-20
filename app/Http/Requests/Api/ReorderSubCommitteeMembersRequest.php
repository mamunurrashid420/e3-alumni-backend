<?php

namespace App\Http\Requests\Api;

use App\Enums\SubCommittee;
use App\Models\SubCommitteeMember;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReorderSubCommitteeMembersRequest extends FormRequest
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
            'ids' => ['required', 'list'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * The list must name every row of that committee and term exactly once, so a stale or foreign list cannot
     * scramble the order.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $expected = SubCommitteeMember::query()
                    ->where('committee_term_id', $this->integer('committee_term_id'))
                    ->where('committee', $this->input('committee'))
                    ->pluck('id')
                    ->sort()
                    ->values()
                    ->all();
                $given = collect($this->input('ids'))->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

                if ($given !== $expected) {
                    $validator->errors()->add('ids', 'The committee list is out of date. Please reload the page and try again.');
                }
            },
        ];
    }
}
