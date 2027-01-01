<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventRegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\EventResource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\EventCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The cards an approved registrant opens from their message (public, by private code), and the photo card
 * design the admin uploads for an event.
 */
class EventCardController extends Controller
{
    /**
     * The registrant's event card, and whether the event has a photo card (public).
     */
    public function show(string $token, EventCard $card): JsonResponse
    {
        $registration = $this->approvedRegistration($token);

        return response()->json(['data' => $card->forRegistration($registration) + [
            'has_photo_card' => $registration->event->photo_card_design !== null,
        ]]);
    }

    /**
     * The photo card design for a registrant (public). Sent through the API, not as a public file address, so
     * the browser may draw it into the finished picture.
     */
    public function design(string $token): StreamedResponse
    {
        return $this->streamDesign($this->approvedRegistration($token)->event);
    }

    /**
     * The photo card design for the admin's preview (super_admin only).
     */
    public function adminDesign(Request $request, Event $event): StreamedResponse
    {
        $this->authorizeAdmin($request);

        return $this->streamDesign($event);
    }

    /**
     * Upload or replace an event's photo card design (super_admin only).
     */
    public function storeDesign(Request $request, Event $event): JsonResponse
    {
        $this->authorizeAdmin($request);

        $request->validate([
            'design' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=300,min_height=300,max_width=6000,max_height=6000'],
        ], [
            'design.dimensions' => 'The design must be between 300 and 6000 pixels on each side.',
        ]);

        $file = $request->file('design');
        $path = $file->storeAs('events/photo-cards', 'design_'.Str::random(20).'.'.$file->extension(), 'public')
            ?: throw new RuntimeException('The photo card design could not be saved.');

        return $this->replaceDesign($event, $path);
    }

    /**
     * Remove an event's photo card design (super_admin only).
     */
    public function destroyDesign(Request $request, Event $event): JsonResponse
    {
        $this->authorizeAdmin($request);

        return $this->replaceDesign($event, null);
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function approvedRegistration(string $token): EventRegistration
    {
        return EventRegistration::query()
            ->with('event')
            ->where('card_token', $token)
            ->where('status', EventRegistrationStatus::Approved)
            ->first() ?? abort(404, 'Card not found.');
    }

    private function streamDesign(Event $event): StreamedResponse
    {
        $disk = Storage::disk('public');
        if (! $event->photo_card_design || ! $disk->exists($event->photo_card_design)) {
            abort(404, 'This event has no photo card.');
        }

        return $disk->response($event->photo_card_design);
    }

    private function replaceDesign(Event $event, ?string $path): JsonResponse
    {
        $old = $event->photo_card_design;
        $event->update(['photo_card_design' => $path]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        $event->load(['photos', 'fees'])->loadCount('registrations');

        return response()->json(['data' => new EventResource($event)]);
    }
}
