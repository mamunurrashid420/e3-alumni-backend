<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReorderConstitutionPagesRequest;
use App\Http\Requests\Api\StoreConstitutionPageRequest;
use App\Http\Requests\Api\UpdateConstitutionPageRequest;
use App\Http\Requests\Api\UploadConstitutionImageRequest;
use App\Http\Resources\Api\ConstitutionPageResource;
use App\Models\ConstitutionPage;
use App\Services\ConstitutionHtmlSanitizer;
use App\Services\ConstitutionImageStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConstitutionPageController extends Controller
{
    /**
     * Constitution pages as a two-level tree (public: visible only; a super admin also gets hidden ones).
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ConstitutionPageResource::collection($this->tree((bool) $request->user()?->isSuperAdmin())),
        ]);
    }

    /**
     * Store a page or subpage at the end of its level (super admin only).
     */
    public function store(StoreConstitutionPageRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $data = $request->validated();
        $data['content'] = ConstitutionHtmlSanitizer::clean($data['content'] ?? null) ?? '';
        $data['sort_order'] = $this->nextSortOrder($data['parent_id'] ?? null);

        $page = ConstitutionPage::create($data);

        return (new ConstitutionPageResource($page->fresh()))->response()->setStatusCode(201);
    }

    /**
     * Update a page; moving it under another parent puts it last there (super admin only).
     */
    public function update(UpdateConstitutionPageRequest $request, ConstitutionPage $constitutionPage): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $data = $request->validated();

        if (array_key_exists('content', $data)) {
            $data['content'] = ConstitutionHtmlSanitizer::clean($data['content']) ?? '';
        }

        if (array_key_exists('parent_id', $data) && (int) $data['parent_id'] !== (int) $constitutionPage->parent_id) {
            $data['sort_order'] = $this->nextSortOrder($data['parent_id']);
        }

        $oldPaths = app(ConstitutionImageStore::class)->pathsIn($constitutionPage->content);

        $constitutionPage->update($data);

        $this->cleanUpImages($oldPaths);

        return response()->json([
            'data' => new ConstitutionPageResource($constitutionPage->fresh()),
        ]);
    }

    /**
     * Delete a page; its subpages go with it (super admin only).
     */
    public function destroy(Request $request, ConstitutionPage $constitutionPage): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $images = app(ConstitutionImageStore::class);
        $paths = $images->pathsIn($constitutionPage->content);

        foreach ($constitutionPage->children as $child) {
            $paths = array_merge($paths, $images->pathsIn($child->content));
        }

        $constitutionPage->delete();

        $this->cleanUpImages($paths);

        return response()->json(null, 204);
    }

    /**
     * Put the pages of one level in the given order (super admin only).
     */
    public function reorder(ReorderConstitutionPagesRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        DB::transaction(function () use ($request): void {
            foreach ($request->validated('ids') as $index => $id) {
                ConstitutionPage::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'data' => ConstitutionPageResource::collection($this->tree(true)),
        ]);
    }

    /**
     * Upload a photo for use inside page content (super admin only).
     */
    public function uploadImage(UploadConstitutionImageRequest $request, ConstitutionImageStore $images): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return response()->json(['data' => $images->store($request->file('image'))], 201);
    }

    /**
     * Remove photos left unused by a change; a failure is reported but never fails the request.
     *
     * @param  list<string>  $candidates
     */
    private function cleanUpImages(array $candidates): void
    {
        try {
            $images = app(ConstitutionImageStore::class);
            $images->deleteIfUnreferenced($candidates);
            $images->deleteStaleUnreferenced();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @return Collection<int, ConstitutionPage>
     */
    private function tree(bool $includeHidden): Collection
    {
        $query = ConstitutionPage::query()
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($includeHidden) {
            $query->with('children');
        } else {
            $query->where('is_hidden', false)
                ->with(['children' => fn (HasMany $children) => $children->where('is_hidden', false)]);
        }

        return $query->get();
    }

    private function nextSortOrder(?int $parentId): int
    {
        return (int) ConstitutionPage::query()
            ->when($parentId, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNull('parent_id'))
            ->max('sort_order') + 1;
    }
}
