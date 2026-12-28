<?php

namespace App\Notifications;

use App\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MembershipApprovedSms extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public string $password,
        public string $memberId
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', SmsChannel::class];
    }

    /**
     * Get the SMS representation of the notification.
     */
    public function toSms(object $notifiable): string
    {
        $message = "Congratulations! Your membership application has been approved.\n";
        $message .= "Member ID: {$this->memberId}\n";
        $message .= "Password: {$this->password}";

        $site = rtrim((string) config('app.frontend_url'), '/');

        return $site === '' ? $message : $message."\nLogin at: ".$site;
    }

    /**
     * Get the array representation of the notification. This is stored in the database, so it leaves the password out.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $message = "Your membership application has been approved!\n\n";
        $message .= "Member ID: {$this->memberId}\n\n";
        $message .= 'Your password was sent to you separately.';

        return [
            'type' => 'membership_approved',
            'member_id' => $this->memberId,
            'message' => $message,
        ];
    }
}
