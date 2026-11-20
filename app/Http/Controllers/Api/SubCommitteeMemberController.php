<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubCommittee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IndexSubCommitteeMembersRequest;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Http\Resources\Api\SubCommitteeMemberResource;
use App\Models\CommitteeTerm;
use App\Models\SubCommitteeMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class SubCommitteeMemberController extends Controller
{
    /**
     * One committee of one term (public). No term means the current one; a super admin may also open upcoming
     * terms. Remarks are included for super admins only.
     */
    public function index(IndexSubCommitteeMembersRequest $request): JsonResponse
    {
        $term = CommitteeTerm::forRoster(
            $request->filled('term') ? $request->integer('term') : null,
            (bool) $request->user()?->isSuperAdmin(),
        );

        if (! $term) {
            return response()->json(['term' => null, 'data' => []]);
        }

        $members = $this->filteredQuery(
            SubCommittee::from($request->validated('committee')),
            $term->id,
            $request->validated('search'),
        )->get();

        return response()->json([
            'term' => new CommitteeTermResource($term),
            'data' => SubCommitteeMemberResource::collection($members),
        ]);
    }

    /**
     * Rows of a committee (all committees when null) and term (all terms when null), matching the search text
     * against name, mobile, village and designation, in display order.
     *
     * @return Builder<SubCommitteeMember>
     */
    private function filteredQuery(?SubCommittee $committee, ?int $termId, ?string $search): Builder
    {
        $search = $search !== null ? trim($search) : '';

        return SubCommitteeMember::query()
            ->when($committee !== null, fn (Builder $q) => $q->where('committee', $committee->value))
            ->when($termId !== null, fn (Builder $q) => $q->where('committee_term_id', $termId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.mb_strtolower($search).'%';
                $q->where(function (Builder $q) use ($like): void {
                    foreach (['name', 'mobile_number', 'village', 'designation'] as $column) {
                        $q->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                    }
                });
            })
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
