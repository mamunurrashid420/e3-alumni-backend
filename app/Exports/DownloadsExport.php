<?php

namespace App\Exports;

use App\Models\Download;

/**
 * @extends AdminListExport<Download>
 */
class DownloadsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Download): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Download $r): mixed => $r->id,
            'Sort Order' => fn (Download $r): mixed => $r->sort_order,
            'Title' => fn (Download $r): mixed => $r->title,
            'Description' => fn (Download $r): mixed => $r->description,
            'File' => fn (Download $r): mixed => $this->fileUrl($r->file_path),
            'Created At' => fn (Download $r): mixed => $r->created_at,
        ];
    }
}
