<?php

namespace App\Http\Controllers\Api;

use App\Exports\TeachersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReorderTeachersRequest;
use App\Http\Requests\Api\StoreTeacherRequest;
use App\Http\Requests\Api\UpdateTeacherRequest;
use App\Http\Resources\Api\PublicTeacherResource;
use App\Http\Resources\Api\TeacherResource;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TeacherController extends Controller
{
    /**
     * The public Teachers & Staff page: serving staff, then former staff (retired or deceased). Only the
     * allowlisted public fields are returned, whoever is asking.
     */
    public function publicIndex(): JsonResponse
    {
        $teachers = Teacher::query()->orderBy('sort_order')->orderBy('id')->get();
        [$current, $former] = $teachers->partition(fn (Teacher $teacher): bool => $teacher->isCurrentStaff());

        return response()->json([
            'current' => PublicTeacherResource::collection($current->values()),
            'former' => PublicTeacherResource::collection($former->values()),
        ]);
    }

    /**
     * Every teacher with every field (super admin only), filtered by status, alive/deceased and search text.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $teachers = $this->filteredQuery($this->validatedFilters($request))->get();

        return response()->json(['data' => TeacherResource::collection($teachers)]);
    }

    /**
     * Add a teacher at the end of the list (super admin only).
     */
    public function store(StoreTeacherRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }
        $data['sort_order'] = (int) Teacher::query()->max('sort_order') + 1;

        $teacher = Teacher::create($data);

        return (new TeacherResource($teacher->fresh()))->response()->setStatusCode(201);
    }

    /**
     * Update a teacher's details (super admin only).
     */
    public function update(UpdateTeacherRequest $request, Teacher $teacher): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }
        $oldPhoto = $teacher->photo;
        $teacher->update($data);

        if (isset($data['photo']) && $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return response()->json(['data' => new TeacherResource($teacher->fresh())]);
    }

    /**
     * Remove a teacher and the photo (super admin only).
     */
    public function destroy(Request $request, Teacher $teacher): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $photo = $teacher->photo;
        $teacher->delete();
        if ($photo) {
            Storage::disk('public')->delete($photo);
        }

        return response()->json(null, 204);
    }

    /**
     * Set the order of every teacher from the full list of ids (super admin only).
     */
    public function reorder(ReorderTeachersRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        DB::transaction(function () use ($request): void {
            foreach ($request->validated('ids') as $index => $id) {
                Teacher::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json(['data' => TeacherResource::collection($this->filteredQuery([])->get())]);
    }

    /**
     * Download the shown teachers as an Excel file (super admin only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return Excel::download(
            new TeachersExport($this->filteredQuery($this->validatedFilters($request))),
            'teachers-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    /**
     * @return array{status?: string|null, alive?: string|null, search?: string|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'status' => ['nullable', 'in:current,former'],
            'alive' => ['nullable', 'in:alive,deceased'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function storePhoto(UploadedFile $file): string
    {
        $filename = 'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension();

        return $file->storeAs('teachers', $filename, 'public');
    }

    /**
     * Teachers in display order. "current" means serving and alive; "former" means retired or deceased (the
     * public page's split). Search matches name, Bangla name, mobile and department.
     *
     * @param  array{status?: string|null, alive?: string|null, search?: string|null}  $filters
     * @return Builder<Teacher>
     */
    private function filteredQuery(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;
        $alive = $filters['alive'] ?? null;

        return Teacher::query()
            ->when($status === 'current', fn (Builder $q) => $q->where('is_current', true)->where('is_deceased', false))
            ->when($status === 'former', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('is_current', false)->orWhere('is_deceased', true)))
            ->when($alive !== null, fn (Builder $q) => $q->where('is_deceased', $alive === 'deceased'))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes(mb_strtolower($search), '%_'.chr(92)).'%';
                $q->where(function (Builder $q) use ($like): void {
                    foreach (['name', 'name_bangla', 'mobile_number', 'department'] as $column) {
                        $q->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                    }
                });
            })
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
