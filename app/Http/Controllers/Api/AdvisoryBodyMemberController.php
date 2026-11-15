<?php

namespace App\Http\Controllers\Api;

use App\Exports\AdvisoryBodyMembersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAdvisoryBodyMemberRequest;
use App\Http\Requests\Api\UpdateAdvisoryBodyMemberRequest;
use App\Http\Resources\Api\AdvisoryBodyMemberResource;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Models\AdvisoryBodyMember;
use App\Models\CommitteeTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdvisoryBodyMemberController extends Controller
{
    /**
     * The advisory body of one term (public). No term means the current one; a super admin may also open
     * upcoming terms.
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

        $members = AdvisoryBodyMember::query()
            ->where('committee_term_id', $term->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'term' => new CommitteeTermResource($term),
            'data' => AdvisoryBodyMemberResource::collection($members),
        ]);
    }

    /**
     * Store a newly created resource (super_admin only).
     */
    public function store(StoreAdvisoryBodyMemberRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->validated();
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $filename = 'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['photo'] = $file->storeAs('about-us/advisory-body', $filename, 'public');
        }
        $member = AdvisoryBodyMember::create($data);

        return (new AdvisoryBodyMemberResource($member))->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource (super_admin only).
     */
    public function show(AdvisoryBodyMember $advisoryBodyMember): JsonResponse
    {
        if (! request()->user() || ! request()->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        return response()->json([
            'data' => new AdvisoryBodyMemberResource($advisoryBodyMember),
        ]);
    }

    /**
     * Update the specified resource (super_admin only).
     */
    public function update(UpdateAdvisoryBodyMemberRequest $request, AdvisoryBodyMember $advisoryBodyMember): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->validated();
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            if ($advisoryBodyMember->photo) {
                Storage::disk('public')->delete($advisoryBodyMember->photo);
            }
            $file = $request->file('photo');
            $filename = 'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['photo'] = $file->storeAs('about-us/advisory-body', $filename, 'public');
        }
        $advisoryBodyMember->update($data);

        return response()->json([
            'data' => new AdvisoryBodyMemberResource($advisoryBodyMember->fresh()),
        ]);
    }

    /**
     * Remove the specified resource (super_admin only).
     */
    public function destroy(AdvisoryBodyMember $advisoryBodyMember): JsonResponse
    {
        if (! request()->user() || ! request()->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        if ($advisoryBodyMember->photo) {
            Storage::disk('public')->delete($advisoryBodyMember->photo);
        }
        $advisoryBodyMember->delete();

        return response()->json(null, 204);
    }

    /**
     * Download the list as an Excel file (super admin only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = AdvisoryBodyMember::query()
            ->with('term')
            ->when($request->filled('term'), fn ($q) => $q->where('committee_term_id', $request->integer('term')))
            ->orderBy('committee_term_id')
            ->orderBy('sort_order');

        return Excel::download(new AdvisoryBodyMembersExport($query), 'advisory-body-'.now()->format('Y-m-d').'.xlsx');
    }
}
