<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CertificateSignatories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateSignatoryController extends Controller
{
    public function __construct(private CertificateSignatories $signatories) {}

    /**
     * The President and Secretary General for the signed-in member's certificate, chosen by its issued-on
     * date (the member's created_at, as the date reads in Dhaka, which is what the certificate prints).
     */
    public function show(Request $request): JsonResponse
    {
        $date = $request->user()->created_at->copy()->timezone('Asia/Dhaka')->toDateString();

        return response()->json(['date' => $date] + $this->signatories->forDate($date));
    }
}
