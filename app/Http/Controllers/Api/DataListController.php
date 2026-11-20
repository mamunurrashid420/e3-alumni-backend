<?php

namespace App\Http\Controllers\Api;

use App\Enums\DataListColumnType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveDataListRequest;
use App\Http\Resources\Api\DataListResource;
use App\Models\DataList;
use App\Models\DataListColumn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Admin-built lists (super admin only): create, rename, regroup and delete. Columns and rows have their own
 * controllers.
 */
class DataListController extends Controller
{
    /**
     * Every list with its columns and row count, by group then order (the admin sidebar and Manage lists page).
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $lists = DataList::query()
            ->with('columns')
            ->withCount('rows')
            ->orderBy('group')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => DataListResource::collection($lists)]);
    }

    public function show(Request $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => new DataListResource($dataList->load('columns')->loadCount('rows'))]);
    }

    /**
     * Create an empty list at the end of its group; columns are added afterwards.
     */
    public function store(SaveDataListRequest $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $group = trim($request->validated('group'));
        $dataList = DataList::create([
            'name' => trim($request->validated('name')),
            'slug' => DataList::uniqueSlug($request->validated('name')),
            'group' => $group,
            'sort_order' => (int) DataList::query()->where('group', $group)->max('sort_order') + 1,
        ]);

        return (new DataListResource($dataList->load('columns')->loadCount('rows')))->response()->setStatusCode(201);
    }

    /**
     * Rename or regroup a list. The slug (its address) stays the same.
     */
    public function update(SaveDataListRequest $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);

        $dataList->update([
            'name' => trim($request->validated('name')),
            'group' => trim($request->validated('group')),
        ]);

        return response()->json(['data' => new DataListResource($dataList->load('columns')->loadCount('rows'))]);
    }

    /**
     * Delete a list with all its rows and their photo files.
     */
    public function destroy(Request $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);

        $photoKeys = $dataList->columns
            ->filter(fn (DataListColumn $column): bool => $column->type === DataListColumnType::Photo)
            ->pluck('key');
        $files = [];
        foreach ($dataList->rows()->get() as $row) {
            foreach ($photoKeys as $key) {
                if (! empty($row->values[$key])) {
                    $files[] = $row->values[$key];
                }
            }
        }
        $dataList->delete();
        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }

        return response()->json(null, 204);
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }
    }
}
