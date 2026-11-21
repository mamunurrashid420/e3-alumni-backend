<?php

namespace App\Http\Requests\Api;

use App\Services\ApplicantMessenger;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RejectMembershipApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:'.ApplicantMessenger::MAX_NOTE_LENGTH],
            'notify' => ['sometimes', 'boolean'],
        ];
    }
}
