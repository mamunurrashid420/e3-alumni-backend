<?php

namespace App\Http\Controllers\Api;

use App\Exports\BatchStudentsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LinkExStudentRequest;
use App\Http\Requests\Api\StoreExStudentRequest;
use App\Http\Requests\Api\UpdateExStudentRequest;
use App\Http\Resources\Api\ExStudentResource;
use App\Models\ExStudent;
use App\Services\BatchStudentList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The batch-wise student list (members plus typed-in ex-students) and the ex-student rows behind it. Admin only;
 * nothing here is public. Marking an ex-student deceased or ill never changes a member account.
 */
class ExStudentController extends Controller
{
    public function __construct(private BatchStudentList $list) {}

    /**
     * One page of the combined list, filtered by batch, source, condition and search text.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $filters = $this->validatedFilters($request);
        $perPage = (int) ($filters['per_page'] ?? 50);
        $rows = $this->list->rows($filters);
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($filters['page'] ?? 1)), $lastPage);
        $pageRows = $rows->forPage($page, $perPage)->values();

        return response()->json([
            'data' => $pageRows,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total === 0 ? 0 : ($page - 1) * $perPage + 1,
                'to' => ($page - 1) * $perPage + $pageRows->count(),
            ],
        ]);
    }

    /**
     * Batch years that have at least one member or ex-student, newest first.
     */
    public function batchYears(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => $this->list->batchYears()]);
    }

    /**
     * Download exactly the shown rows (all pages) as an Excel file.
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return Excel::download(
            new BatchStudentsExport($this->list->rows($this->validatedFilters($request))),
            'batch-students-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    /**
     * An ex-student row as typed, with the linked member if any.
     */
    public function show(Request $request, ExStudent $exStudent): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => new ExStudentResource($exStudent->load('user'))]);
    }

    public function store(StoreExStudentRequest $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }
        $exStudent = ExStudent::create($data);

        return (new ExStudentResource($exStudent->fresh()->load('user')))->response()->setStatusCode(201);
    }

    public function update(UpdateExStudentRequest $request, ExStudent $exStudent): JsonResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }
        $oldPhoto = $exStudent->photo;
        $exStudent->update($data);

        if (isset($data['photo']) && $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return response()->json(['data' => new ExStudentResource($exStudent->fresh()->load('user'))]);
    }

    /**
     * Remove an ex-student row and its photo. A linked member is untouched and reappears as a member row.
     */
    public function destroy(Request $request, ExStudent $exStudent): JsonResponse
    {
        $this->authorizeAdmin($request);

        $photo = $exStudent->photo;
        $exStudent->delete();
        if ($photo) {
            Storage::disk('public')->delete($photo);
        }

        return response()->json(null, 204);
    }

    /**
     * Link the row to a member: the list then shows the member's live details. The member is not changed.
     */
    public function link(LinkExStudentRequest $request, ExStudent $exStudent): JsonResponse
    {
        $this->authorizeAdmin($request);

        $exStudent->forceFill(['user_id' => $request->member()?->id])->save();

        return response()->json(['data' => new ExStudentResource($exStudent->fresh()->load('user'))]);
    }

    /**
     * Unlink the row: the typed details show again and the member gets their own row back.
     */
    public function unlink(Request $request, ExStudent $exStudent): JsonResponse
    {
        $this->authorizeAdmin($request);

        $exStudent->forceFill(['user_id' => null])->save();

        return response()->json(['data' => new ExStudentResource($exStudent->fresh()->load('user'))]);
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }
    }

    /**
     * @return array{batch?: int|null, source?: string|null, condition?: string|null, search?: string|null, page?: int|null, per_page?: int|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'batch' => ['nullable', 'integer', 'between:1900,2100'],
            'source' => ['nullable', 'in:'.implode(',', [BatchStudentList::SOURCE_MEMBER, BatchStudentList::SOURCE_EX_STUDENT, BatchStudentList::SOURCE_LINKED])],
            'condition' => ['nullable', 'in:alive,deceased,ill'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,200'],
        ]);
    }

    private function storePhoto(UploadedFile $file): string
    {
        $filename = 'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension();

        return $file->storeAs('ex-students', $filename, 'public');
    }
}
