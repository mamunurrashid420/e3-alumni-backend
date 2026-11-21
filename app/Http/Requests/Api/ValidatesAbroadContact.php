<?php

namespace App\Http\Requests\Api;

use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for the "lives abroad" flag and its optional foreign number.
 *
 * Abroad members get email only (no SMS), so email becomes required when the flag is on. The foreign number
 * is contact information only: never a login and not unique. It is cleared when the flag is off.
 */
trait ValidatesAbroadContact
{
    /**
     * Read the flag (accepting "true"/"false" from multipart forms) and drop the foreign number when the person
     * is not abroad. On an edit, pass the stored record: fields the request leaves out keep their stored values,
     * so a partial update never loses the number and the email check sees the real email.
     */
    protected function prepareAbroadContact(?Model $record = null): void
    {
        $abroad = $this->has('lives_abroad')
            ? filter_var($this->input('lives_abroad'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : (bool) $record?->getAttribute('lives_abroad');

        if ($abroad === null) {
            // Leave the bad value in place so the boolean rule reports it.
            return;
        }

        $foreignPhone = $this->has('foreign_phone')
            ? $this->input('foreign_phone')
            : $record?->getAttribute('foreign_phone');
        $foreignPhone = is_string($foreignPhone) ? trim($foreignPhone) : $foreignPhone;

        $merge = [
            'lives_abroad' => $abroad,
            'foreign_phone' => $abroad && $foreignPhone !== '' ? $foreignPhone : null,
        ];

        if ($record && ! $this->has('email')) {
            $merge['email'] = $record->getAttribute('email');
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function abroadContactRules(): array
    {
        return [
            'lives_abroad' => ['boolean'],
            'foreign_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 ()\-]{5,28}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function abroadContactMessages(): array
    {
        return [
            'foreign_phone.regex' => 'Enter the foreign number with digits only, optionally starting with + (e.g. +44 7911 123456).',
            'email.required_if_accepted' => 'Email is required for members living abroad, as they are contacted by email only.',
        ];
    }
}
