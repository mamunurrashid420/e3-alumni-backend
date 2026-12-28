<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateScholarshipRequest extends FormRequest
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
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'has_admit_card' => ['sometimes', 'boolean'],
            'exam_title' => ['required_if_accepted:has_admit_card', 'nullable', 'string', 'max:255'],
            'exam_centre' => ['required_if_accepted:has_admit_card', 'nullable', 'string', 'max:255'],
            'exam_year' => ['required_if_accepted:has_admit_card', 'nullable', 'integer', 'between:2000,2100'],
            'exam_subjects' => ['required_if_accepted:has_admit_card', 'nullable', 'array', 'min:1'],
            'exam_subjects.*' => ['required', 'string', 'max:100'],
            'exam_instructions' => ['required_if_accepted:has_admit_card', 'nullable', 'string', 'max:5000'],
            'exam_date' => ['nullable', 'date'],
            'results_published_on' => ['nullable', 'date'],
            'convener_name' => ['nullable', 'string', 'max:255'],
            'convener_signature' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'remove_convener_signature' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'convener_signature.image' => 'The signature must be a JPG or PNG image.',
            'convener_signature.mimes' => 'The signature must be a JPG or PNG image.',
        ];
    }
}
