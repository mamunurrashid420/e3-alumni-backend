<?php

namespace App\Http\Requests\Api;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventGuestRegistrationRequest extends FormRequest
{
    use ValidatesEventRegistration;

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
        $rules = $this->registrationRules();
        $rules['ssc_jsc'][] = Rule::requiredIf(function (): bool {
            $event = $this->route('event');

            return $event instanceof Event && ! $event->kind->isCompetition();
        });

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:1000'],
            ...$rules,
        ];
    }
}
