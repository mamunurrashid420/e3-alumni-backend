<?php

namespace App\Services;

use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MoneyReceiptService
{
    /**
     * Generate a money receipt PDF for the given payment.
     */
    public function generateReceipt(Payment $payment): string
    {
        // Generate PDF
        $pdf = Pdf::loadView('receipts.money-receipt', [
            'payment' => $payment,
            'paymentPurposeLabel' => $payment->purposeDescription(),
        ]);

        // Set PDF options
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption('enable-local-file-access', true);
        $pdf->setOption('isRemoteEnabled', true);
        $pdf->setOption('isHtml5ParserEnabled', true);
        $pdf->setOption('defaultFont', 'DejaVu Sans');

        // Generate filename
        $filename = 'money_receipt_'.Str::random(20).'.pdf';
        $path = 'receipts/'.$filename;

        // Save PDF to storage
        Storage::disk('public')->put($path, $pdf->output());

        return $path;
    }
}
