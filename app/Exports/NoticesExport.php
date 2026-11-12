<?php

namespace App\Exports;

use App\Models\Notice;

/**
 * @extends AdminListExport<Notice>
 */
class NoticesExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Notice): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Notice $r): mixed => $r->id,
            'Sort Order' => fn (Notice $r): mixed => $r->sort_order,
            'Title' => fn (Notice $r): mixed => $r->title,
            'Active' => fn (Notice $r): mixed => $r->is_active,
            'Body' => fn (Notice $r): mixed => $r->body,
            'Created At' => fn (Notice $r): mixed => $r->created_at,
        ];
    }
}
