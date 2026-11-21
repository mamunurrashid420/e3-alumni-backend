<?php

namespace App\Exports;

use App\Models\MembershipApplication;

/**
 * @extends AdminListExport<MembershipApplication>
 */
class MembershipApplicationsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(MembershipApplication): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (MembershipApplication $r): mixed => $r->id,
            'Status' => fn (MembershipApplication $r): mixed => $r->status,
            'Membership Type' => fn (MembershipApplication $r): mixed => $r->membership_type,
            'Full Name' => fn (MembershipApplication $r): mixed => $r->full_name,
            'Name (Bangla)' => fn (MembershipApplication $r): mixed => $r->name_bangla,
            'Father\'s Name' => fn (MembershipApplication $r): mixed => $r->father_name,
            'Mother\'s Name' => fn (MembershipApplication $r): mixed => $r->mother_name,
            'Gender' => fn (MembershipApplication $r): mixed => $r->gender,
            'JSC Year' => fn (MembershipApplication $r): mixed => $r->jsc_year,
            'SSC Year' => fn (MembershipApplication $r): mixed => $r->ssc_year,
            'Studentship Proof Type' => fn (MembershipApplication $r): mixed => $r->studentship_proof_type,
            'Highest Degree' => fn (MembershipApplication $r): mixed => $r->highest_educational_degree,
            'Present Address' => fn (MembershipApplication $r): mixed => $r->present_address,
            'Permanent Address' => fn (MembershipApplication $r): mixed => $r->permanent_address,
            'Email' => fn (MembershipApplication $r): mixed => $r->email,
            'Mobile' => fn (MembershipApplication $r): mixed => $r->mobile_number,
            'Lives Abroad' => fn (MembershipApplication $r): mixed => $r->lives_abroad ? 'Yes' : 'No',
            'Foreign Number' => fn (MembershipApplication $r): mixed => $r->foreign_phone,
            'Profession' => fn (MembershipApplication $r): mixed => $r->profession,
            'Designation' => fn (MembershipApplication $r): mixed => $r->designation,
            'Institute/Workplace' => fn (MembershipApplication $r): mixed => $r->institute_name,
            'T-Shirt Size' => fn (MembershipApplication $r): mixed => $r->t_shirt_size,
            'Blood Group' => fn (MembershipApplication $r): mixed => $r->blood_group,
            'Comments' => fn (MembershipApplication $r): mixed => $r->comments,
            'Entry Fee' => fn (MembershipApplication $r): mixed => $r->entry_fee,
            'Yearly Fee' => fn (MembershipApplication $r): mixed => $r->yearly_fee,
            'Payment Years' => fn (MembershipApplication $r): mixed => $r->payment_years,
            'Payment Method' => fn (MembershipApplication $r): mixed => $r->payment_method,
            'Total Paid' => fn (MembershipApplication $r): mixed => $r->total_paid_amount,
            'Submitted At' => fn (MembershipApplication $r): mixed => $r->created_at,
            'Approved By' => fn (MembershipApplication $r): mixed => $r->approvedBy?->name,
            'Approved At' => fn (MembershipApplication $r): mixed => $r->approved_at,
            'Photo' => fn (MembershipApplication $r): mixed => $this->fileUrl($r->photo),
            'Signature' => fn (MembershipApplication $r): mixed => $this->fileUrl($r->signature),
            'Studentship Proof' => fn (MembershipApplication $r): mixed => $this->fileUrl($r->studentship_proof_file),
            'Receipt' => fn (MembershipApplication $r): mixed => $this->fileUrl($r->receipt_file),
        ];
    }
}
