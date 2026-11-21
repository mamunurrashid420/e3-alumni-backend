<?php

namespace App\Exports;

use App\Models\Payment;

/**
 * @extends AdminListExport<Payment>
 */
class PaymentsExport extends AdminListExport
{
    /**
     * @return array<string, \Closure(Payment): mixed>
     */
    protected function columns(): array
    {
        return [
            'ID' => fn (Payment $r): mixed => $r->id,
            'Status' => fn (Payment $r): mixed => $r->status,
            'Member ID' => fn (Payment $r): mixed => $r->member_id,
            'Name' => fn (Payment $r): mixed => $r->name,
            'Mobile' => fn (Payment $r): mixed => $r->mobile_number,
            'Address' => fn (Payment $r): mixed => $r->address,
            'Purpose' => fn (Payment $r): mixed => $r->payment_purpose?->label(),
            'Purpose Details' => fn (Payment $r): mixed => $r->payment_purpose_details,
            'Method' => fn (Payment $r): mixed => $r->payment_method,
            'Amount' => fn (Payment $r): mixed => $r->payment_amount,
            'Remarks' => fn (Payment $r): mixed => $r->remarks,
            'Submitted At' => fn (Payment $r): mixed => $r->created_at,
            'Approved By' => fn (Payment $r): mixed => $r->approvedBy?->name,
            'Approved At' => fn (Payment $r): mixed => $r->approved_at,
            'Payment Proof' => fn (Payment $r): mixed => $this->fileUrl($r->payment_proof_file),
            'Money Receipt' => fn (Payment $r): mixed => $this->fileUrl($r->receipt_file),
        ];
    }
}
