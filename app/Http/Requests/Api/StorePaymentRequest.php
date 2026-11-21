<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentPurpose;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StorePaymentRequest extends FormRequest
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
        $user = $this->user();
        $isAuthenticated = $user !== null;

        return [
            'member_id' => ['nullable', 'string', 'exists:users,member_id'],
            'name' => $isAuthenticated
                ? ['nullable', 'string', 'max:255']
                : ['required', 'string', 'max:255'],
            'address' => $isAuthenticated
                ? ['nullable', 'string']
                : ['required', 'string'],
            'mobile_number' => $isAuthenticated
                ? ['nullable', 'string', 'max:20']
                : ['required', 'string', 'max:20'],
            'payment_purpose' => ['required', 'string', (new Enum(PaymentPurpose::class))->except(PaymentPurpose::retired())],
            'payment_purpose_details' => [
                Rule::requiredIf(fn (): bool => PaymentPurpose::tryFrom((string) $this->input('payment_purpose'))?->requiresDetails() ?? false),
                'nullable',
                'string',
                'max:255',
            ],
            'payment_method' => ['required', 'string'],
            'payment_amount' => ['required', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'payment_proof_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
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
            'payment_purpose_details.required' => 'Please describe what this payment is for.',
        ];
    }
}
