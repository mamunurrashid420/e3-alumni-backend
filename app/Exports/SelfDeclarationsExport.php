<?php

namespace App\Exports;

use App\Models\SelfDeclaration;

/**
 * @extends AdminListExport<SelfDeclaration>
 */
class SelfDeclarationsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(SelfDeclaration): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (SelfDeclaration $r): mixed => $r->id,
            'Status' => fn (SelfDeclaration $r): mixed => $r->status,
            'Term' => fn (SelfDeclaration $r): mixed => $r->term?->label,
            'Member ID' => fn (SelfDeclaration $r): mixed => $r->user?->member_id,
            'Name' => fn (SelfDeclaration $r): mixed => $r->name,
            'Secondary Type' => fn (SelfDeclaration $r): mixed => $r->secondaryMemberType?->name,
            'Declaration Date' => fn (SelfDeclaration $r): mixed => $r->date?->format('Y-m-d'),
            'Submitted At' => fn (SelfDeclaration $r): mixed => $r->created_at,
            'Approved By' => fn (SelfDeclaration $r): mixed => $r->approvedBy?->name,
            'Approved At' => fn (SelfDeclaration $r): mixed => $r->approved_at,
            'Rejected Reason' => fn (SelfDeclaration $r): mixed => $r->rejected_reason,
            'Signature' => fn (SelfDeclaration $r): mixed => $this->fileUrl($r->signature_file),
        ];
    }
}
