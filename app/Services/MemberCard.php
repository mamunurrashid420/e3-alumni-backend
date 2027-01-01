<?php

namespace App\Services;

use App\Models\User;

/**
 * A member's ID card, and what a partner sees after scanning its QR. Pictures come as data URLs so the browser can
 * draw them into the PDF.
 */
class MemberCard
{
    public const VALID = 'VALID';

    public const EXPIRED = 'EXPIRED';

    public const DISABLED = 'DISABLED';

    public function __construct(private readonly CertificateSignatories $signatories) {}

    /**
     * Everything printed on the card, with its current status. Creates the QR code on first use.
     *
     * @return array<string, mixed>
     */
    public function forMember(User $member): array
    {
        $site = rtrim((string) config('app.frontend_url'), '/');
        abort_if($site === '', 422, 'The site address (FRONTEND_URL) is not set on the server, so the QR cannot be made.');

        return $this->check($member) + [
            'blood_group' => $member->memberProfile?->blood_group,
            'verify_url' => "{$site}/m/{$member->ensureCardToken()}",
            'president' => $this->signatories->forDate(now('Asia/Dhaka')->toDateString())['president'],
        ];
    }

    /**
     * What a partner may see: never a phone number, address or email.
     *
     * @return array<string, mixed>
     */
    public function check(User $member): array
    {
        $member->loadMissing('memberProfile');
        $profile = $member->memberProfile;
        $expiresAt = $member->getMembershipExpiresAt();

        return [
            'status' => match (true) {
                $member->isDisabled() => self::DISABLED,
                $expiresAt !== null && $expiresAt->isPast() => self::EXPIRED,
                default => self::VALID,
            },
            'name' => $member->name,
            'member_id' => $member->member_id,
            'membership_type' => $member->primary_member_type?->value,
            'batch_year' => ($year = $profile?->ssc_year ?? $profile?->jsc_year) !== null ? (int) $year : null,
            'photo' => RegistrationForm::dataUrl($profile?->photo),
            'valid_until' => $expiresAt?->toIso8601String(),
        ];
    }
}
