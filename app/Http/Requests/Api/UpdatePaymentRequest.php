<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentPurpose;
use App\Models\Payment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdatePaymentRequest extends FormRequest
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
            'member_id' => ['nullable', 'string', 'exists:users,member_id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'required', 'string'],
            'mobile_number' => ['sometimes', 'required', 'string', 'max:20'],
            'payment_purpose' => ['sometimes', 'required', 'string', (new Enum(PaymentPurpose::class))->except(PaymentPurpose::retired())],
            'payment_purpose_details' => [
                Rule::requiredIf(fn (): bool => $this->touchesPurpose() && ($this->effectivePurpose()?->requiresDetails() ?? false)),
                'nullable',
                'string',
                'max:255',
            ],
            'payment_method' => ['sometimes', 'required', 'string'],
            'payment_amount' => ['sometimes', 'required', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'payment_proof_file' => ['sometimes', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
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

    /**
     * The purpose the payment will have after this update.
     */
    public function effectivePurpose(): ?PaymentPurpose
    {
        if ($this->has('payment_purpose')) {
            return PaymentPurpose::tryFrom((string) $this->input('payment_purpose'));
        }

        $payment = $this->route('payment');

        return $payment instanceof Payment ? $payment->payment_purpose : null;
    }

    /**
     * Whether the update sends the purpose or its details, so the pair must stay valid.
     */
    private function touchesPurpose(): bool
    {
        return $this->has('payment_purpose') || $this->has('payment_purpose_details');
    }
}
