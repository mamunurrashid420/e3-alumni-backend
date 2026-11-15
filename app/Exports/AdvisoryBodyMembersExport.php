<?php

namespace App\Exports;

use App\Models\AdvisoryBodyMember;

/**
 * @extends AdminListExport<AdvisoryBodyMember>
 */
class AdvisoryBodyMembersExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(AdvisoryBodyMember): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (AdvisoryBodyMember $r): mixed => $r->id,
            'Term' => fn (AdvisoryBodyMember $r): mixed => $r->term?->label,
            'Sort Order' => fn (AdvisoryBodyMember $r): mixed => $r->sort_order,
            'Name' => fn (AdvisoryBodyMember $r): mixed => $r->name,
            'Designation' => fn (AdvisoryBodyMember $r): mixed => $r->designation,
            'Occupation' => fn (AdvisoryBodyMember $r): mixed => $r->occupation,
            'Mobile' => fn (AdvisoryBodyMember $r): mixed => $r->mobile_number,
            'Photo' => fn (AdvisoryBodyMember $r): mixed => $this->fileUrl($r->photo),
        ];
    }
}
