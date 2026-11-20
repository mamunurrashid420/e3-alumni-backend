<?php

namespace App\Http\Controllers\Api;

use App\Enums\DataListColumnType;
use App\Exports\DataListRowsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveDataListRowRequest;
use App\Models\DataList;
use App\Models\DataListColumn;
use App\Models\DataListRow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rows of an admin-built list (super admin only). Row order is the list's serial number.
 */
class DataListRowController extends Controller
{
    /**
     * One page of rows in order, optionally matching a search across every non-photo column.
     */
    public function index(Request $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,200'],
        ]);

        $query = $this->filteredQuery($dataList, $filters['search'] ?? null);
        $perPage = (int) ($filters['per_page'] ?? 50);
        $lastPage = max(1, (int) ceil((clone $query)->count() / $perPage));
        // A page past the end (e.g. after deleting the last row on it) shows the last page instead.
        $page = $query->paginate($perPage, ['*'], 'page', min((int) ($filters['page'] ?? 1), $lastPage));
        $photoKeys = $this->photoKeys($dataList->columns);

        return response()->json([
            'data' => collect($page->items())->map(fn (DataListRow $row): array => $this->present($row, $photoKeys))->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem() ?? 0,
                'to' => $page->lastItem() ?? 0,
            ],
        ]);
    }

    /**
     * Add a row at the end of the list.
     */
    public function store(SaveDataListRowRequest $request, DataList $dataList): JsonResponse
    {
        $this->authorizeAdmin($request);

        $row = new DataListRow([
            'data_list_id' => $dataList->id,
            'values' => [],
            'sort_order' => (int) $dataList->rows()->max('sort_order') + 1,
        ]);
        $this->fill($request, $dataList, $row);

        return response()->json(['data' => $this->present($row, $this->photoKeys($dataList->columns))], 201);
    }

    /**
     * Replace a row's values with the submitted ones (photos are kept unless replaced or removed).
     */
    public function update(SaveDataListRowRequest $request, DataList $dataList, DataListRow $row): JsonResponse
    {
        $this->authorizeAdmin($request);

        $this->fill($request, $dataList, $row);

        return response()->json(['data' => $this->present($row, $this->photoKeys($dataList->columns))]);
    }

    /**
     * Delete a row and its photo files.
     */
    public function destroy(Request $request, DataList $dataList, DataListRow $row): JsonResponse
    {
        $this->authorizeAdmin($request);

        $files = $this->photoKeys($dataList->columns)
            ->map(fn (string $key): mixed => ($row->values ?? [])[$key] ?? null)
            ->filter()
            ->values()
            ->all();
        $row->delete();
        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }

        return response()->json(null, 204);
    }

    /**
     * Move a row one place up or down (swaps it with its neighbour), so long lists can be ordered page by page.
     */
    public function move(Request $request, DataList $dataList, DataListRow $row): JsonResponse
    {
        $this->authorizeAdmin($request);
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        DB::transaction(function () use ($dataList, $row, $direction): void {
            $ids = $dataList->rows()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $index = array_search($row->id, $ids, true);
            $target = $direction === 'up' ? $index - 1 : $index + 1;
            if ($index === false || ! isset($ids[$target])) {
                return;
            }
            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
            foreach ($ids as $position => $id) {
                DataListRow::query()->whereKey($id)->where('sort_order', '!=', $position + 1)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(null, 204);
    }

    /**
     * Download the shown rows (search applied, every page) with every column.
     */
    public function export(Request $request, DataList $dataList): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        return Excel::download(
            new DataListRowsExport($this->filteredQuery($dataList, $search), $dataList->columns),
            $dataList->slug.'-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    /**
     * Copy the validated values onto the row, store new photos, then delete replaced or removed photo files once
     * the row is saved.
     */
    private function fill(SaveDataListRowRequest $request, DataList $dataList, DataListRow $row): void
    {
        $columns = $dataList->columns;
        $values = $row->values ?? [];
        $removing = (array) $request->input('remove_photos', []);
        $oldFiles = [];

        foreach ($columns as $column) {
            /** @var DataListColumn $column */
            $key = $column->key;
            if ($column->type === DataListColumnType::Photo) {
                $file = $request->file("values.{$key}");
                if ($file) {
                    $oldFiles[] = $values[$key] ?? null;
                    $values[$key] = $file->storeAs(
                        "data-lists/{$dataList->slug}",
                        'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension(),
                        'public',
                    );
                } elseif (in_array($key, $removing, true)) {
                    $oldFiles[] = $values[$key] ?? null;
                    unset($values[$key]);
                }

                continue;
            }

            if (! array_key_exists($key, (array) $request->input('values', []))) {
                // Not on the admin's form (e.g. a column added since the page was opened): keep the stored value.
                continue;
            }
            $value = $request->input("values.{$key}");
            if ($value === null || $value === '') {
                unset($values[$key]);
            } else {
                $values[$key] = $column->type === DataListColumnType::Number ? $value + 0 : trim((string) $value);
            }
        }

        $row->values = $values;
        $row->refreshSearchText($columns);
        $row->save();

        $oldFiles = array_values(array_filter($oldFiles));
        if ($oldFiles !== []) {
            Storage::disk('public')->delete($oldFiles);
        }
    }

    /**
     * @param  Collection<int, string>  $photoKeys
     * @return array<string, mixed>
     */
    private function present(DataListRow $row, Collection $photoKeys): array
    {
        $values = $row->values ?? [];
        foreach ($photoKeys as $key) {
            if (! empty($values[$key])) {
                $values[$key] = Storage::disk('public')->url($values[$key]);
            }
        }

        return [
            'id' => $row->id,
            'values' => (object) $values,
            'sort_order' => $row->sort_order,
        ];
    }

    /**
     * @param  Collection<int, DataListColumn>  $columns
     * @return Collection<int, string>
     */
    private function photoKeys(Collection $columns): Collection
    {
        return $columns
            ->filter(fn (DataListColumn $column): bool => $column->type === DataListColumnType::Photo)
            ->pluck('key')
            ->values();
    }

    /**
     * @return Builder<DataListRow>
     */
    private function filteredQuery(DataList $dataList, ?string $search): Builder
    {
        $search = mb_strtolower(trim((string) $search));

        return DataListRow::query()
            ->where('data_list_id', $dataList->id)
            ->when($search !== '', fn (Builder $q) => $q->where('search_text', 'like', '%'.addcslashes($search, '%_'.chr(92)).'%'))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }
    }
}
