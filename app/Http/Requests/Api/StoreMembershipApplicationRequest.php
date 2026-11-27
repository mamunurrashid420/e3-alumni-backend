<?php

namespace App\Http\Requests\Api;

use App\Enums\TShirtSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMembershipApplicationRequest extends FormRequest
{
    use ValidatesAbroadContact;

    /**
     * SSC/JSC batch years offered on the public membership form (kept in step with the frontend's year lists).
     */
    public const EARLIEST_BATCH_YEAR = 1969;

    public const LATEST_BATCH_YEAR = 2040;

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
    public function prepareForValidation()
    {
        if ($this->has('mobile_number')) {
            $mobile = $this->mobile_number;
            // Remove all non-digit characters
            $mobile = preg_replace('/[^0-9]/', '', $mobile);

            // Normalize BD mobile numbers: if it's 13 digits starting with 880, remove 88
            if (strlen($mobile) === 13 && str_starts_with($mobile, '880')) {
                $mobile = substr($mobile, 2);
            }

            $this->merge([
                'mobile_number' => $mobile,
            ]);
        }

        $this->prepareAbroadContact();
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'membership_type' => ['required', 'string', 'in:GENERAL,LIFETIME,ASSOCIATE'],
            'full_name' => ['required', 'string', 'max:255'],
            'name_bangla' => ['required', 'string', 'max:255'],
            'father_name' => ['required', 'string', 'max:255'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', 'string', 'in:MALE,FEMALE,OTHER'],
            'jsc_year' => ['nullable', 'integer', 'min:'.self::EARLIEST_BATCH_YEAR, 'max:'.self::LATEST_BATCH_YEAR],
            'ssc_year' => ['nullable', 'integer', 'min:'.self::EARLIEST_BATCH_YEAR, 'max:'.self::LATEST_BATCH_YEAR],
            'studentship_proof_type' => ['nullable', 'string', 'in:JSC,EIGHT,SSC,METRIC_CERTIFICATE,MARK_SHEET,OTHERS'],
            'studentship_proof_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'highest_educational_degree' => ['nullable', 'string', 'max:255'],
            'present_address' => ['required', 'string'],
            'permanent_address' => ['required', 'string'],
            'email' => [
                'required_if_accepted:lives_abroad',
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('membership_applications', 'email')->where(function ($query) {
                    return $query->whereIn('status', ['PENDING', 'APPROVED']);
                }),
            ],
            'mobile_number' => [
                'required',
                'string',
                'size:11',
                Rule::unique('users', 'phone'),
                Rule::unique('membership_applications', 'mobile_number')->where(function ($query) {
                    return $query->whereIn('status', ['PENDING', 'APPROVED']);
                }),
            ],
            'profession' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'institute_name' => ['nullable', 'string', 'max:255'],
            't_shirt_size' => ['required', 'string', Rule::enum(TShirtSize::class)],
            'blood_group' => ['required', 'string', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
            'comments' => ['nullable', 'string', 'max:2000'],
            'entry_fee' => ['nullable', 'numeric', 'min:0'],
            'payment_years' => ['required', 'string'],
            'payment_method' => ['required', 'string', 'max:255'],
            'receipt_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'signature' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            ...$this->abroadContactRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->abroadContactMessages();
    }
}
