<?php

namespace App\Exports;

use App\Models\BatchRepresentative;

/**
 * @extends AdminListExport<BatchRepresentative>
 */
class BatchRepresentativesExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(BatchRepresentative): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (BatchRepresentative $r): mixed => $r->id,
            'Sort Order' => fn (BatchRepresentative $r): mixed => $r->sort_order,
            'Name' => fn (BatchRepresentative $r): mixed => $r->name,
            'SSC Batch' => fn (BatchRepresentative $r): mixed => $r->ssc_batch,
            'Mobile' => fn (BatchRepresentative $r): mixed => $r->mobile_number,
            'Photo' => fn (BatchRepresentative $r): mixed => $this->fileUrl($r->photo),
        ];
    }
}
