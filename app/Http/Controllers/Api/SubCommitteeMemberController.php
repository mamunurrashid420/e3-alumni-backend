<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubCommittee;
use App\Exports\SubCommitteeMembersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IndexSubCommitteeMembersRequest;
use App\Http\Requests\Api\ReorderSubCommitteeMembersRequest;
use App\Http\Requests\Api\StoreSubCommitteeMemberRequest;
use App\Http\Requests\Api\UpdateSubCommitteeMemberRequest;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Http\Resources\Api\SubCommitteeMemberResource;
use App\Models\CommitteeTerm;
use App\Models\SubCommitteeMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
     * Add a member to one committee of one term, at the end of its list (super admin only).
     */
    public function store(StoreSubCommitteeMemberRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }
        $data['sort_order'] = (int) SubCommitteeMember::query()
            ->where('committee_term_id', $data['committee_term_id'])
            ->where('committee', $data['committee'])
            ->max('sort_order') + 1;

        $member = SubCommitteeMember::create($data);

        return (new SubCommitteeMemberResource($member))->response()->setStatusCode(201);
    }

    /**
     * Update a member's details; the row stays in its committee and term (super admin only).
     */
    public function update(UpdateSubCommitteeMemberRequest $request, SubCommitteeMember $subCommitteeMember): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }
        $oldPhoto = $subCommitteeMember->photo;
        $subCommitteeMember->update($data);

        if (isset($data['photo']) && $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return response()->json(['data' => new SubCommitteeMemberResource($subCommitteeMember->fresh())]);
    }

    /**
     * Remove a member and their photo (super admin only).
     */
    public function destroy(Request $request, SubCommitteeMember $subCommitteeMember): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $photo = $subCommitteeMember->photo;
        $subCommitteeMember->delete();
        if ($photo) {
            Storage::disk('public')->delete($photo);
        }

        return response()->json(null, 204);
    }

    /**
     * Set the order of one committee of one term from the full list of its ids (super admin only).
     */
    public function reorder(ReorderSubCommitteeMembersRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        DB::transaction(function () use ($request): void {
            foreach ($request->validated('ids') as $index => $id) {
                SubCommitteeMember::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });

        $members = $this->filteredQuery(
            SubCommittee::from($request->validated('committee')),
            $request->integer('committee_term_id'),
            null,
        )->get();

        return response()->json(['data' => SubCommitteeMemberResource::collection($members)]);
    }

    /**
     * Download the shown committee and term as an Excel file; without a committee, every committee (super admin
     * only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $filters = $request->validate([
            'committee' => ['nullable', Rule::enum(SubCommittee::class)],
            'term' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = $this->filteredQuery(
            isset($filters['committee']) ? SubCommittee::from($filters['committee']) : null,
            isset($filters['term']) ? (int) $filters['term'] : null,
            $filters['search'] ?? null,
        )
            ->reorder()
            ->with('term')
            ->orderBy('committee_term_id')
            ->orderBy('committee')
            ->orderBy('sort_order')
            ->orderBy('id');

        return Excel::download(new SubCommitteeMembersExport($query), 'sub-committees-'.now()->format('Y-m-d').'.xlsx');
    }

    private function storePhoto(UploadedFile $file): string
    {
        $filename = 'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension();

        return $file->storeAs('committees/sub-committees', $filename, 'public');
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
