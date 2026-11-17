<?php

namespace App\Http\Requests\Api;

use App\Models\ConstitutionPage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderConstitutionPagesRequest extends FormRequest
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
            'parent_id' => ['nullable', 'integer', 'exists:constitution_pages,id'],
            'ids' => ['required', 'list'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * The list must name exactly the current pages of that level, so a stale list cannot scramble the order.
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

                $parentId = $this->input('parent_id');

                $siblingIds = ConstitutionPage::query()
                    ->when($parentId, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNull('parent_id'))
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                $given = collect($this->input('ids'))->map(fn ($id): int => (int) $id)->sort()->values()->all();

                if ($given !== $siblingIds) {
                    $validator->errors()->add('ids', 'The page list is out of date. Please reload the page and try again.');
                }
            },
        ];
    }
}
