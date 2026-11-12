<?php

namespace App\Exports;

use App\Models\HonorBoardEntry;

/**
 * @extends AdminListExport<HonorBoardEntry>
 */
class HonorBoardEntriesExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(HonorBoardEntry): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (HonorBoardEntry $r): mixed => $r->id,
            'Sort Order' => fn (HonorBoardEntry $r): mixed => $r->sort_order,
            'Role' => fn (HonorBoardEntry $r): mixed => $r->role,
            'Name' => fn (HonorBoardEntry $r): mixed => $r->name,
            'Member ID' => fn (HonorBoardEntry $r): mixed => $r->member_id,
            'Durations' => fn (HonorBoardEntry $r): mixed => $r->durations,
            'Photo' => fn (HonorBoardEntry $r): mixed => $this->fileUrl($r->photo),
        ];
    }
}
