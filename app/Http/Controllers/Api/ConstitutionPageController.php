<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreConstitutionPageRequest;
use App\Http\Requests\Api\UpdateConstitutionPageRequest;
use App\Http\Resources\Api\ConstitutionPageResource;
use App\Models\ConstitutionPage;
use App\Services\ConstitutionHtmlSanitizer;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConstitutionPageController extends Controller
{
    /**
     * Constitution pages as a two-level tree (public: visible only; a super admin also gets hidden ones).
     */
    public function index(Request $request): JsonResponse
    {
        $query = ConstitutionPage::query()
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($request->user()?->isSuperAdmin()) {
            $query->with('children');
        } else {
            $query->where('is_hidden', false)
                ->with(['children' => fn (HasMany $children) => $children->where('is_hidden', false)]);
        }

        return response()->json([
            'data' => ConstitutionPageResource::collection($query->get()),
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

        $constitutionPage->update($data);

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

        $constitutionPage->delete();

        return response()->json(null, 204);
    }

    private function nextSortOrder(?int $parentId): int
    {
        return (int) ConstitutionPage::query()
            ->when($parentId, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNull('parent_id'))
            ->max('sort_order') + 1;
    }
}
