<?php

namespace App\Notifications;

use App\Channels\SmsChannel;
use Illuminate\Notifications\Notification;

/**
 * Texts a password reset code. Sent synchronously and only over SMS, so the code is never stored or queued.
 */
class PasswordResetCodeSms extends Notification
{
    public function __construct(public string $code) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        return "Your Jahapur Alumni password reset code is {$this->code}. It expires in 10 minutes. Do not share this code.";
    }
}
