<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventRegistrationStatus;
use App\Enums\MessageDeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\EventRegistrationResource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\EventApprovalMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An admin's decision on an event registration, and the message that follows an approval.
 */
class EventRegistrationApprovalController extends Controller
{
    /**
     * Approve a registration and send the registrant their card links (super_admin only).
     */
    public function approve(Request $request, Event $event, EventRegistration $registration, EventApprovalMessage $message): JsonResponse
    {
        $this->authorizeRegistration($request, $event, $registration);

        if (! $this->review($request, $registration, EventRegistrationStatus::Approved)) {
            return response()->json(['message' => 'This registration is already approved.'], 422);
        }

        return $this->respond($registration, 'Registration approved.', $message->send($registration));
    }

    /**
     * Reject a registration. Nothing is sent, and links from an earlier approval stop working (super_admin only).
     */
    public function reject(Request $request, Event $event, EventRegistration $registration): JsonResponse
    {
        $this->authorizeRegistration($request, $event, $registration);

        $data = $request->validate(['rejected_reason' => ['nullable', 'string', 'max:1000']]);

        if (! $this->review($request, $registration, EventRegistrationStatus::Rejected, $data['rejected_reason'] ?? null)) {
            return response()->json(['message' => 'This registration is already rejected.'], 422);
        }

        return $this->respond($registration, 'Registration rejected.');
    }

    /**
     * Send the approval message again (super_admin only).
     */
    public function sendMessage(Request $request, Event $event, EventRegistration $registration, EventApprovalMessage $message): JsonResponse
    {
        $this->authorizeRegistration($request, $event, $registration);

        if ($registration->status !== EventRegistrationStatus::Approved) {
            return response()->json(['message' => 'Only approved registrations have card links.'], 422);
        }

        return $this->respond($registration, 'Message sent again.', $message->send($registration));
    }

    private function authorizeRegistration(Request $request, Event $event, EventRegistration $registration): void
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($registration->event_id !== $event->id) {
            abort(404);
        }
    }

    /**
     * Save the decision in one query, so two quick clicks can never send the message twice. Returns false
     * when the registration already has that status.
     */
    private function review(Request $request, EventRegistration $registration, EventRegistrationStatus $status, ?string $reason = null): bool
    {
        $changed = EventRegistration::query()
            ->whereKey($registration->id)
            ->where('status', '!=', $status)
            ->update([
                'status' => $status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejected_reason' => $reason,
            ]);

        $registration->refresh();

        return $changed === 1;
    }

    /**
     * @param  array{sms: MessageDeliveryStatus, email: MessageDeliveryStatus}|null  $delivery
     */
    private function respond(EventRegistration $registration, string $message, ?array $delivery = null): JsonResponse
    {
        $registration->load(['user.memberProfile', 'feeLines', 'teamMembers']);

        return response()->json([
            'message' => $message,
            'sms_status' => $delivery['sms']->value ?? null,
            'email_status' => $delivery['email']->value ?? null,
            'data' => new EventRegistrationResource($registration),
        ]);
    }
}
