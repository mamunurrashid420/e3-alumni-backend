<?php

namespace App\Exports;

use App\Models\News;

/**
 * @extends AdminListExport<News>
 */
class NewsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(News): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (News $r): mixed => $r->id,
            'Sort Order' => fn (News $r): mixed => $r->sort_order,
            'Title' => fn (News $r): mixed => $r->title,
            'Slug' => fn (News $r): mixed => $r->slug,
            'Author' => fn (News $r): mixed => $r->author,
            'Published' => fn (News $r): mixed => $r->is_published,
            'Published At' => fn (News $r): mixed => $r->published_at,
            'Description' => fn (News $r): mixed => $r->description,
            'Body' => fn (News $r): mixed => $r->body,
            'Image' => fn (News $r): mixed => $this->fileUrl($r->image),
            'Created At' => fn (News $r): mixed => $r->created_at,
        ];
    }
}
