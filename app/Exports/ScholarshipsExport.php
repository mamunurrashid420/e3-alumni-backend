<?php

namespace App\Exports;

use App\Models\Scholarship;

/**
 * @extends AdminListExport<Scholarship>
 */
class ScholarshipsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Scholarship): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Scholarship $r): mixed => $r->id,
            'Sort Order' => fn (Scholarship $r): mixed => $r->sort_order,
            'Title' => fn (Scholarship $r): mixed => $r->title,
            'Category' => fn (Scholarship $r): mixed => $r->category,
            'Active' => fn (Scholarship $r): mixed => $r->is_active,
            'Description' => fn (Scholarship $r): mixed => $r->description,
            'Created At' => fn (Scholarship $r): mixed => $r->created_at,
        ];
    }
}
