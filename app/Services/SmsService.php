<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    protected string $token;

    protected string $url = 'https://api.bdbulksms.net/api.php?json';

    public function __construct()
    {
        $this->token = (string) config('services.bdbulksms.token');
    }

    /**
     * Send an SMS using bdbulksms.net API.
     *
     * @param  string  $to  Recipient phone number(s)
     * @param  string  $message  The message content
     * @return bool Whether the provider accepted it for every recipient (not proof that the phone received it)
     */
    public function sendSms(string $to, string $message): bool
    {
        if (empty($this->token)) {
            Log::error('SMS token is not configured.');

            return false;
        }

        try {
            $data = [
                'to' => $to,
                'message' => $message,
                'token' => $this->token,
            ];

            // Using cURL as requested in the sample, but via Laravel's Http facade for better testability and cleaner code
            // The sample provided used http_build_query which is a POST with application/x-www-form-urlencoded
            $response = Http::asForm()
                ->withOptions([
                    'verify' => false, // As per sample sample CURLOPT_SSL_VERIFYPEER => 0
                ])
                ->post($this->url, $data);

            // The provider answers HTTP 200 even when it refuses a message, so only `status` can be trusted.
            // Its reply repeats the message text (which can hold a password) and the token: log neither.
            $replies = $response->collect();
            $context = [
                'to' => $to,
                'http_status' => $response->status(),
                'reason' => $this->withoutToken($replies->pluck('statusmsg')->filter()->implode('; ')),
            ];

            if ($response->successful() && $replies->isNotEmpty() && $replies->every(fn ($reply) => data_get($reply, 'status') === 'SENT')) {
                Log::info('SMS sent successfully.', $context);

                return true;
            }

            Log::error('SMS sending failed.', $context);

            return false;
        } catch (\Exception $e) {
            Log::error('SMS service error: '.$e->getMessage(), [
                'to' => $to,
                'exception' => $e,
            ]);

            return false;
        }
    }

    private function withoutToken(string $text): string
    {
        return str_replace($this->token, '[token]', $text);
    }
}
