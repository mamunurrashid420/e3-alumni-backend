<?php

namespace App\Http\Controllers\Api;

use App\Enums\MessageDeliveryStatus;
use App\Enums\ScholarshipApplicationStatus;
use App\Exports\ScholarshipApplicationsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MarkScholarshipWinnerRequest;
use App\Http\Requests\Api\StoreScholarshipApplicationRequest;
use App\Http\Resources\Api\ScholarshipApplicationResource;
use App\Models\ScholarshipApplication;
use App\Services\AdmitCard;
use App\Services\AdmitCardSms;
use App\Services\CertificateSignatories;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScholarshipApplicationController extends Controller
{
    /**
     * Store a newly created resource (public; user_id set if authenticated).
     */
    public function store(StoreScholarshipApplicationRequest $request): JsonResponse
    {
        $data = $request->validated();

        if ($request->user()) {
            $data['user_id'] = $request->user()->id;
        }

        if ($request->hasFile('academic_proof_file')) {
            $file = $request->file('academic_proof_file');
            $filename = 'academic_proof_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['academic_proof_file'] = $file->storeAs('scholarship-applications', $filename, 'public');
        }

        if ($request->hasFile('other_document_file')) {
            $file = $request->file('other_document_file');
            $filename = 'other_doc_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['other_document_file'] = $file->storeAs('scholarship-applications', $filename, 'public');
        }

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $filename = 'photo_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['photo'] = $file->storeAs('scholarship-applications', $filename, 'public');
        }

        if ($request->hasFile('applicant_signature')) {
            $file = $request->file('applicant_signature');
            $filename = 'signature_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['applicant_signature'] = $file->storeAs('scholarship-applications', $filename, 'public');
        }

        $application = ScholarshipApplication::create($data);

        $application->load('scholarship');

        return (new ScholarshipApplicationResource($application))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display a listing of scholarship applications (super_admin only).
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = ScholarshipApplication::query()->with('scholarship');

        $this->applyListFilters($query, $request);

        $perPage = min(10000, max(1, $request->integer('per_page', 15)));
        $applications = $query->latest()->paginate($perPage);

        return ScholarshipApplicationResource::collection($applications)->response();
    }

    /**
     * Display the specified resource (super_admin only).
     */
    public function show(Request $request, ScholarshipApplication $scholarshipApplication): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $scholarshipApplication->load('scholarship');

        return (new ScholarshipApplicationResource($scholarshipApplication))->response();
    }

    /**
     * Approve the scholarship application (super_admin only).
     *
     * Exam applicants are then texted their admit card link; a failed SMS never undoes the approval.
     */
    public function approve(Request $request, ScholarshipApplication $scholarshipApplication, AdmitCardSms $admitCardSms): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($scholarshipApplication->status !== ScholarshipApplicationStatus::Pending) {
            return response()->json([
                'message' => 'Application is not pending approval.',
            ], 422);
        }

        DB::transaction(function () use ($request, $scholarshipApplication): void {
            $scholarshipApplication->update([
                'status' => ScholarshipApplicationStatus::Approved,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            $scholarshipApplication->assignNextRollNumber();
        });

        $scholarshipApplication->load('scholarship');
        $smsStatus = $admitCardSms->send($scholarshipApplication);

        return response()->json([
            'message' => 'Application approved successfully.',
            'sms_status' => $smsStatus->value,
            'data' => new ScholarshipApplicationResource($scholarshipApplication),
        ]);
    }

    /**
     * Text the applicant their admit card link again (super_admin only).
     */
    public function sendAdmitCardSms(Request $request, ScholarshipApplication $scholarshipApplication, AdmitCardSms $admitCardSms): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if (! $scholarshipApplication->hasAdmitCard()) {
            return $this->noAdmitCardResponse();
        }

        $smsStatus = $admitCardSms->send($scholarshipApplication);

        return response()->json([
            'message' => $smsStatus === MessageDeliveryStatus::Sent
                ? 'Admit card SMS sent.'
                : 'The admit card SMS could not be sent.',
            'sms_status' => $smsStatus->value,
            'data' => new ScholarshipApplicationResource($scholarshipApplication),
        ]);
    }

    /**
     * The data printed on an applicant's admit card (super_admin only).
     */
    public function admitCard(Request $request, ScholarshipApplication $scholarshipApplication, AdmitCard $admitCard): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if (! $scholarshipApplication->hasAdmitCard()) {
            return $this->noAdmitCardResponse();
        }

        return response()->json(['data' => $admitCard->forApplication($scholarshipApplication)]);
    }

    /**
     * The same card for the applicant, opened with the private link from their SMS (public).
     */
    public function publicAdmitCard(string $token, AdmitCard $admitCard): JsonResponse
    {
        $application = ScholarshipApplication::query()
            ->with('scholarship')
            ->where('admit_card_token', $token)
            ->first();

        if (! $application?->hasAdmitCard()) {
            abort(404, 'Admit card not found.');
        }

        return response()->json(['data' => $admitCard->forApplication($application)]);
    }

    private function noAdmitCardResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Only approved exam applications with a roll number have an admit card.',
        ], 422);
    }

    /**
     * Mark an approved exam application as a scholarship winner, or change its grade (super_admin only).
     */
    public function markWinner(MarkScholarshipWinnerRequest $request, ScholarshipApplication $scholarshipApplication): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $scholarshipApplication->load('scholarship');

        if (
            $scholarshipApplication->status !== ScholarshipApplicationStatus::Approved
            || $scholarshipApplication->roll_number === null
            || ! $scholarshipApplication->scholarship?->has_admit_card
        ) {
            return response()->json([
                'message' => 'Only approved exam applications with a roll number can be marked as winners.',
            ], 422);
        }

        DB::transaction(function () use ($request, $scholarshipApplication): void {
            $scholarshipApplication->scholarship_grade = $request->validated('scholarship_grade');
            $scholarshipApplication->save();
            $scholarshipApplication->assignCertificateSerialIfMissing();
        });

        return response()->json([
            'message' => 'Winner saved.',
            'data' => new ScholarshipApplicationResource($scholarshipApplication),
        ]);
    }

    /**
     * The signatures printed on a winner's certificate (super_admin only).
     */
    public function certificateSignatories(Request $request, ScholarshipApplication $scholarshipApplication, CertificateSignatories $signatories): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if (! $scholarshipApplication->scholarship || $scholarshipApplication->scholarship_grade === null) {
            return response()->json(['message' => 'Mark this application as a winner first.'], 422);
        }

        return response()->json(['data' => $signatories->forScholarshipCertificate($scholarshipApplication)]);
    }

    /**
     * Remove the winner mark; the certificate serial is kept for reuse (super_admin only).
     */
    public function unmarkWinner(Request $request, ScholarshipApplication $scholarshipApplication): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $scholarshipApplication->scholarship_grade = null;
        $scholarshipApplication->save();
        $scholarshipApplication->load('scholarship');

        return response()->json([
            'message' => 'Winner removed.',
            'data' => new ScholarshipApplicationResource($scholarshipApplication),
        ]);
    }

    /**
     * Distinct grades already used, for suggestions when marking winners (super_admin only).
     */
    public function grades(Request $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $grades = ScholarshipApplication::query()
            ->whereNotNull('scholarship_grade')
            ->distinct()
            ->orderBy('scholarship_grade')
            ->pluck('scholarship_grade');

        return response()->json(['data' => $grades]);
    }

    /**
     * Stream the applicant's photo (super_admin only).
     *
     * Served through the API so the admin app can draw it into an admit card PDF without
     * cross-origin restrictions on the public storage URL.
     */
    public function photo(Request $request, ScholarshipApplication $scholarshipApplication): StreamedResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $path = $scholarshipApplication->photo;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            abort(404, 'Photo not found.');
        }

        return Storage::disk('public')->response($path);
    }

    /**
     * Reject the scholarship application (super_admin only).
     */
    public function reject(Request $request, ScholarshipApplication $scholarshipApplication): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($scholarshipApplication->status !== ScholarshipApplicationStatus::Pending) {
            return response()->json([
                'message' => 'Application is not pending approval.',
            ], 422);
        }

        $rejectedReason = $request->input('rejected_reason');

        $scholarshipApplication->update([
            'status' => ScholarshipApplicationStatus::Rejected,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejected_reason' => $rejectedReason,
        ]);

        $scholarshipApplication->load('scholarship');

        return response()->json([
            'message' => 'Application rejected successfully.',
            'data' => new ScholarshipApplicationResource($scholarshipApplication),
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

        $query = ScholarshipApplication::query()->with(['scholarship', 'approvedBy'])->latest();
        $this->applyListFilters($query, $request);

        return Excel::download(new ScholarshipApplicationsExport($query), 'scholarship-applications-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Filters shared by the list endpoint and its Excel export.
     *
     * @param  Builder<ScholarshipApplication>  $query
     */
    private function applyListFilters(Builder $query, Request $request): void
    {
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('scholarship_id')) {
            $query->where('scholarship_id', $request->scholarship_id);
        }
    }
}
