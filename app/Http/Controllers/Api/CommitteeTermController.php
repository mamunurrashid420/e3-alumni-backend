<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCommitteeTermRequest;
use App\Http\Requests\Api\UpdateCommitteeTermRequest;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Models\AdvisoryBodyMember;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\SubCommitteeMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

        $term = DB::transaction(function () use ($request) {
            $term = CommitteeTerm::create($request->safe()->only(['label', 'starts_on', 'ends_on']));

            if ($request->filled('copy_from_term_id')) {
                $this->copyCommittees(
                    CommitteeTerm::findOrFail($request->integer('copy_from_term_id')),
                    $term,
                    $request->boolean('copy_executive'),
                    $request->boolean('copy_advisory'),
                    $request->boolean('copy_sub_committees'),
                );
            }

            return $term;
        });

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
            ->merge($committeeTerm->subCommitteeMembers()->pluck('photo'))
            ->filter()
            ->values()
            ->all();

        $committeeTerm->delete();

        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }

        return response()->json(null, 204);
    }

    /**
     * Copy a term's committees into a new term. Only executive entries still serving at the end of the source
     * term are copied (so a replaced person and their replacement aren't both carried over), with the new
     * term's dates. Every photo and signature file is duplicated so the two terms never share a file.
     */
    private function copyCommittees(CommitteeTerm $from, CommitteeTerm $to, bool $executive, bool $advisory, bool $subCommittees): void
    {
        if ($subCommittees) {
            $from->subCommitteeMembers()->get()->each(function (SubCommitteeMember $member) use ($to) {
                $copy = $member->replicate(['committee_term_id', 'photo']);
                $copy->committee_term_id = $to->id;
                $copy->photo = $this->duplicateFile($member->photo, 'photo');
                $copy->save();
            });
        }

        if ($executive) {
            $from->executiveMembers()
                ->whereDate('served_to', '>=', $from->ends_on->toDateString())
                ->get()
                ->each(function (ExecutiveCommitteeMember $entry) use ($to) {
                    $copy = $entry->replicate(['committee_term_id', 'served_from', 'served_to', 'photo', 'signature']);
                    $copy->committee_term_id = $to->id;
                    $copy->served_from = $to->starts_on;
                    $copy->served_to = $to->ends_on;
                    $copy->photo = $this->duplicateFile($entry->photo, 'photo');
                    $copy->signature = $this->duplicateFile($entry->signature, 'signature');
                    $copy->save();
                });
        }

        if ($advisory) {
            $from->advisoryMembers()->get()->each(function (AdvisoryBodyMember $member) use ($to) {
                $copy = $member->replicate(['committee_term_id', 'photo']);
                $copy->committee_term_id = $to->id;
                $copy->photo = $this->duplicateFile($member->photo, 'photo');
                $copy->save();
            });
        }
    }

    /**
     * Copy a stored file under a new random name in the same folder. A missing file copies as null.
     */
    private function duplicateFile(?string $path, string $prefix): ?string
    {
        $disk = Storage::disk('public');
        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $newPath = dirname($path).'/'.$prefix.'_'.Str::random(20).($extension !== '' ? '.'.$extension : '');
        $disk->copy($path, $newPath);

        return $newPath;
    }
}
