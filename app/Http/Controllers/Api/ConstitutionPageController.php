<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ConstitutionPageResource;
use App\Models\ConstitutionPage;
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
}
