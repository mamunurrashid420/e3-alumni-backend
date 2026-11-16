<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScholarshipApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class ScholarshipHolderController extends Controller
{
    /**
     * Public list of scholarship winners, grouped by exam year (newest first).
     *
     * Only scholarships whose results have been published (on or before today) are included,
     * whether or not the scholarship is still active.
     */
    public function index(): JsonResponse
    {
        $holders = ScholarshipApplication::query()
            ->join('scholarships', 'scholarships.id', '=', 'scholarship_applications.scholarship_id')
            ->whereNotNull('scholarship_applications.scholarship_grade')
            ->whereNotNull('scholarships.results_published_on')
            ->whereDate('scholarships.results_published_on', '<=', today())
            ->orderByDesc('scholarships.exam_year')
            ->orderBy('scholarships.title')
            ->orderBy('scholarship_applications.scholarship_grade')
            ->orderBy('scholarship_applications.roll_number')
            ->get([
                'scholarships.exam_year',
                'scholarships.title as scholarship_title',
                'scholarship_applications.applicant_name',
                'scholarship_applications.school_name',
                'scholarship_applications.class_or_grade',
                'scholarship_applications.scholarship_grade',
            ]);

        $years = $holders
            ->groupBy('exam_year')
            ->map(fn (Collection $group, int|string $year): array => [
                'year' => (int) $year,
                'holders' => $group->map(fn (ScholarshipApplication $holder): array => [
                    'name' => $holder->applicant_name,
                    'school_name' => $holder->school_name,
                    'class_or_grade' => $holder->class_or_grade,
                    'scholarship_title' => $holder->scholarship_title,
                    'scholarship_grade' => $holder->scholarship_grade,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return response()->json(['data' => $years]);
    }
}
