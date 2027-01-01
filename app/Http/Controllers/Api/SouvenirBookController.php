<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\SouvenirBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SouvenirBookController extends Controller
{
    /**
     * Everything printed in the event's souvenir book (super admin only).
     */
    public function show(Request $request, Event $event, SouvenirBook $book): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        return response()->json(['data' => $book->forEvent($event)]);
    }
}
