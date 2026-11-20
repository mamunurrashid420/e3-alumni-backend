<?php

namespace App\Http\Requests\Api;

use App\Models\Teacher;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderTeachersRequest extends FormRequest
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
            'ids' => ['required', 'list'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * The list must name every teacher exactly once, so a stale list cannot scramble the order.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $expected = Teacher::query()->pluck('id')->sort()->values()->all();
                $given = collect($this->input('ids'))->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

                if ($given !== $expected) {
                    $validator->errors()->add('ids', 'The teacher list is out of date. Please reload the page and try again.');
                }
            },
        ];
    }
}
