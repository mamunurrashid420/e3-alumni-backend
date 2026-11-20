<?php

namespace App\Exports;

use App\Services\BatchStudentList;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The batch-wise student list exactly as shown (same filters), one row per person, with a Source column. Rows come
 * from BatchStudentList, which merges members and ex-students, so this export is collection-based rather than an
 * AdminListExport query.
 */
class BatchStudentsExport implements FromCollection, ShouldAutoSize, WithFreezePane, WithHeadings, WithStyles
{
    private const SOURCE_LABELS = [
        BatchStudentList::SOURCE_MEMBER => 'Member',
        BatchStudentList::SOURCE_EX_STUDENT => 'Ex-student',
        BatchStudentList::SOURCE_LINKED => 'Linked',
    ];

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function __construct(private Collection $rows) {}

    /**
     * @return array<string, \Closure(array<string, mixed>): mixed>
     */
    private function columns(): array
    {
        return [
            'Source' => fn (array $r): mixed => self::SOURCE_LABELS[$r['source']],
            'Batch' => fn (array $r): mixed => $r['batch_year'],
            'Member ID' => fn (array $r): mixed => $r['member_id'],
            'Name' => fn (array $r): mixed => $r['name'],
            'Name (Bangla)' => fn (array $r): mixed => $r['name_bangla'],
            "Father's Name" => fn (array $r): mixed => $r['father_name'],
            "Mother's Name" => fn (array $r): mixed => $r['mother_name'],
            'Gender' => fn (array $r): mixed => $r['gender'],
            'SSC Year' => fn (array $r): mixed => $r['ssc_year'],
            'JSC Year' => fn (array $r): mixed => $r['jsc_year'],
            'Highest Educational Degree' => fn (array $r): mixed => $r['highest_educational_degree'],
            'Present Address' => fn (array $r): mixed => $r['present_address'],
            'Permanent Address' => fn (array $r): mixed => $r['permanent_address'],
            'Email' => fn (array $r): mixed => $r['email'],
            'Mobile' => fn (array $r): mixed => $r['mobile_number'],
            'Profession' => fn (array $r): mixed => $r['profession'],
            'Designation' => fn (array $r): mixed => $r['designation'],
            'Institute Name' => fn (array $r): mixed => $r['institute_name'],
            'T-Shirt Size' => fn (array $r): mixed => $r['t_shirt_size'],
            'Blood Group' => fn (array $r): mixed => $r['blood_group'],
            'Health Condition' => fn (array $r): mixed => $r['health_condition'],
            'Deceased' => fn (array $r): mixed => $r['is_deceased'] ? 'Yes' : 'No',
            'Remarks' => fn (array $r): mixed => $r['remarks'],
            'Account Disabled' => fn (array $r): mixed => $r['is_disabled'] ? 'Yes' : 'No',
            'Photo' => fn (array $r): mixed => $r['photo'],
        ];
    }

    /**
     * @return Collection<int, list<mixed>>
     */
    public function collection(): Collection
    {
        $columns = $this->columns();

        return $this->rows->map(fn (array $row): array => array_values(array_map(
            fn (\Closure $resolve): mixed => $resolve($row),
            $columns,
        )));
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_keys($this->columns());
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
}
