<?php

namespace App\Services;

use App\Enums\MessageDeliveryStatus;
use App\Mail\MemberMessageMail;
use App\Models\Event;
use App\Models\EventRegistration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells an approved registrant about it by SMS and email, with the private links to their event card and,
 * when the event has a design, their photo card.
 *
 * Sent right away rather than queued, because production has no queue worker.
 */
class EventApprovalMessage
{
    /**
     * Length of one SMS in plain English letters; longer texts are charged as several.
     */
    private const SMS_LENGTH = 160;

    public function __construct(private readonly SmsService $sms) {}

    /**
     * @return array{sms: MessageDeliveryStatus, email: MessageDeliveryStatus}
     */
    public function send(EventRegistration $registration): array
    {
        $registration->loadMissing(['event', 'user']);

        $site = rtrim((string) config('app.frontend_url'), '/');
        if ($site === '') {
            Log::error('Event approval message not sent: FRONTEND_URL is not set.');

            return ['sms' => MessageDeliveryStatus::Failed, 'email' => MessageDeliveryStatus::Failed];
        }

        $token = $registration->ensureCardToken();
        $links = "Event card: {$site}/e/{$token}";
        if ($registration->event->photo_card_design) {
            $links .= "\nPhoto card: {$site}/p/{$token}";
        }

        $result = [
            'sms' => $this->sendSms($registration, $links),
            'email' => $this->sendEmail($registration, $links),
        ];
        $registration->save();

        return $result;
    }

    private function sendSms(EventRegistration $registration, string $links): MessageDeliveryStatus
    {
        $phone = $registration->phone ?? $registration->user?->phone;
        if (blank($phone) || $registration->user?->receivesSms() === false) {
            return MessageDeliveryStatus::Skipped;
        }

        if (! $this->sms->sendSms($phone, $this->smsText($registration->event, $links))) {
            return MessageDeliveryStatus::Failed;
        }

        $registration->approval_sms_sent_at = now();

        return MessageDeliveryStatus::Sent;
    }

    private function sendEmail(EventRegistration $registration, string $links): MessageDeliveryStatus
    {
        $email = $registration->email ?? $registration->user?->email;
        if (blank($email)) {
            return MessageDeliveryStatus::Skipped;
        }

        $event = $registration->event;
        $text = implode("\n\n", array_filter([
            'Dear '.($registration->name ?? $registration->user?->name ?? 'participant').',',
            "Your registration for {$event->title} has been approved.",
            'Date: '.$event->event_at->copy()->timezone('Asia/Dhaka')->format('d F Y, g:i A')
                .(filled($event->location) ? "\nVenue: {$event->location}" : ''),
            $links,
            'These links are private: anyone who has them can open your cards.',
        ]));

        try {
            Mail::to($email)->send(new MemberMessageMail("Registration approved: {$event->title}", $text));
        } catch (Throwable $e) {
            report($e);

            return MessageDeliveryStatus::Failed;
        }

        $registration->approval_email_sent_at = now();

        return MessageDeliveryStatus::Sent;
    }

    /**
     * Plain English letters only, because one Bangla letter would split the text into several paid parts. The
     * event's name is shortened to fit one SMS, and left out when it is not in English.
     */
    private function smsText(Event $event, string $links): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $event->cardHeading()));
        $isPlain = preg_match('/^[A-Za-z0-9 .,:;!?&()\/\'"+*#%=<>@$-]+$/', $name) === 1;
        $room = self::SMS_LENGTH - strlen("JSSAA: Registration approved for \n{$links}");

        $opening = $isPlain && $room >= 5
            ? 'JSSAA: Registration approved for '.$this->shorten($name, $room)
            : 'JSSAA: Event registration approved.';

        return "{$opening}\n{$links}";
    }

    /**
     * Cut at the last whole word that fits.
     */
    private function shorten(string $name, int $room): string
    {
        if (strlen($name) <= $room) {
            return $name;
        }

        $cut = substr($name, 0, $room);
        $lastSpace = strrpos($cut, ' ');

        return rtrim($name[$room] === ' ' || $lastSpace === false ? $cut : substr($cut, 0, $lastSpace), ' ,-&');
    }
}
