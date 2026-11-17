<?php

namespace App\Http\Requests\Api;

use App\Models\ConstitutionPage;
use App\Services\ConstitutionHtmlSanitizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateConstitutionPageRequest extends FormRequest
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
        /** @var ConstitutionPage $page */
        $page = $this->route('constitutionPage');
        $parentId = $this->exists('parent_id') ? $this->input('parent_id') : $page->parent_id;

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => [
                'sometimes', 'required', 'string', 'max:100', 'regex:'.StoreConstitutionPageRequest::SLUG_REGEX,
                Rule::unique('constitution_pages', 'slug')
                    ->where(fn ($query) => $parentId ? $query->where('parent_id', $parentId) : $query->whereNull('parent_id'))
                    ->ignore($page),
            ],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:constitution_pages,id'],
            'content' => ['sometimes', 'nullable', 'string', 'max:'.ConstitutionHtmlSanitizer::MAX_LENGTH],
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
     * Keep the tree two levels deep and slugs unique when a page moves.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('parent_id') || ! $this->exists('parent_id')) {
                    return;
                }

                /** @var ConstitutionPage $page */
                $page = $this->route('constitutionPage');
                $newParentId = $this->input('parent_id');

                if ($newParentId === null || (int) $newParentId === (int) $page->parent_id) {
                    return;
                }

                if ((int) $newParentId === $page->id) {
                    $validator->errors()->add('parent_id', 'A page cannot be its own parent.');

                    return;
                }

                $parent = ConstitutionPage::query()->find($newParentId);

                if ($parent && $parent->parent_id !== null) {
                    $validator->errors()->add('parent_id', 'A subpage cannot have its own subpages.');
                } elseif ($page->children()->exists()) {
                    $validator->errors()->add('parent_id', 'A page that has subpages cannot be moved under another page.');
                }
            },
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->exists('slug') || ! $this->exists('parent_id')) {
                    return;
                }

                /** @var ConstitutionPage $page */
                $page = $this->route('constitutionPage');
                $newParentId = $this->input('parent_id');

                $taken = ConstitutionPage::query()
                    ->where('slug', $page->slug)
                    ->whereKeyNot($page->id)
                    ->when($newParentId, fn ($q) => $q->where('parent_id', $newParentId), fn ($q) => $q->whereNull('parent_id'))
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('slug', 'Another page at this level already uses this slug.');
                }
            },
        ];
    }
}
