<?php

namespace App\Http\Requests\Api;

use App\Services\ApplicantMessenger;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreApplicantMessageRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:'.ApplicantMessenger::MAX_NOTE_LENGTH],
        ];
    }
}
