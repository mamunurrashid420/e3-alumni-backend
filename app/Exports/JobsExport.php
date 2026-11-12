<?php

namespace App\Exports;

use App\Models\Job;

/**
 * @extends AdminListExport<Job>
 */
class JobsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Job): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Job $r): mixed => $r->id,
            'Sort Order' => fn (Job $r): mixed => $r->sort_order,
            'Title' => fn (Job $r): mixed => $r->title,
            'Company' => fn (Job $r): mixed => $r->company_name,
            'Status' => fn (Job $r): mixed => $r->status,
            'Closes At' => fn (Job $r): mixed => $r->closes_at,
            'Application URL' => fn (Job $r): mixed => $r->application_url,
            'Description' => fn (Job $r): mixed => $r->description,
            'Logo' => fn (Job $r): mixed => $this->fileUrl($r->logo),
            'Created At' => fn (Job $r): mixed => $r->created_at,
        ];
    }
}
