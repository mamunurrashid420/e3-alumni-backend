<?php

namespace App\Http\Requests\Api;

use App\Enums\EventFeeType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Fee-list rules shared by the event store and update requests.
 */
trait ValidatesEventFees
{
    /**
     * Rules for the `fees` list; `$presence` is `required` on store and `sometimes` on update.
     *
     * @return array<string, array<mixed>>
     */
    protected function feeRules(string $presence): array
    {
        return [
            'fees' => [$presence, 'array', 'min:2', 'max:20'],
            'fees.*.id' => ['nullable', 'integer'],
            'fees.*.type' => ['required', Rule::enum(EventFeeType::class)],
            'fees.*.name' => ['required_if:fees.*.type,extra', 'nullable', 'string', 'max:100'],
            'fees.*.needs_batch' => ['nullable', 'boolean'],
            'fees.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * Exactly one Member and one Guest row, and distinct extra names.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $fees = $this->input('fees');
                if (! is_array($fees) || $validator->errors()->has('fees')) {
                    return;
                }

                $types = array_map(fn (mixed $fee): mixed => is_array($fee) ? ($fee['type'] ?? null) : null, $fees);
                $counts = array_count_values(array_filter($types, 'is_string'));
                if (($counts[EventFeeType::Member->value] ?? 0) !== 1 || ($counts[EventFeeType::Guest->value] ?? 0) !== 1) {
                    $validator->errors()->add('fees', 'The fee list needs exactly one Member and one Guest row.');

                    return;
                }

                $names = [];
                foreach ($fees as $fee) {
                    if (is_array($fee) && ($fee['type'] ?? null) === EventFeeType::Extra->value && is_string($fee['name'] ?? null)) {
                        $names[] = mb_strtolower(trim($fee['name']));
                    }
                }
                if (count($names) !== count(array_unique($names))) {
                    $validator->errors()->add('fees', 'Fee row names must be different.');
                }
            },
        ];
    }
}
