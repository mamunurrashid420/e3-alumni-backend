<?php

namespace App\Services;

use App\Enums\ApplicantMessageKind;
use App\Enums\MessageDeliveryStatus;
use App\Mail\ApplicantMessageMail;
use App\Models\MembershipApplication;
use App\Models\MembershipApplicationMessage;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends an admin's message to a membership applicant by SMS and by email, and records the outcome.
 *
 * Both channels are tried independently and right away (production has no queue worker), so a broken
 * SMTP setup never stops the SMS, and the other way round.
 */
class ApplicantMessenger
{
    /** Longest note an admin may write; keeps the SMS to a few segments. */
    public const MAX_NOTE_LENGTH = 500;

    public function __construct(
        private SmsService $sms,
    ) {}

    /**
     * Compose the full text, send it, and store it with each channel's result.
     */
    public function send(
        MembershipApplication $application,
        ApplicantMessageKind $kind,
        ?string $note,
        ?User $sender,
    ): MembershipApplicationMessage {
        $text = $this->compose($application, $kind, $note);

        return $application->messages()->create([
            'kind' => $kind,
            'body' => $text,
            'sms_status' => $this->sendSms($application, $text),
            'email_status' => $this->sendEmail($application, $kind, $text),
            'sent_by' => $sender?->id,
        ]);
    }

    /**
     * The exact text the applicant receives (the same on SMS and email).
     */
    public function compose(MembershipApplication $application, ApplicantMessageKind $kind, ?string $note): string
    {
        $note = trim((string) $note);
        $lines = ["Dear {$application->full_name},"];

        if ($kind === ApplicantMessageKind::Rejection) {
            $lines[] = 'Your JSSAA membership application has not been approved.';
            if ($note !== '') {
                $lines[] = "Reason: {$note}";
            }
        } else {
            $lines[] = 'About your JSSAA membership application:';
            $lines[] = $note;
        }

        $lines[] = '- JSSAA';

        return implode("\n", $lines);
    }

    private function sendSms(MembershipApplication $application, string $text): MessageDeliveryStatus
    {
        // Applicants living abroad are contacted by email only.
        if (blank($application->mobile_number) || $application->lives_abroad) {
            return MessageDeliveryStatus::Skipped;
        }

        return $this->sms->sendSms($application->mobile_number, $text)
            ? MessageDeliveryStatus::Sent
            : MessageDeliveryStatus::Failed;
    }

    private function sendEmail(MembershipApplication $application, ApplicantMessageKind $kind, string $text): MessageDeliveryStatus
    {
        if (blank($application->email)) {
            return MessageDeliveryStatus::Skipped;
        }

        $subject = $kind === ApplicantMessageKind::Rejection
            ? 'Your JSSAA membership application'
            : 'About your JSSAA membership application';

        try {
            Mail::to($application->email)->send(new ApplicantMessageMail($subject, $text));
        } catch (Throwable $e) {
            report($e);

            return MessageDeliveryStatus::Failed;
        }

        return MessageDeliveryStatus::Sent;
    }
}
