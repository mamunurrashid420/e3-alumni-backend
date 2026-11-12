<?php

namespace App\Exports;

use App\Models\ConveningCommitteeMember;

/**
 * @extends AdminListExport<ConveningCommitteeMember>
 */
class ConveningCommitteeMembersExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(ConveningCommitteeMember): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (ConveningCommitteeMember $r): mixed => $r->id,
            'Sort Order' => fn (ConveningCommitteeMember $r): mixed => $r->sort_order,
            'Name' => fn (ConveningCommitteeMember $r): mixed => $r->name,
            'Designation' => fn (ConveningCommitteeMember $r): mixed => $r->designation,
            'Occupation' => fn (ConveningCommitteeMember $r): mixed => $r->occupation,
            'Mobile' => fn (ConveningCommitteeMember $r): mixed => $r->mobile_number,
            'Photo' => fn (ConveningCommitteeMember $r): mixed => $this->fileUrl($r->photo),
        ];
    }
}
