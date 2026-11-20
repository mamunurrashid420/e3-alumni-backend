<?php

namespace App\Exports;

use App\Models\SubCommitteeMember;

/**
 * @extends AdminListExport<SubCommitteeMember>
 */
class SubCommitteeMembersExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(SubCommitteeMember): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (SubCommitteeMember $r): mixed => $r->id,
            'Term' => fn (SubCommitteeMember $r): mixed => $r->term?->label,
            'Committee' => fn (SubCommitteeMember $r): mixed => $r->committee->label(),
            'Sort Order' => fn (SubCommitteeMember $r): mixed => $r->sort_order,
            'Name' => fn (SubCommitteeMember $r): mixed => $r->name,
            'Designation' => fn (SubCommitteeMember $r): mixed => $r->designation,
            'SSC Batch' => fn (SubCommitteeMember $r): mixed => $r->ssc_batch,
            'Village' => fn (SubCommitteeMember $r): mixed => $r->village,
            'Mobile' => fn (SubCommitteeMember $r): mixed => $r->mobile_number,
            'Occupation' => fn (SubCommitteeMember $r): mixed => $r->occupation,
            'Duties' => fn (SubCommitteeMember $r): mixed => $r->duties,
            'Remarks' => fn (SubCommitteeMember $r): mixed => $r->remarks,
            'Photo' => fn (SubCommitteeMember $r): mixed => $this->fileUrl($r->photo),
        ];
    }
}
