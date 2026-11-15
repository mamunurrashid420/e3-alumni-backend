<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SiteSettings;
use Illuminate\Http\JsonResponse;

class SiteSettingController extends Controller
{
    public function __construct(private SiteSettings $settings) {}

    /**
     * All site settings (public).
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->settings->toPublicArray(),
        ]);
    }
}
