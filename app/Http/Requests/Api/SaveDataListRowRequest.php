<?php

namespace App\Http\Requests\Api;

use App\Enums\DataListColumnType;
use App\Models\DataList;
use App\Models\DataListColumn;
use App\Models\DataListRow;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add or update a row. Rules come from the list's columns: `values[<column key>]` per column (a file for photo
 * columns), plus `remove_photos[]` naming photo columns to clear. A required photo already on the row stays
 * satisfied unless it is being removed.
 */
class SaveDataListRowRequest extends FormRequest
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
        /** @var DataList $dataList */
        $dataList = $this->route('dataList');
        $row = $this->route('row');
        $existing = $row instanceof DataListRow ? ($row->values ?? []) : [];
        $removing = (array) $this->input('remove_photos', []);

        $rules = [
            'values' => ['nullable', 'array'],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['string'],
        ];
        foreach ($dataList->columns as $column) {
            /** @var DataListColumn $column */
            $hasStoredPhoto = $column->type === DataListColumnType::Photo
                && ! empty($existing[$column->key])
                && ! in_array($column->key, $removing, true);
            $presence = $column->required && ! $hasStoredPhoto ? 'required' : 'nullable';
            $options = $column->options ?? [];
            if ($column->type === DataListColumnType::Dropdown && isset($existing[$column->key])) {
                // A value saved before its choice was removed may be kept as it is.
                $options[] = (string) $existing[$column->key];
            }
            $rules['values.'.$column->key] = [$presence, ...$column->type->valueRules($options)];
        }

        return $rules;
    }

    /**
     * Name fields by their column labels in error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        /** @var DataList $dataList */
        $dataList = $this->route('dataList');

        return $dataList->columns
            ->mapWithKeys(fn (DataListColumn $column): array => ['values.'.$column->key => $column->label])
            ->all();
    }
}
