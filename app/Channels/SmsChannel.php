<?php

namespace App\Channels;

use App\Services\SmsService;
use Illuminate\Notifications\Notification;

class SmsChannel
{
    public function __construct(
        protected SmsService $smsService
    ) {}

    /**
     * Send the given notification.
     *
     * @param  mixed  $notifiable
     * @return void
     */
    public function send($notifiable, Notification $notification)
    {
        if (! method_exists($notification, 'toSms')) {
            return;
        }

        // Members living abroad are reached by email only.
        if (method_exists($notifiable, 'receivesSms') && ! $notifiable->receivesSms()) {
            return;
        }

        $message = $notification->toSms($notifiable);
        $to = $notifiable->routeNotificationFor('sms', $notification) ?: $notifiable->phone;

        if ($to && $message) {
            $this->smsService->sendSms($to, $message);
        }
    }
}
