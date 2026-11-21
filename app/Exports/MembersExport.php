<?php

namespace App\Exports;

use App\Models\User;

/**
 * @extends AdminListExport<User>
 */
class MembersExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(User): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (User $r): mixed => $r->id,
            'Member ID' => fn (User $r): mixed => $r->member_id,
            'Name' => fn (User $r): mixed => $r->name,
            'Name (Bangla)' => fn (User $r): mixed => $r->memberProfile?->name_bangla,
            'Email' => fn (User $r): mixed => $r->email,
            'Phone' => fn (User $r): mixed => $r->phone,
            'Lives Abroad' => fn (User $r): mixed => $r->lives_abroad ? 'Yes' : 'No',
            'Foreign Number' => fn (User $r): mixed => $r->foreign_phone,
            'Membership Type' => fn (User $r): mixed => $r->primary_member_type,
            'Current Post' => fn (User $r): mixed => $r->currentCommitteeEntries->map(fn ($entry) => $entry->memberType?->name)->filter()->implode(', '),
            'Account' => fn (User $r): mixed => $r->disabled_at ? 'Disabled' : 'Active',
            'Membership Expires' => fn (User $r): mixed => $r->membership_expires_at,
            'Joined' => fn (User $r): mixed => $r->created_at,
            'Father\'s Name' => fn (User $r): mixed => $r->memberProfile?->father_name,
            'Mother\'s Name' => fn (User $r): mixed => $r->memberProfile?->mother_name,
            'Gender' => fn (User $r): mixed => $r->memberProfile?->gender,
            'JSC Year' => fn (User $r): mixed => $r->memberProfile?->jsc_year,
            'SSC Year' => fn (User $r): mixed => $r->memberProfile?->ssc_year,
            'Highest Degree' => fn (User $r): mixed => $r->memberProfile?->highest_educational_degree,
            'Present Address' => fn (User $r): mixed => $r->memberProfile?->present_address,
            'Permanent Address' => fn (User $r): mixed => $r->memberProfile?->permanent_address,
            'Profession' => fn (User $r): mixed => $r->memberProfile?->profession,
            'Designation' => fn (User $r): mixed => $r->memberProfile?->designation,
            'Institute/Workplace' => fn (User $r): mixed => $r->memberProfile?->institute_name,
            'T-Shirt Size' => fn (User $r): mixed => $r->memberProfile?->t_shirt_size,
            'Blood Group' => fn (User $r): mixed => $r->memberProfile?->blood_group,
            'Comments' => fn (User $r): mixed => $r->memberProfile?->comments,
            'Photo' => fn (User $r): mixed => $this->fileUrl($r->memberProfile?->photo),
            'Signature' => fn (User $r): mixed => $this->fileUrl($r->memberProfile?->signature),
        ];
    }
}
