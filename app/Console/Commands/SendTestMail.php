<?php

namespace App\Console\Commands;

use App\Mail\ApplicantMessageMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendTestMail extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mail:test {to : Address to send the test email to}';

    /**
     * @var string
     */
    protected $description = 'Send a test email with the current MAIL_* settings and report any error';

    public function handle(): int
    {
        $to = (string) $this->argument('to');
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error("'{$to}' is not an email address.");

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');
        $this->line("Mailer: {$mailer}, from: ".config('mail.from.address'));

        try {
            Mail::to($to)->send(new ApplicantMessageMail(
                'JSSAA test email',
                "This is a test email from the JSSAA website.\nIf you can read this, email sending works.",
            ));
        } catch (Throwable $e) {
            $this->error('Sending failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($mailer === 'log') {
            $this->warn('MAIL_MAILER is "log": the email was written to storage/logs/laravel.log, not sent.');
        } else {
            $this->info("Sent to {$to}. Check the inbox (and spam folder).");
        }

        return self::SUCCESS;
    }
}
