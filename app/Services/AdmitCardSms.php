<?php

namespace App\Services;

use App\Enums\MessageDeliveryStatus;
use App\Models\ScholarshipApplication;
use Illuminate\Support\Facades\Log;

/**
 * Texts an applicant the private link to their admit card.
 *
 * Sent right away rather than queued, because production has no queue worker.
 */
class AdmitCardSms
{
    public function __construct(private readonly SmsService $sms) {}

    public function send(ScholarshipApplication $application): MessageDeliveryStatus
    {
        if (! $application->hasAdmitCard()) {
            return MessageDeliveryStatus::Skipped;
        }

        $site = rtrim((string) config('app.frontend_url'), '/');
        if ($site === '') {
            Log::error('Admit card SMS not sent: FRONTEND_URL is not set.');

            return MessageDeliveryStatus::Failed;
        }

        $link = $site.'/admit-card/'.$application->ensureAdmitCardToken();

        // Plain English only, and no name: one Bangla letter would split the text into several paid parts.
        $sent = $this->sms->sendSms($application->applicant_phone, sprintf(
            "JSSAA scholarship exam: you are approved.\nRoll No: %s\nAdmit card: %s",
            str_pad((string) $application->roll_number, 4, '0', STR_PAD_LEFT),
            $link,
        ));

        if (! $sent) {
            return MessageDeliveryStatus::Failed;
        }

        $application->admit_card_sms_sent_at = now();
        $application->save();

        return MessageDeliveryStatus::Sent;
    }
}
