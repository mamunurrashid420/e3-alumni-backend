<?php

namespace App\Exports;

use App\Models\ScholarshipApplication;

/**
 * @extends AdminListExport<ScholarshipApplication>
 */
class ScholarshipApplicationsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(ScholarshipApplication): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (ScholarshipApplication $r): mixed => $r->id,
            'Status' => fn (ScholarshipApplication $r): mixed => $r->status,
            'Scholarship' => fn (ScholarshipApplication $r): mixed => $r->scholarship?->title,
            'Applicant Name' => fn (ScholarshipApplication $r): mixed => $r->applicant_name,
            'Email' => fn (ScholarshipApplication $r): mixed => $r->applicant_email,
            'Phone' => fn (ScholarshipApplication $r): mixed => $r->applicant_phone,
            'Address' => fn (ScholarshipApplication $r): mixed => $r->applicant_address,
            'Class/Grade' => fn (ScholarshipApplication $r): mixed => $r->class_or_grade,
            'School' => fn (ScholarshipApplication $r): mixed => $r->school_name,
            'Parent/Guardian' => fn (ScholarshipApplication $r): mixed => $r->parent_or_guardian_name,
            'Roll No' => fn (ScholarshipApplication $r): mixed => $r->roll_number,
            'Grade' => fn (ScholarshipApplication $r): mixed => $r->scholarship_grade,
            'Certificate Serial' => fn (ScholarshipApplication $r): mixed => $r->certificate_serial,
            'EIIN' => fn (ScholarshipApplication $r): mixed => $r->eiin,
            'Father' => fn (ScholarshipApplication $r): mixed => $r->father_name,
            'Mother' => fn (ScholarshipApplication $r): mixed => $r->mother_name,
            'Date of Birth' => fn (ScholarshipApplication $r): mixed => $r->date_of_birth?->format('Y-m-d'),
            'Gender' => fn (ScholarshipApplication $r): mixed => $r->gender?->value,
            'Photo' => fn (ScholarshipApplication $r): mixed => $this->fileUrl($r->photo),
            'Statement' => fn (ScholarshipApplication $r): mixed => $r->statement,
            'Submitted At' => fn (ScholarshipApplication $r): mixed => $r->created_at,
            'Approved By' => fn (ScholarshipApplication $r): mixed => $r->approvedBy?->name,
            'Approved At' => fn (ScholarshipApplication $r): mixed => $r->approved_at,
            'Admit Card SMS Sent At' => fn (ScholarshipApplication $r): mixed => $r->admit_card_sms_sent_at,
            'Rejected Reason' => fn (ScholarshipApplication $r): mixed => $r->rejected_reason,
            'Academic Proof' => fn (ScholarshipApplication $r): mixed => $this->fileUrl($r->academic_proof_file),
            'Other Document' => fn (ScholarshipApplication $r): mixed => $this->fileUrl($r->other_document_file),
            'Signature' => fn (ScholarshipApplication $r): mixed => $this->fileUrl($r->applicant_signature),
        ];
    }
}
