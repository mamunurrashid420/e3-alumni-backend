<?php

namespace App\Services;

use App\Models\SelfDeclaration;

/**
 * The data printed on the self-declaration PDF, the same page for the member and for admins.
 *
 * The signature comes back as a data URL so the browser can draw it into the PDF without a
 * cross-origin image request.
 */
class SelfDeclarationForm
{
    /**
     * @return array<string, mixed>
     */
    public static function from(SelfDeclaration $declaration): array
    {
        $declaration->loadMissing(['user', 'secondaryMemberType', 'term']);

        return [
            'id' => $declaration->id,
            'name' => $declaration->name,
            'designation' => $declaration->secondaryMemberType?->name,
            'member_no' => $declaration->user?->member_id,
            'committee_term' => $declaration->term?->label,
            'date' => $declaration->date?->format('Y-m-d'),
            'status' => $declaration->status?->value,
            'approved_at' => $declaration->approved_at?->toIso8601String(),
            'signature' => RegistrationForm::dataUrl($declaration->signature_file),
        ];
    }
}
