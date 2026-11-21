<?php

namespace App\Enums;

/**
 * Why an admin wrote to a membership applicant.
 */
enum ApplicantMessageKind: string
{
    /** A note while the application is open: missing documents, a question, an update. */
    case Info = 'INFO';

    /** Sent when the application is rejected. */
    case Rejection = 'REJECTION';
}
