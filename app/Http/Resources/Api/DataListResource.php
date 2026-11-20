<?php

namespace App\Http\Resources\Api;

use App\Models\DataList;
use App\Models\DataListColumn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DataList
 */
class DataListResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'group' => $this->group,
            'sort_order' => $this->sort_order,
            'rows_count' => $this->whenCounted('rows'),
            'columns' => $this->whenLoaded('columns', fn () => $this->columns->map(fn (DataListColumn $column): array => [
                'id' => $column->id,
                'key' => $column->key,
                'label' => $column->label,
                'type' => $column->type->value,
                'options' => $column->options ?? [],
                'required' => $column->required,
                'section' => $column->section,
                'sort_order' => $column->sort_order,
            ])->values()),
        ];
    }
}
