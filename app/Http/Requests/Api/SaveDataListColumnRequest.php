<?php

namespace App\Http\Requests\Api;

use App\Enums\DataListColumnType;
use App\Models\DataList;
use App\Models\DataListColumn;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add or change a column. The type is chosen on create only; on update it is ignored (the stored values were made
 * for that type). Label and section together must be unique in the list so export headings stay distinct.
 */
class SaveDataListColumnRequest extends FormRequest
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
        $type = $this->columnType();

        return [
            'label' => ['required', 'string', 'max:255'],
            'type' => $this->existingColumn() ? ['prohibited'] : ['required', Rule::enum(DataListColumnType::class)],
            'options' => $type === DataListColumnType::Dropdown ? ['required', 'array', 'min:1', 'max:100'] : ['prohibited'],
            'options.*' => ['required', 'string', 'max:255', 'distinct'],
            'required' => ['sometimes', 'boolean'],
            'section' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var DataList $dataList */
                $dataList = $this->route('dataList');
                $section = trim((string) $this->input('section')) ?: null;
                $clash = $dataList->columns()
                    ->whereRaw('LOWER(label) = ?', [mb_strtolower(trim((string) $this->input('label')))])
                    ->when($section === null, fn ($q) => $q->whereNull('section'), fn ($q) => $q->whereRaw('LOWER(section) = ?', [mb_strtolower($section)]))
                    ->when($this->existingColumn(), fn ($q) => $q->whereKeyNot($this->existingColumn()->id))
                    ->exists();
                if ($clash) {
                    $validator->errors()->add('label', 'This list already has a column with this name in the same section.');
                }
            },
        ];
    }

    /**
     * The column being changed, or null when adding one.
     */
    public function existingColumn(): ?DataListColumn
    {
        $column = $this->route('column');

        return $column instanceof DataListColumn ? $column : null;
    }

    /**
     * The type the column has (update) or will have (create).
     */
    public function columnType(): ?DataListColumnType
    {
        return $this->existingColumn()?->type ?? DataListColumnType::tryFrom((string) $this->input('type'));
    }
}
