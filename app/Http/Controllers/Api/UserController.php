<?php

namespace App\Http\Controllers\Api;

use App\Exports\MembersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RenewMembershipRequest;
use App\Http\Requests\Api\UpdateMemberProfileRequest;
use App\Http\Requests\Api\UpdateMemberRequest;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Http\Resources\Api\MemberProfileResource;
use App\Http\Resources\Api\UserResource;
use App\Mail\MembershipApprovedMail;
use App\Models\EventRegistration;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\MembershipApprovedSms;
use App\PrimaryMemberType;
use App\Services\RegistrationForm;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class UserController extends Controller
{
    /**
     * Return the authenticated user with profile (GET /user).
     */
    public function showCurrentUser(Request $request): JsonResponse
    {
        if (! $request->user()) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        return response()->json($this->currentUserResponse($request));
    }

    /**
     * Update the authenticated user's profile (name, email, phone).
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        return response()->json($this->currentUserResponse($request));
    }

    /**
     * Update the authenticated user's member profile (address, profession, etc.).
     * Accepts optional photo file (multipart).
     */
    public function updateMemberProfile(UpdateMemberProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->load('memberProfile');

        if (! $user->memberProfile) {
            return response()->json(['message' => 'Member profile not found.'], 404);
        }

        // Members can change their photo; the signature is changed by an admin only.
        $data = $this->withReplacedProfileFiles($request, $user->memberProfile, ['photo']);

        $user->memberProfile->update($data);

        return response()->json($this->currentUserResponse($request));
    }

    /**
     * Validated profile data with uploaded files stored under member-profiles/{userId}/ (replacing the old file).
     * File fields outside $fileFields, or not uploaded, are dropped so a stored path is never overwritten.
     *
     * @param  list<string>  $fileFields
     * @return array<string, mixed>
     */
    private function withReplacedProfileFiles(UpdateMemberProfileRequest $request, MemberProfile $profile, array $fileFields): array
    {
        $data = $request->validated();
        unset($data['photo'], $data['signature']);

        foreach ($fileFields as $field) {
            if (! $request->hasFile($field)) {
                continue;
            }

            $file = $request->file($field);
            $ext = $file->getClientOriginalExtension() ?: ($field === 'photo' ? 'jpg' : 'png');
            $path = $file->storeAs(MemberProfile::STORAGE_DIR.'/'.$profile->user_id, $field.'_'.Str::random(20).'.'.$ext, 'public');

            if ($path === false) {
                abort(500, 'The '.$field.' could not be saved.');
            }

            if ($profile->{$field}) {
                Storage::disk('public')->delete($profile->{$field});
            }

            $data[$field] = $path;
        }

        return $data;
    }

    /**
     * Build the response shape for GET /user (UserResource + profile from member_profiles).
     *
     * @return array<string, mixed>
     */
    private function currentUserResponse(Request $request): array
    {
        $user = $request->user();
        $user->load([
            'secondaryMemberType', 'currentCommitteeEntries',
            'memberProfile',
            'selfDeclarations' => fn ($q) => $q->latest()->limit(1),
        ]);

        $userResource = new UserResource($user);
        $userData = $userResource->toArray($request);

        $userData['profile'] = $user->memberProfile
            ? (new MemberProfileResource($user->memberProfile))->toArray($request)
            : null;

        return $userData;
    }

    /**
     * Display a listing of all member users.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = User::query()->where('role', UserRole::Member)->with(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile']);
        $this->applyListFilters($query, $request);

        $perPage = min(10000, max(1, $request->integer('per_page', 15)));
        $members = $query->latest()->paginate($perPage);

        return UserResource::collection($members)->response();
    }

    /**
     * Display the specified member user.
     */
    public function show(Request $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        // Ensure the user is a member, not a super admin
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        $user->load(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile']);

        return (new UserResource($user))->response();
    }

    /**
     * Update the specified member's profile (address, profession, etc.). Super admin only.
     */
    public function updateMemberProfileForMember(UpdateMemberProfileRequest $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        $user->load('memberProfile');

        if (! $user->memberProfile) {
            return response()->json(['message' => 'Member profile not found.'], 404);
        }

        $data = $this->withReplacedProfileFiles($request, $user->memberProfile, ['photo', 'signature']);

        $user->memberProfile->update($data);
        $user->load(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile']);

        return (new UserResource($user))->response();
    }

    /**
     * Update the specified member (name, email, phone). Super admin only.
     * Returns phone_changed: true when the stored phone was changed so admin can prompt to resend SMS.
     */
    public function update(UpdateMemberRequest $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        $validated = $request->validated();
        $phoneBefore = $user->phone;
        $user->update($validated);
        $phoneChanged = $phoneBefore !== $user->phone;

        $user->load(['secondaryMemberType', 'currentCommitteeEntries']);
        $data = (new UserResource($user))->resolve($request);
        $data['phone_changed'] = $phoneChanged;

        return response()->json($data);
    }

    /**
     * Reset and resend a member's credentials: by SMS, or by email for members living abroad.
     */
    public function resendSms(Request $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        // Generate random 8-digit numerical password
        $password = (string) random_int(10000000, 99999999);

        // Members living abroad get their credentials by email only. The password changes only once the email
        // has gone, so a broken mail setup never locks the member out.
        if (! $user->receivesSms()) {
            if (! $user->email) {
                return response()->json([
                    'message' => 'This member lives abroad and has no email address. Add one first.',
                ], 422);
            }

            try {
                Mail::to($user->email)->send(new MembershipApprovedMail($user, $password, (string) $user->member_id));
            } catch (Throwable $e) {
                report($e);

                return response()->json([
                    'message' => 'The email could not be sent, so the password was not changed. Check the mail settings.',
                ], 502);
            }

            $user->update(['password' => Hash::make($password)]);

            return response()->json([
                'message' => 'Credentials emailed successfully.',
            ]);
        }

        if (! $user->phone) {
            return response()->json([
                'message' => 'User does not have a phone number.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($password),
        ]);

        $user->notify(new MembershipApprovedSms($password, $user->member_id));

        return response()->json([
            'message' => 'SMS sent successfully.',
        ]);
    }

    /**
     * The signed-in member's own printable membership form (photo and signature as data URLs).
     */
    public function myRegistrationForm(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isMember()) {
            abort(404, 'Only members have a membership form.');
        }

        return response()->json(['data' => RegistrationForm::fromMember($user->load('memberProfile'))]);
    }

    /**
     * Data for the member's printable membership form (photo and signature as data URLs). Super admin only.
     */
    public function registrationForm(Request $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        return response()->json(['data' => RegistrationForm::fromMember($user->load('memberProfile'))]);
    }

    /**
     * Renew membership by extending the expiry date. Super admin only.
     * Only applicable to GENERAL and ASSOCIATE members (not LIFETIME).
     */
    public function renewMembership(RenewMembershipRequest $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }
        if ($user->primary_member_type === PrimaryMemberType::Lifetime) {
            return response()->json([
                'message' => 'Lifetime membership does not expire and cannot be renewed.',
            ], 422);
        }

        $years = (int) $request->validated('years');
        $newExpiresAt = $user->extendMembershipExpiryByYears($years);
        $user->update([
            'membership_expires_at' => $newExpiresAt,
            'membership_renewed_at' => now(),
        ]);
        $user->load(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile']);

        return (new UserResource($user))->response();
    }

    /**
     * Disable the specified member. Super admin only. Disabled users cannot log in.
     */
    public function disable(Request $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        $user->update(['disabled_at' => now()]);
        $user->tokens()->delete();
        $user->load(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile']);

        return (new UserResource($user))->response();
    }

    /**
     * Re-enable the specified member. Super admin only.
     */
    public function enable(Request $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        $user->update(['disabled_at' => null]);
        $user->load(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile']);

        return (new UserResource($user))->response();
    }

    /**
     * Delete the specified member. Super admin only. Cannot delete self.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }
        if (! $user->isMember()) {
            abort(404, 'Member not found.');
        }

        // The database removes the member's event registrations with them, so their pictures are cleared here.
        $registrations = EventRegistration::query()->where('user_id', $user->id)->get();
        $user->delete();
        $registrations->each(fn (EventRegistration $registration) => $registration->deletePictures());

        return response()->json(['message' => 'Member deleted successfully.'], 200);
    }

    /**
     * Download the member list (or blood donors with blood_donors=1) as an Excel file (super admin only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = User::query()->where('role', UserRole::Member)->with(['secondaryMemberType', 'currentCommitteeEntries', 'memberProfile'])->latest();
        $this->applyListFilters($query, $request);

        return Excel::download(new MembersExport($query), ($request->boolean('blood_donors') ? 'blood-donors' : 'members').'-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Filters shared by the list endpoint and its Excel export.
     *
     * @param  Builder<User>  $query
     */
    private function applyListFilters(Builder $query, Request $request): void
    {
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($search).'%'])
                    ->orWhereRaw('LOWER(email) LIKE ?', ['%'.strtolower($search).'%'])
                    ->orWhereRaw('LOWER(member_id) LIKE ?', ['%'.strtolower($search).'%']);
            });
        }

        if ($request->has('primary_member_type')) {
            $query->where('primary_member_type', $request->primary_member_type);
        }

        if ($request->filled('batch_year')) {
            $query->inBatchYear($request->integer('batch_year'));
        }

        if ($request->boolean('blood_donors')) {
            $query->whereHas('memberProfile', function ($q) use ($request) {
                $q->whereNotNull('blood_group')->where('blood_group', '!=', '');
                if ($request->filled('blood_group')) {
                    $q->whereRaw('UPPER(blood_group) = ?', [strtoupper($request->blood_group)]);
                }
            });
        }
    }
}
