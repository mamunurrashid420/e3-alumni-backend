<?php

namespace App\Services;

use App\Enums\MembershipApplicationStatus;
use App\Models\MembershipApplication;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * The data printed on the membership form PDF (constitution Appendix 04), for an application or a member.
 *
 * Photo and signature come back as data URLs so the admin browser can draw them into the PDF
 * without cross-origin image requests.
 */
class RegistrationForm
{
    /**
     * @return array<string, mixed>
     */
    public static function fromApplication(MembershipApplication $application): array
    {
        return [
            'membership_no' => self::memberIdFor($application),
            'status' => $application->status?->value,
            'membership_type' => $application->membership_type?->value,
            'full_name' => $application->full_name,
            'name_bangla' => $application->name_bangla,
            'father_name' => $application->father_name,
            'mother_name' => $application->mother_name,
            'gender' => $application->gender?->value,
            'jsc_year' => $application->jsc_year,
            'ssc_year' => $application->ssc_year,
            'studentship_proof_type' => $application->studentship_proof_type?->value,
            'highest_educational_degree' => $application->highest_educational_degree,
            'present_address' => $application->present_address,
            'permanent_address' => $application->permanent_address,
            'email' => $application->email,
            'mobile_number' => $application->mobile_number,
            'profession' => $application->profession,
            'designation' => $application->designation,
            'institute_name' => $application->institute_name,
            't_shirt_size' => $application->t_shirt_size?->value,
            'blood_group' => $application->blood_group?->value,
            'entry_fee' => $application->entry_fee,
            'yearly_fee' => $application->yearly_fee,
            'payment_years' => $application->payment_years,
            'total_paid_amount' => $application->total_paid_amount,
            'submitted_at' => $application->created_at?->toIso8601String(),
            'approved_at' => $application->approved_at?->toIso8601String(),
            'photo' => self::dataUrl($application->photo),
            'signature' => self::dataUrl($application->signature),
        ];
    }

    /**
     * A member's form: profile details (kept up to date by the member and admins) over the approved
     * application, which still supplies the fees and studentship proof the profile does not hold.
     *
     * @return array<string, mixed>
     */
    public static function fromMember(User $member): array
    {
        $application = $member->membershipApplication();
        $profile = $member->memberProfile;

        $form = $application ? self::fromApplication($application) : array_fill_keys([
            'studentship_proof_type', 'entry_fee', 'yearly_fee', 'payment_years', 'total_paid_amount', 'submitted_at',
        ], null);

        return array_merge($form, [
            'membership_no' => $member->member_id,
            'status' => MembershipApplicationStatus::Approved->value,
            'membership_type' => $member->primary_member_type?->value,
            'full_name' => $member->name,
            'name_bangla' => $profile?->name_bangla ?? $application?->name_bangla,
            'father_name' => $profile?->father_name ?? $application?->father_name,
            'mother_name' => $profile?->mother_name ?? $application?->mother_name,
            'gender' => $profile?->gender ?? $application?->gender?->value,
            'jsc_year' => $profile?->jsc_year ?? $application?->jsc_year,
            'ssc_year' => $profile?->ssc_year ?? $application?->ssc_year,
            'highest_educational_degree' => $profile?->highest_educational_degree ?? $application?->highest_educational_degree,
            'present_address' => $profile?->present_address ?? $application?->present_address,
            'permanent_address' => $profile?->permanent_address ?? $application?->permanent_address,
            'email' => $member->email,
            'mobile_number' => $member->phone,
            'profession' => $profile?->profession ?? $application?->profession,
            'designation' => $profile?->designation ?? $application?->designation,
            'institute_name' => $profile?->institute_name ?? $application?->institute_name,
            't_shirt_size' => $profile?->t_shirt_size ?? $application?->t_shirt_size?->value,
            'blood_group' => $profile?->blood_group ?? $application?->blood_group?->value,
            'approved_at' => $application?->approved_at?->toIso8601String() ?? $member->created_at?->toIso8601String(),
            'photo' => self::dataUrl($profile?->photo) ?? self::dataUrl($application?->photo),
            'signature' => self::dataUrl($profile?->signature) ?? self::dataUrl($application?->signature),
        ]);
    }

    /**
     * The member ID created when this application was approved, if any.
     */
    private static function memberIdFor(MembershipApplication $application): ?string
    {
        if ($application->status !== MembershipApplicationStatus::Approved) {
            return null;
        }

        $query = User::query()->whereNotNull('member_id');
        if ($application->email) {
            $query->where('email', $application->email);
        } elseif ($application->mobile_number) {
            $query->where('phone', $application->mobile_number);
        } else {
            return null;
        }

        return $query->value('member_id');
    }

    /**
     * An image on the public disk as a data URL, or null when it is missing or not an image.
     */
    private static function dataUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $mime = $disk->mimeType($path);
        if (! is_string($mime) || ! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($path));
    }
}
