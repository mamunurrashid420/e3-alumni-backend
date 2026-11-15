<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Http\Resources\Api\ExecutiveCommitteeMemberResource;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicExecutiveCommitteeController extends Controller
{
    /**
     * The executive committee of one term (public). No term means the current one.
     */
    public function index(Request $request): JsonResponse
    {
        $term = CommitteeTerm::forRoster(
            $request->filled('term') ? $request->integer('term') : null,
            (bool) $request->user()?->isSuperAdmin(),
        );

        if (! $term) {
            return response()->json(['term' => null, 'data' => []]);
        }

        $query = ExecutiveCommitteeMember::query()
            ->where('committee_term_id', $term->id)
            ->with(['user.memberProfile', 'memberType'])
            ->ordered();
        $term->applyRosterFilter($query);

        return response()->json([
            'term' => new CommitteeTermResource($term),
            'data' => ExecutiveCommitteeMemberResource::collection($query->get()),
        ]);
    }
}
