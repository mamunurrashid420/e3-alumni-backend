<?php

namespace App\Http\Controllers\Api;

use App\Exports\ExecutiveCommitteeMembersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreExecutiveCommitteeMemberRequest;
use App\Http\Requests\Api\UpdateExecutiveCommitteeMemberRequest;
use App\Http\Resources\Api\ExecutiveCommitteeMemberResource;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin management of each term's executive committee.
 */
class ExecutiveCommitteeMemberController extends Controller
{
    private const PHOTO_DIR = 'about-us/executive-committee';

    private const SIGNATURE_DIR = 'about-us/executive-committee/signatures';

    /**
     * All entries of one term, in order (super admin only).
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $request->validate(['term' => ['required', 'integer', 'exists:committee_terms,id']]);

        $entries = ExecutiveCommitteeMember::query()
            ->where('committee_term_id', $request->integer('term'))
            ->with(['user.memberProfile', 'memberType'])
            ->ordered()
            ->get();

        return response()->json(['data' => ExecutiveCommitteeMemberResource::collection($entries)]);
    }

    /**
     * Add an entry to a term (super admin only).
     */
    public function store(StoreExecutiveCommitteeMemberRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $term = CommitteeTerm::findOrFail($request->integer('committee_term_id'));
        $data = $request->safe()->except(['photo', 'signature', 'served_from', 'served_to', 'sort_order']);
        $data['served_from'] = $request->servedFrom($term);
        $data['served_to'] = $request->servedTo($term);
        $data['sort_order'] = $request->filled('sort_order')
            ? $request->integer('sort_order')
            : ExecutiveCommitteeMember::nextSortOrder($term->id);

        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storeFile($request->file('photo'), self::PHOTO_DIR, 'photo');
        }
        if ($request->hasFile('signature')) {
            $data['signature'] = $this->storeFile($request->file('signature'), self::SIGNATURE_DIR, 'signature');
        }

        $entry = ExecutiveCommitteeMember::create($data);
        $entry->load(['user.memberProfile', 'memberType']);

        return (new ExecutiveCommitteeMemberResource($entry))->response()->setStatusCode(201);
    }

    /**
     * Show one entry (super admin only).
     */
    public function show(Request $request, ExecutiveCommitteeMember $executiveCommitteeMember): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $executiveCommitteeMember->load(['user.memberProfile', 'memberType']);

        return response()->json(['data' => new ExecutiveCommitteeMemberResource($executiveCommitteeMember)]);
    }

    /**
     * Update an entry (super admin only). Replaced or removed files are deleted; moving off a signing post
     * deletes the signature.
     */
    public function update(UpdateExecutiveCommitteeMemberRequest $request, ExecutiveCommitteeMember $executiveCommitteeMember): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $entry = $executiveCommitteeMember;
        $data = $request->safe()->except(['photo', 'signature', 'remove_photo', 'remove_signature']);
        $disk = Storage::disk('public');

        if ($request->hasFile('photo') || $request->boolean('remove_photo')) {
            if ($entry->photo) {
                $disk->delete($entry->photo);
            }
            $data['photo'] = $request->hasFile('photo')
                ? $this->storeFile($request->file('photo'), self::PHOTO_DIR, 'photo')
                : null;
        }

        $post = isset($data['member_type_id']) ? MemberType::findOrFail($data['member_type_id']) : $entry->memberType;
        if ($request->hasFile('signature') || $request->boolean('remove_signature') || ! $post->isSignatoryPost()) {
            if ($entry->signature) {
                $disk->delete($entry->signature);
            }
            $data['signature'] = $request->hasFile('signature')
                ? $this->storeFile($request->file('signature'), self::SIGNATURE_DIR, 'signature')
                : null;
        }

        $entry->update($data);
        $entry->refresh()->load(['user.memberProfile', 'memberType']);

        return response()->json(['data' => new ExecutiveCommitteeMemberResource($entry)]);
    }

    /**
     * Delete an entry and its files (super admin only).
     */
    public function destroy(Request $request, ExecutiveCommitteeMember $executiveCommitteeMember): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $files = array_values(array_filter([$executiveCommitteeMember->photo, $executiveCommitteeMember->signature]));
        $executiveCommitteeMember->delete();
        if ($files !== []) {
            Storage::disk('public')->delete($files);
        }

        return response()->json(null, 204);
    }

    /**
     * Download entries as an Excel file, optionally one term (super admin only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = ExecutiveCommitteeMember::query()
            ->with(['term', 'user.memberProfile', 'memberType'])
            ->when($request->filled('term'), fn ($q) => $q->where('committee_term_id', $request->integer('term')))
            ->orderBy('committee_term_id')
            ->ordered();

        return Excel::download(new ExecutiveCommitteeMembersExport($query), 'executive-committee-'.now()->format('Y-m-d').'.xlsx');
    }

    private function storeFile(UploadedFile $file, string $dir, string $prefix): string
    {
        return $file->storeAs($dir, $prefix.'_'.Str::random(20).'.'.$file->getClientOriginalExtension(), 'public');
    }
}
