<?php

namespace App\Http\Requests\Api;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\TShirtSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExStudentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. The same rules apply on update. At least one of SSC
     * and JSC year is needed so the row has a batch.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'name_bangla' => ['nullable', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'ssc_year' => ['nullable', 'required_without:jsc_year', 'integer', 'between:1900,2100'],
            'jsc_year' => ['nullable', 'required_without:ssc_year', 'integer', 'between:1900,2100'],
            'highest_educational_degree' => ['nullable', 'string', 'max:255'],
            'present_address' => ['nullable', 'string', 'max:1000'],
            'permanent_address' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'profession' => ['nullable', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'institute_name' => ['nullable', 'string', 'max:255'],
            't_shirt_size' => ['nullable', Rule::enum(TShirtSize::class)],
            'blood_group' => ['nullable', Rule::enum(BloodGroup::class)],
            'health_condition' => ['nullable', 'string', 'max:5000'],
            'is_deceased' => ['sometimes', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ssc_year.required_without' => 'Enter the SSC year or the JSC year.',
            'jsc_year.required_without' => 'Enter the SSC year or the JSC year.',
        ];
    }
}
