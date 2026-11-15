<?php

namespace App\Exports;

use App\Models\ExecutiveCommitteeMember;

/**
 * @extends AdminListExport<ExecutiveCommitteeMember>
 */
class ExecutiveCommitteeMembersExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(ExecutiveCommitteeMember): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (ExecutiveCommitteeMember $r): mixed => $r->id,
            'Sort Order' => fn (ExecutiveCommitteeMember $r): mixed => $r->sort_order,
            'Term' => fn (ExecutiveCommitteeMember $r): mixed => $r->term?->label,
            'Post' => fn (ExecutiveCommitteeMember $r): mixed => $r->memberType?->name,
            'Name' => fn (ExecutiveCommitteeMember $r): mixed => $r->displayName(),
            'Member ID' => fn (ExecutiveCommitteeMember $r): mixed => $r->user?->member_id,
            'Profession' => fn (ExecutiveCommitteeMember $r): mixed => $r->displayProfession(),
            'Institute' => fn (ExecutiveCommitteeMember $r): mixed => $r->displayInstitute(),
            'Served From' => fn (ExecutiveCommitteeMember $r): mixed => $r->served_from->toDateString(),
            'Served To' => fn (ExecutiveCommitteeMember $r): mixed => $r->served_to->toDateString(),
            'Show In Archive' => fn (ExecutiveCommitteeMember $r): mixed => $r->show_in_archive ? 'Yes' : 'No',
            'Linked Account' => fn (ExecutiveCommitteeMember $r): mixed => $r->user_id ? 'Yes' : 'No',
            'Photo' => fn (ExecutiveCommitteeMember $r): mixed => $this->fileUrl($r->displayPhotoPath()),
            'Signature' => fn (ExecutiveCommitteeMember $r): mixed => $this->fileUrl($r->signature),
        ];
    }
}
