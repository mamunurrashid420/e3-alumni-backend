<?php

namespace App\Exports;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Base for the admin list Excel exports: one row per model, columns defined as heading => value resolver.
 *
 * @template TModel of Model
 */
abstract class AdminListExport implements FromQuery, ShouldAutoSize, WithFreezePane, WithHeadings, WithMapping, WithStyles
{
    /**
     * @var array<string, Closure(TModel): mixed>|null
     */
    private ?array $resolvedColumns = null;

    /**
     * @param  Builder<TModel>  $query
     */
    public function __construct(protected Builder $query) {}

    /**
     * Column heading => resolver that returns the cell value for a row.
     *
     * @return array<string, Closure(TModel): mixed>
     */
    abstract protected function columns(): array;

    /**
     * @return Builder<TModel>
     */
    public function query(): Builder
    {
        return $this->query;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_keys($this->resolvedColumns());
    }

    /**
     * @return list<mixed>
     */
    public function map(mixed $row): array
    {
        return array_values(array_map(
            fn (Closure $resolve): mixed => $this->formatValue($resolve($row)),
            $this->resolvedColumns(),
        ));
    }

    /**
     * @return array<string, Closure(TModel): mixed>
     */
    private function resolvedColumns(): array
    {
        return $this->resolvedColumns ??= $this->columns();
    }

    public function freezePane(): string
    {
        return 'A2';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    /**
     * Public URL for a file stored on the public disk.
     */
    protected function fileUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    /**
     * Convert enums, dates and booleans into spreadsheet-friendly values.
     */
    protected function formatValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
            default => $value,
        };
    }
}
