<?php

namespace App\Exports;

use App\Models\GalleryPhoto;

/**
 * @extends AdminListExport<GalleryPhoto>
 */
class GalleryPhotosExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(GalleryPhoto): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (GalleryPhoto $r): mixed => $r->id,
            'Sort Order' => fn (GalleryPhoto $r): mixed => $r->sort_order,
            'Category' => fn (GalleryPhoto $r): mixed => $r->category,
            'Image' => fn (GalleryPhoto $r): mixed => $this->fileUrl($r->image),
            'Created At' => fn (GalleryPhoto $r): mixed => $r->created_at,
        ];
    }
}
