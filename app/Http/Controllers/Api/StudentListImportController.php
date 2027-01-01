<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentListImport;
use App\Services\StudentListWorkbook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel upload of ex-students into the batch-wise list (super_admin only). The browser sends the same file to every
 * step; nothing is kept on the server between them.
 */
class StudentListImportController extends Controller
{
    public function __construct(private StudentListImport $import, private StudentListWorkbook $workbook) {}

    public function template(Request $request): StreamedResponse
    {
        $this->authorizeAdmin($request);

        return $this->workbook->template();
    }

    /**
     * What an upload would do. Saves nothing.
     */
    public function check(Request $request): JsonResponse
    {
        $report = $this->import->check($this->filePath($request));

        return response()->json(['data' => [
            'total' => $report['total'],
            'ready' => count($report['ready']),
            'repeats' => array_map(fn (array $row): array => Arr::except($row, 'data'), $report['repeats']),
            'problems' => array_map(fn (array $row): array => Arr::except($row, 'cells'), $report['problems']),
            'ignored_columns' => $report['ignored_columns'],
        ]]);
    }

    /**
     * Add the ready rows, and the repeats listed in `add_anyway` by row number.
     */
    public function store(Request $request): JsonResponse
    {
        $path = $this->filePath($request);
        $rows = $request->validate(['add_anyway' => ['sometimes', 'array'], 'add_anyway.*' => ['integer']])['add_anyway'] ?? [];

        return response()->json(['data' => ['added' => $this->import->add($path, array_map('intval', array_values($rows)))]], 201);
    }

    /**
     * Download the rows with mistakes, each with its reason, ready to fix and upload.
     */
    public function problems(Request $request): StreamedResponse
    {
        return $this->workbook->problems($this->import->check($this->filePath($request))['problems']);
    }

    private function filePath(Request $request): string
    {
        $this->authorizeAdmin($request);
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:5120']], [
            'file.extensions' => 'Choose an Excel file that ends in .xlsx.',
            'file.max' => 'The file is larger than 5 MB.',
        ]);

        return $request->file('file')->getRealPath();
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
    }
}
