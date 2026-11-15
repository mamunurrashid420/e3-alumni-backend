<?php

namespace App\Http\Requests\Api;

use App\Services\SiteSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class UpdateSiteSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. Only sent keys are validated and saved.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (SiteSettings::definitions() as $key => $definition) {
            $rules[$key] = ['sometimes', ...$definition['rules']];

            if ($definition['kind'] === 'image') {
                $rules[self::removeFlagKey($key)] = ['sometimes', 'boolean'];
            }
        }

        return $rules;
    }

    /**
     * Readable field names for error messages, e.g. `payment.bkash_number` → "bkash number".
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (array_keys(SiteSettings::definitions()) as $key) {
            $name = Str::afterLast($key, '.');
            $attributes[$key] = str_replace('_', ' ', Str::replaceEnd('_html', '', Str::replaceEnd('_url', ' link', $name)));
        }

        return $attributes;
    }

    /**
     * The request key of the flag that removes an image setting, e.g. `leadership.president.remove_photo`.
     */
    public static function removeFlagKey(string $imageKey): string
    {
        return Str::beforeLast($imageKey, '.').'.remove_'.Str::afterLast($imageKey, '.');
    }
}
