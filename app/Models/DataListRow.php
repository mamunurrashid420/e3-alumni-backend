<?php

namespace App\Models;

use App\Enums\DataListColumnType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One row of an admin-built list. `values` maps column key => value (a photo column holds the stored file path).
 * `search_text` is a lower-case copy of the searchable values, rebuilt whenever the row or its columns change.
 */
class DataListRow extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'data_list_id',
        'values',
        'search_text',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'values' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DataList, $this>
     */
    public function dataList(): BelongsTo
    {
        return $this->belongsTo(DataList::class);
    }

    /**
     * Rebuild `search_text` from the values of every non-photo column.
     *
     * @param  Collection<int, DataListColumn>  $columns
     */
    public function refreshSearchText(Collection $columns): void
    {
        $values = $this->values ?? [];
        $this->search_text = mb_strtolower($columns
            ->reject(fn (DataListColumn $column): bool => $column->type === DataListColumnType::Photo)
            ->map(fn (DataListColumn $column): string => trim((string) ($values[$column->key] ?? '')))
            ->filter(fn (string $value): bool => $value !== '')
            ->implode("\n"));
    }
}
