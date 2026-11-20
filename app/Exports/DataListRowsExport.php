<?php

namespace App\Exports;

use App\Enums\DataListColumnType;
use App\Models\DataListColumn;
use App\Models\DataListRow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Rows of one admin-built list: a serial number, then every column in order (photos as links).
 *
 * @extends AdminListExport<DataListRow>
 */
class DataListRowsExport extends AdminListExport
{
    private int $serial = 0;

    /**
     * @param  Builder<DataListRow>  $query
     * @param  Collection<int, DataListColumn>  $listColumns
     */
    public function __construct(Builder $query, private Collection $listColumns)
    {
        parent::__construct($query);
    }

    /**
     * @return array<string, \Closure(DataListRow): mixed>
     */
    protected function columns(): array
    {
        $columns = ['Serial' => fn (DataListRow $r): mixed => ++$this->serial];
        foreach ($this->listColumns as $column) {
            // Labels may repeat (a column named "Serial", or "Lab: Others" next to section Lab + "Others"):
            // number the repeats so no column is lost.
            $heading = $column->heading();
            for ($n = 2; array_key_exists($heading, $columns); $n++) {
                $heading = "{$column->heading()} ({$n})";
            }
            $columns[$heading] = function (DataListRow $r) use ($column): mixed {
                $value = ($r->values ?? [])[$column->key] ?? null;

                return $column->type === DataListColumnType::Photo ? $this->fileUrl($value) : $value;
            };
        }

        return $columns;
    }
}
