<?php

namespace App\Http\Controllers\Api;

use App\Enums\ScholarshipApplicationStatus;
use App\Exports\ScholarshipsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreScholarshipRequest;
use App\Http\Requests\Api\UpdateScholarshipRequest;
use App\Http\Resources\Api\ScholarshipResource;
use App\Models\Scholarship;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScholarshipController extends Controller
{
    private const CONVENER_SIGNATURE_DIR = 'scholarships/convener-signatures';

    /**
     * Display a listing. Public: active only. Super admin: all (optional filter).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Scholarship::query()->orderBy('sort_order')->orderBy('id');

        if ($request->user()?->isSuperAdmin()) {
            $this->applyListFilters($query, $request);
            $scholarships = $query->get();
        } else {
            $query->where('is_active', true);
            $scholarships = $query->get();
        }

        return response()->json([
            'data' => ScholarshipResource::collection($scholarships),
        ]);
    }

    /**
     * Store a newly created resource (super_admin only).
     */
    public function store(StoreScholarshipRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->safe()->except(['convener_signature']);
        if ($request->hasFile('convener_signature')) {
            $data['convener_signature'] = $this->storeConvenerSignature($request->file('convener_signature'));
        }

        $scholarship = Scholarship::create($data);

        return (new ScholarshipResource($scholarship))->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource (super_admin only).
     */
    public function show(Request $request, Scholarship $scholarship): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        return response()->json([
            'data' => new ScholarshipResource($scholarship),
        ]);
    }

    /**
     * Update the specified resource (super_admin only).
     */
    public function update(UpdateScholarshipRequest $request, Scholarship $scholarship): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->safe()->except(['convener_signature', 'remove_convener_signature']);
        $oldSignature = null;
        if ($request->hasFile('convener_signature') || $request->boolean('remove_convener_signature')) {
            $oldSignature = $scholarship->convener_signature;
            $data['convener_signature'] = $request->hasFile('convener_signature')
                ? $this->storeConvenerSignature($request->file('convener_signature'))
                : null;
        }

        $scholarship->update($data);

        if ($oldSignature) {
            Storage::disk('public')->delete($oldSignature);
        }

        return response()->json([
            'data' => new ScholarshipResource($scholarship->fresh()),
        ]);
    }

    /**
     * Remove the specified resource (super_admin only).
     */
    public function destroy(Request $request, Scholarship $scholarship): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        // Approved applications hold issued roll numbers, certificate serials and public holders;
        // deleting them would erase that history and let those numbers be handed out again.
        if ($scholarship->scholarshipApplications()->where('status', ScholarshipApplicationStatus::Approved)->exists()) {
            return response()->json([
                'message' => 'This scholarship has approved applications, so it cannot be deleted. Make it inactive instead.',
            ], 422);
        }

        $scholarship->delete();

        if ($scholarship->convener_signature) {
            Storage::disk('public')->delete($scholarship->convener_signature);
        }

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

        $query = Scholarship::query()->orderBy('sort_order')->orderBy('id');
        $this->applyListFilters($query, $request);

        return Excel::download(new ScholarshipsExport($query), 'scholarships-'.now()->format('Y-m-d').'.xlsx');
    }

    private function storeConvenerSignature(UploadedFile $file): string
    {
        return $file->storeAs(self::CONVENER_SIGNATURE_DIR, Str::random(40).'.'.$file->extension(), 'public');
    }

    /**
     * Filters shared by the list endpoint and its Excel export.
     *
     * @param  Builder<Scholarship>  $query
     */
    private function applyListFilters(Builder $query, Request $request): void
    {
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
    }
}
