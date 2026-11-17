<?php

namespace App\Http\Requests\Api;

use App\Models\ConstitutionPage;
use App\Services\ConstitutionHtmlSanitizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreConstitutionPageRequest extends FormRequest
{
    public const SLUG_REGEX = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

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
        $parentId = $this->input('parent_id');

        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:100', 'regex:'.self::SLUG_REGEX,
                Rule::unique('constitution_pages', 'slug')->where(
                    fn ($query) => $parentId ? $query->where('parent_id', $parentId) : $query->whereNull('parent_id')
                ),
            ],
            'parent_id' => ['nullable', 'integer', 'exists:constitution_pages,id'],
            'content' => ['nullable', 'string', 'max:'.ConstitutionHtmlSanitizer::MAX_LENGTH],
            'is_hidden' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'The slug may only contain lowercase English letters, numbers and single hyphens.',
            'slug.unique' => 'Another page at this level already uses this slug.',
        ];
    }

    /**
     * A subpage cannot itself be a parent (two levels only).
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('parent_id') || ! $this->filled('parent_id')) {
                    return;
                }

                $parent = ConstitutionPage::query()->find($this->input('parent_id'));

                if ($parent && $parent->parent_id !== null) {
                    $validator->errors()->add('parent_id', 'A subpage cannot have its own subpages.');
                }
            },
        ];
    }
}
