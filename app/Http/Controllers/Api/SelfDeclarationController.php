<?php

namespace App\Http\Controllers\Api;

use App\Enums\SelfDeclarationStatus;
use App\Exports\SelfDeclarationsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreSelfDeclarationRequest;
use App\Http\Resources\Api\CommitteeTermResource;
use App\Http\Resources\Api\SelfDeclarationResource;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\SelfDeclaration;
use App\Services\SelfDeclarationForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SelfDeclarationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = SelfDeclaration::query()->with(['user', 'secondaryMemberType', 'approvedBy', 'term']);

        $this->applyListFilters($query, $request);

        $perPage = min(10000, max(1, $request->integer('per_page', 15)));
        $selfDeclarations = $query->latest()->paginate($perPage);

        return SelfDeclarationResource::collection($selfDeclarations)->response();
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSelfDeclarationRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $term = CommitteeTerm::openForDeclarations();
        if (! $term) {
            return response()->json([
                'message' => 'Self-declarations for the next committee are not open yet.',
            ], 422);
        }

        $statuses = SelfDeclaration::where('user_id', $user->id)
            ->where('committee_term_id', $term->id)
            ->pluck('status');

        if ($statuses->contains(SelfDeclarationStatus::Pending)) {
            return response()->json([
                'message' => 'You already have a pending self-declaration.',
            ], 422);
        }

        if ($statuses->contains(SelfDeclarationStatus::Approved)) {
            return response()->json([
                'message' => 'Your self-declaration for this committee term is already approved.',
            ], 422);
        }

        $data = $request->validated();
        $data['user_id'] = $user->id;
        $data['committee_term_id'] = $term->id;
        $data['status'] = SelfDeclarationStatus::Pending;

        // Handle signature file upload
        if ($request->hasFile('signature_file')) {
            $file = $request->file('signature_file');
            $filename = 'signature_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $path = $file->storeAs('self-declarations', $filename, 'public');
            $data['signature_file'] = $path;
        }

        $selfDeclaration = SelfDeclaration::create($data);
        $selfDeclaration->load(['user', 'secondaryMemberType', 'term']);

        return (new SelfDeclarationResource($selfDeclaration))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * The term open for filing and the signed-in member's latest declaration in it.
     */
    public function mine(Request $request): JsonResponse
    {
        $term = CommitteeTerm::openForDeclarations();
        $declaration = $term
            ? SelfDeclaration::where('user_id', $request->user()->id)
                ->where('committee_term_id', $term->id)
                ->with(['secondaryMemberType', 'term'])
                ->latest('id')
                ->first()
            : null;

        return response()->json([
            'term' => $term ? new CommitteeTermResource($term) : null,
            'declaration' => $declaration ? new SelfDeclarationResource($declaration) : null,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, SelfDeclaration $selfDeclaration): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $selfDeclaration->load(['user', 'secondaryMemberType', 'approvedBy', 'term']);

        return (new SelfDeclarationResource($selfDeclaration))->response();
    }

    /**
     * Data for the printable self-declaration of the signed-in member's own declaration.
     */
    public function myForm(Request $request, SelfDeclaration $selfDeclaration): JsonResponse
    {
        if ($selfDeclaration->user_id !== $request->user()->id) {
            abort(404, 'Self-declaration not found.');
        }

        return response()->json(['data' => SelfDeclarationForm::from($selfDeclaration)]);
    }

    /**
     * Data for the printable self-declaration of any member's declaration. Super admin only.
     */
    public function form(Request $request, SelfDeclaration $selfDeclaration): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return response()->json(['data' => SelfDeclarationForm::from($selfDeclaration)]);
    }

    /**
     * Approve the self-declaration.
     */
    public function approve(Request $request, SelfDeclaration $selfDeclaration): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($selfDeclaration->status !== SelfDeclarationStatus::Pending) {
            return response()->json([
                'message' => 'Self-declaration is not pending approval.',
            ], 422);
        }

        $added = DB::transaction(function () use ($request, $selfDeclaration) {
            $selfDeclaration->update([
                'status' => SelfDeclarationStatus::Approved,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            return $this->addToCommittee($selfDeclaration);
        });

        $selfDeclaration->load(['user', 'secondaryMemberType', 'approvedBy', 'term']);

        return response()->json([
            'message' => $this->approvalMessage($selfDeclaration, $added),
            'self_declaration' => new SelfDeclarationResource($selfDeclaration),
            'added_to_committee' => $added,
        ]);
    }

    /**
     * Reject the self-declaration.
     */
    public function reject(Request $request, SelfDeclaration $selfDeclaration): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($selfDeclaration->status !== SelfDeclarationStatus::Pending) {
            return response()->json([
                'message' => 'Self-declaration is not pending approval.',
            ], 422);
        }

        $selfDeclaration->update([
            'status' => SelfDeclarationStatus::Rejected,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejected_reason' => $request->input('rejected_reason'),
        ]);

        $selfDeclaration->load(['user', 'secondaryMemberType', 'approvedBy', 'term']);

        return response()->json([
            'message' => 'Self-declaration rejected successfully.',
            'self_declaration' => new SelfDeclarationResource($selfDeclaration),
        ]);
    }

    /**
     * Download the list as an Excel file (super admin only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = SelfDeclaration::query()->with(['user', 'secondaryMemberType', 'approvedBy', 'term'])->latest();
        $this->applyListFilters($query, $request);

        return Excel::download(new SelfDeclarationsExport($query), 'self-declarations-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Filters shared by the list endpoint and its Excel export.
     *
     * @param  Builder<SelfDeclaration>  $query
     */
    private function applyListFilters(Builder $query, Request $request): void
    {
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('term')) {
            $query->where('committee_term_id', $request->integer('term'));
        }
    }

    /**
     * Add the declaring member to the declaration's term with the declared post, unless they already hold
     * that post there. Returns whether an entry was added.
     */
    private function addToCommittee(SelfDeclaration $selfDeclaration): bool
    {
        $term = $selfDeclaration->term;
        if (! $term) {
            return false;
        }

        $exists = ExecutiveCommitteeMember::query()
            ->where('committee_term_id', $term->id)
            ->where('user_id', $selfDeclaration->user_id)
            ->where('member_type_id', $selfDeclaration->secondary_member_type_id)
            ->exists();

        if ($exists) {
            return false;
        }

        ExecutiveCommitteeMember::create([
            'committee_term_id' => $term->id,
            'user_id' => $selfDeclaration->user_id,
            'member_type_id' => $selfDeclaration->secondary_member_type_id,
            'served_from' => $term->starts_on,
            'served_to' => $term->ends_on,
            'sort_order' => ExecutiveCommitteeMember::nextSortOrder($term->id),
        ]);

        return true;
    }

    /**
     * The approve response message: which term's committee the member joined, or that they were already on it.
     */
    private function approvalMessage(SelfDeclaration $selfDeclaration, bool $added): string
    {
        if (! $selfDeclaration->term) {
            return 'Self-declaration approved.';
        }

        $name = $selfDeclaration->user?->name;
        $term = $selfDeclaration->term->label;
        $post = $selfDeclaration->secondaryMemberType?->name;

        return $added
            ? "Self-declaration approved. {$name} was added to the {$term} executive committee as {$post}."
            : "Self-declaration approved. {$name} is already on the {$term} executive committee as {$post}.";
    }
}
