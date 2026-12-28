<?php

namespace App\Services;

use App\Models\ScholarshipApplication;

/**
 * The data printed on a scholarship exam admit card, for the admin app and the applicant's private link.
 *
 * Photo and signatures come back as data URLs so the browser can draw them into the PDF without
 * cross-origin image requests. Contact details are left out: anyone holding the link can read this.
 */
class AdmitCard
{
    public function __construct(private readonly CertificateSignatories $signatories) {}

    /**
     * @return array<string, mixed>
     */
    public function forApplication(ScholarshipApplication $application): array
    {
        $scholarship = $application->scholarship;
        // Office holders on the approval date, so a card printed again later keeps the same signatures.
        $date = ($application->approved_at ?? now())->copy()->timezone('Asia/Dhaka')->toDateString();

        return [
            'roll_number' => $application->roll_number,
            'applicant_name' => $application->applicant_name,
            'school_name' => $application->school_name,
            'eiin' => $application->eiin,
            'class_or_grade' => $application->class_or_grade,
            'father_name' => $application->father_name,
            'mother_name' => $application->mother_name,
            'date_of_birth' => $application->date_of_birth?->format('Y-m-d'),
            'gender' => $application->gender?->value,
            'photo' => RegistrationForm::dataUrl($application->photo),
            // Null when it was uploaded as a PDF; the card then keeps a blank line to sign by hand.
            'applicant_signature' => RegistrationForm::dataUrl($application->applicant_signature),
            'scholarship_name' => $scholarship->title,
            'exam_title' => $scholarship->exam_title,
            'exam_centre' => $scholarship->exam_centre,
            'exam_year' => $scholarship->exam_year,
            'exam_subjects' => $scholarship->exam_subjects ?? [],
            'exam_instructions' => $scholarship->exam_instructions,
            'signatories' => [
                'convener' => [
                    'name' => $scholarship->convener_name,
                    'signature' => RegistrationForm::dataUrl($scholarship->convener_signature),
                ],
                ...$this->signatories->forDate($date),
            ],
        ];
    }
}
