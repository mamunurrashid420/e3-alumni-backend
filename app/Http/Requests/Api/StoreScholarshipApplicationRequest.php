<?php

namespace App\Http\Requests\Api;

use App\Enums\Gender;
use App\Models\Scholarship;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScholarshipApplicationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    public function prepareForValidation(): void
    {
        if ($this->has('applicant_phone')) {
            $mobile = preg_replace('/[^0-9]/', '', $this->applicant_phone);
            if (strlen($mobile) === 13 && str_starts_with($mobile, '880')) {
                $mobile = substr($mobile, 2);
            }
            $this->merge(['applicant_phone' => $mobile]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $need = $this->isExamScholarship() ? 'required' : 'nullable';

        return [
            'scholarship_id' => ['required', 'integer', Rule::exists('scholarships', 'id')],
            'applicant_name' => ['required', 'string', 'max:255'],
            'applicant_email' => ['nullable', 'string', 'email', 'max:255'],
            'applicant_phone' => ['required', 'string', 'size:11'],
            'applicant_address' => ['nullable', 'string'],
            'class_or_grade' => [$need, 'string', 'max:255'],
            'school_name' => [$need, 'string', 'max:255'],
            'eiin' => [$need, 'digits:6'],
            'father_name' => [$need, 'string', 'max:255'],
            'mother_name' => [$need, 'string', 'max:255'],
            'date_of_birth' => [$need, 'date', 'before:today'],
            'gender' => [$need, Rule::enum(Gender::class)],
            'photo' => [$need, 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'parent_or_guardian_name' => ['nullable', 'string', 'max:255'],
            'academic_proof_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'other_document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'statement' => ['nullable', 'string'],
            'applicant_signature' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    /**
     * Whether the chosen scholarship has an exam (and so an admit card).
     */
    private function isExamScholarship(): bool
    {
        $scholarshipId = $this->input('scholarship_id');

        if (! is_numeric($scholarshipId)) {
            return false;
        }

        return Scholarship::query()->whereKey((int) $scholarshipId)->value('has_admit_card') === true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'applicant_signature.image' => 'The signature must be a JPG or PNG image.',
            'applicant_signature.mimes' => 'The signature must be a JPG or PNG image.',
        ];
    }
}
