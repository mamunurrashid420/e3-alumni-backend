<?php

namespace App\Http\Requests\Api;

use App\Enums\EventKind;
use App\Enums\EventStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    use ValidatesEventFees;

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
            'kind' => ['sometimes', 'required', Rule::enum(EventKind::class)],
            ...$this->feeRules('sometimes'),
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'team_label' => ['nullable', 'string', 'max:30'],
            'card_title' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:255'],
            'event_at' => ['sometimes', 'required', 'date'],
            'registration_opens_at' => ['sometimes', 'required', 'date'],
            'registration_closes_at' => ['sometimes', 'required', 'date', 'after:registration_opens_at'],
            'status' => ['sometimes', 'required', 'string', Rule::in([EventStatus::Draft->value, EventStatus::Open->value, EventStatus::Closed->value])],
            'cover_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }
}
