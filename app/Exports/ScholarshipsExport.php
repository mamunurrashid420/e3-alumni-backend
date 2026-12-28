<?php

namespace App\Exports;

use App\Models\Scholarship;

/**
 * @extends AdminListExport<Scholarship>
 */
class ScholarshipsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Scholarship): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Scholarship $r): mixed => $r->id,
            'Sort Order' => fn (Scholarship $r): mixed => $r->sort_order,
            'Title' => fn (Scholarship $r): mixed => $r->title,
            'Category' => fn (Scholarship $r): mixed => $r->category,
            'Active' => fn (Scholarship $r): mixed => $r->is_active,
            'Description' => fn (Scholarship $r): mixed => $r->description,
            'Has Admit Card' => fn (Scholarship $r): mixed => $r->has_admit_card,
            'Exam Title' => fn (Scholarship $r): mixed => $r->exam_title,
            'Exam Centre' => fn (Scholarship $r): mixed => $r->exam_centre,
            'Exam Year' => fn (Scholarship $r): mixed => $r->exam_year,
            'Exam Date' => fn (Scholarship $r): mixed => $r->exam_date?->format('Y-m-d'),
            'Exam Subjects' => fn (Scholarship $r): mixed => $r->exam_subjects ? implode(', ', $r->exam_subjects) : null,
            'Exam Instructions' => fn (Scholarship $r): mixed => $r->exam_instructions,
            'Results Published On' => fn (Scholarship $r): mixed => $r->results_published_on?->format('Y-m-d'),
            'Convener Name' => fn (Scholarship $r): mixed => $r->convener_name,
            'Convener Signature' => fn (Scholarship $r): mixed => $this->fileUrl($r->convener_signature),
            'Created At' => fn (Scholarship $r): mixed => $r->created_at,
        ];
    }
}
