<?php

namespace App\Enums;

use Illuminate\Validation\Rule;

/**
 * The kind of value a list-builder column holds. Fixed once a column is created (values are stored by column key,
 * so a type change would leave stored values in the wrong shape).
 */
enum DataListColumnType: string
{
    case Text = 'text';
    case LongText = 'long_text';
    case Number = 'number';
    case Phone = 'phone';
    case Email = 'email';
    case Date = 'date';
    case Photo = 'photo';
    case Dropdown = 'dropdown';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::LongText => 'Long text',
            self::Number => 'Number',
            self::Phone => 'Phone',
            self::Email => 'Email',
            self::Date => 'Date',
            self::Photo => 'Photo',
            self::Dropdown => 'Dropdown',
        };
    }

    /**
     * Validation rules for one value of this type (the "required" rule is added separately).
     *
     * @param  list<string>  $options  dropdown choices
     * @return list<mixed>
     */
    public function valueRules(array $options): array
    {
        return match ($this) {
            self::Text => ['string', 'max:1000'],
            self::LongText => ['string', 'max:10000'],
            self::Number => ['numeric', 'between:-999999999,999999999'],
            self::Phone => ['string', 'max:30'],
            self::Email => ['email', 'max:255'],
            self::Date => ['date_format:Y-m-d'],
            self::Photo => ['file', 'mimes:jpg,jpeg,png', 'max:5120'],
            self::Dropdown => [Rule::in($options)],
        };
    }
}
