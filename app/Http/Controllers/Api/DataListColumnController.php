<?php

namespace App\Http\Controllers\Api;

use App\Enums\DataListColumnType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveDataListColumnRequest;
use App\Http\Resources\Api\DataListResource;
use App\Models\DataList;
use App\Models\DataListColumn;
use App\Models\DataListRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Columns of an admin-built list (super admin only). Every action answers with the whole list and its columns so
 * the editor can redraw from one response.
 */
class DataListColumnController extends Controller
{
    /**
     * Add a column at the end. Existing rows simply have no value for it.
     */
    public function store(SaveDataListColumnRequest $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);

        $dataList->columns()->create([
            'key' => $dataList->uniqueColumnKey($request->validated('label')),
            'label' => trim($request->validated('label')),
            'type' => $request->validated('type'),
            'options' => $this->cleanOptions($request),
            'required' => $request->boolean('required'),
            'section' => trim((string) $request->validated('section')) ?: null,
            'sort_order' => (int) $dataList->columns()->max('sort_order') + 1,
        ]);

        return $this->listResponse($dataList, 201);
    }

    /**
     * Rename a column, change its section, "required" flag or dropdown choices. The type never changes. Values that
     * are no longer a dropdown choice are kept as they are.
     */
    public function update(SaveDataListColumnRequest $request, DataList $dataList, DataListColumn $column): JsonResponse
    {
        $this->authorizeAdmin($request);

        $column->update([
            'label' => trim($request->validated('label')),
            'options' => $this->cleanOptions($request),
            'required' => $request->boolean('required'),
            'section' => trim((string) $request->validated('section')) ?: null,
        ]);

        return $this->listResponse($dataList);
    }

    /**
     * Delete a column and its value in every row (photo files too).
     */
    public function destroy(Request $request, DataList $dataList, DataListColumn $column): JsonResponse
    {
        $this->authorizeAdmin($request);

        $files = [];
        DB::transaction(function () use ($dataList, $column, &$files): void {
            $column->delete();
            $remaining = $dataList->columns()->get();
            $dataList->rows()->get()->each(function (DataListRow $row) use ($column, $remaining, &$files): void {
                $values = $row->values ?? [];
                if (! array_key_exists($column->key, $values)) {
                    return;
                }
                if ($column->type === DataListColumnType::Photo && ! empty($values[$column->key])) {
                    $files[] = $values[$column->key];
                }
                unset($values[$column->key]);
                $row->values = $values;
                $row->refreshSearchText($remaining);
                $row->save();
            });
        });
        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }

        return $this->listResponse($dataList);
    }

    /**
     * Set the column order from the full list of column ids.
     */
    public function reorder(Request $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);

        $ids = $request->validate([
            'ids' => ['required', 'list'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids'];
        $expected = $dataList->columns()->pluck('id')->sort()->values()->all();
        $given = collect($ids)->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
        if ($given !== $expected) {
            throw ValidationException::withMessages(['ids' => 'The column list is out of date. Please reload the page and try again.']);
        }

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $index => $id) {
                DataListColumn::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });

        return $this->listResponse($dataList);
    }

    /**
     * @return list<string>|null
     */
    private function cleanOptions(SaveDataListColumnRequest $request): ?array
    {
        if ($request->columnType() !== DataListColumnType::Dropdown) {
            return null;
        }

        return collect($request->validated('options'))->map(fn (string $option): string => trim($option))->values()->all();
    }

    private function listResponse(DataList $dataList, int $status = 200): JsonResponse
    {
        return response()->json(['data' => new DataListResource($dataList->fresh()->load('columns')->loadCount('rows'))], $status);
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }
    }
}
