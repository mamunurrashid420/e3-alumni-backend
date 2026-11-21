<?php

namespace App\Enums;

/**
 * Outcome of sending one message over one channel (SMS or email).
 */
enum MessageDeliveryStatus: string
{
    case Sent = 'SENT';
    case Failed = 'FAILED';

    /** Nothing to send to: the applicant gave no email, or no mobile number. */
    case Skipped = 'SKIPPED';
}
