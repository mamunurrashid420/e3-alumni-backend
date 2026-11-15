<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCommitteeTermRequest;
use App\Http\Requests\Api\UpdateCommitteeTermRequest;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CommitteeTermController extends Controller
{
    /**
     * List terms, newest first. The public sees started terms only; a super admin sees all.
     */
    public function index(Request $request): JsonResponse
    {
        $terms = CommitteeTerm::query()
            ->when(! $request->user()?->isSuperAdmin(), fn ($q) => $q->started())
            ->orderByDesc('starts_on')
            ->get();

        return response()->json(['data' => CommitteeTermResource::collection($terms)]);
    }

    /**
     * Create a term (super admin only).
     */
    public function store(StoreCommitteeTermRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $term = CommitteeTerm::create($request->safe()->only(['label', 'starts_on', 'ends_on']));

        return (new CommitteeTermResource($term))->response()->setStatusCode(201);
    }

    /**
     * Update a term (super admin only). Entries that ran the full term follow its new dates; the rest are
     * kept inside them.
     */
    public function update(UpdateCommitteeTermRequest $request, CommitteeTerm $committeeTerm): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $oldStart = $committeeTerm->starts_on->toDateString();
        $oldEnd = $committeeTerm->ends_on->toDateString();
        [$newStart, $newEnd] = $request->resultingDates($committeeTerm);

        DB::transaction(function () use ($request, $committeeTerm, $oldStart, $oldEnd, $newStart, $newEnd) {
            $committeeTerm->update(array_merge(
                $request->safe()->only(['label']),
                ['starts_on' => $newStart, 'ends_on' => $newEnd],
            ));

            if ($oldStart === $newStart && $oldEnd === $newEnd) {
                return;
            }

            $committeeTerm->executiveMembers()->get()->each(function (ExecutiveCommitteeMember $entry) use ($oldStart, $oldEnd, $newStart, $newEnd) {
                $from = $entry->served_from->toDateString() === $oldStart ? $newStart : $entry->served_from->toDateString();
                $to = $entry->served_to->toDateString() === $oldEnd ? $newEnd : $entry->served_to->toDateString();

                $from = min(max($from, $newStart), $newEnd);
                $to = min(max($to, $newStart), $newEnd);
                $to = max($from, $to);

                $entry->update(['served_from' => $from, 'served_to' => $to]);
            });
        });

        return response()->json(['data' => new CommitteeTermResource($committeeTerm->fresh())]);
    }

    /**
     * Delete a term with its committee entries and their files (super admin only). A term holding
     * self-declarations can't be deleted, so declarations are never lost.
     */
    public function destroy(Request $request, CommitteeTerm $committeeTerm): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        if ($committeeTerm->selfDeclarations()->exists()) {
            return response()->json(['message' => "This term has self-declarations and can't be deleted."], 422);
        }

        $files = $committeeTerm->executiveMembers()->get(['photo', 'signature'])
            ->flatMap(fn (ExecutiveCommitteeMember $entry) => [$entry->photo, $entry->signature])
            ->merge($committeeTerm->advisoryMembers()->pluck('photo'))
            ->filter()
            ->values()
            ->all();

        $committeeTerm->delete();

        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }

        return response()->json(null, 204);
    }
}
