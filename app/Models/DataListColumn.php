<?php

namespace App\Models;

use App\Enums\DataListColumnType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataListColumn extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'data_list_id',
        'key',
        'label',
        'type',
        'options',
        'required',
        'section',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DataListColumnType::class,
            'options' => 'array',
            'required' => 'boolean',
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
     * Heading used in exports: "Section: Label" when the column has a section, so repeated labels such as
     * "Others" stay distinct.
     */
    public function heading(): string
    {
        return $this->section ? "{$this->section}: {$this->label}" : $this->label;
    }
}
