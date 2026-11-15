<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\PublicMemberResource;
use App\Models\MemberProfile;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicMemberController extends Controller
{
    /**
     * Display a paginated listing of members (public).
     * Data is sourced from users and their member profiles only.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->where('role', UserRole::Member)
            ->whereNotNull('member_id')
            ->with(['secondaryMemberType', 'memberProfile']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($search).'%'])
                    ->orWhereRaw('LOWER(member_id) LIKE ?', ['%'.strtolower($search).'%']);
            });
        }

        if ($request->filled('primary_member_type')) {
            $query->where('primary_member_type', $request->primary_member_type);
        }

        if ($request->filled('batch_year')) {
            $query->inBatchYear($request->integer('batch_year'));
        }

        if ($request->boolean('has_secondary_type')) {
            $query->whereNotNull('secondary_member_type_id');
        }

        if ($request->filled('secondary_member_type_id')) {
            $query->where('secondary_member_type_id', $request->secondary_member_type_id);
        }

        $perPage = min(100, max(1, $request->integer('per_page', 12)));
        $members = $query->latest()->paginate($perPage);

        return PublicMemberResource::collection($members)->response();
    }

    /**
     * The batch years that listed members belong to, newest first (for the batch filter).
     */
    public function batchYears(): JsonResponse
    {
        $years = MemberProfile::query()
            ->whereHas('user', function (Builder $query) {
                $query->where('role', UserRole::Member)->whereNotNull('member_id');
            })
            ->whereRaw('COALESCE(ssc_year, jsc_year) IS NOT NULL')
            ->selectRaw('DISTINCT COALESCE(ssc_year, jsc_year) AS batch_year')
            ->orderByDesc('batch_year')
            ->pluck('batch_year')
            ->map(fn (mixed $year): int => (int) $year)
            ->all();

        return response()->json(['data' => $years]);
    }
}
