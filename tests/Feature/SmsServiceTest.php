<?php

use App\Services\SmsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config(['services.bdbulksms.token' => 'secret-token']);
    Log::spy();
});

/**
 * The provider answers HTTP 200 even when it refuses a message; only `status` tells them apart.
 *
 * @param  array<int, array<string, string>>|string  $body
 */
function fakeSmsReply(array|string $body, int $status = 200): void
{
    Http::fake(['api.bdbulksms.net/*' => Http::response($body, $status)]);
}

it('counts a message as sent when the provider says SENT', function () {
    fakeSmsReply([[
        'to' => '+8801711111111',
        'message' => 'Password: hunter2',
        'status' => 'SENT',
        'statusmsg' => 'SMS Sent Successfully To +8801711111111',
    ]]);

    expect(app(SmsService::class)->sendSms('01711111111', 'Password: hunter2'))->toBeTrue();

    // The reply repeats the message text, which can hold a password.
    Log::shouldHaveReceived('info')->once()->withArgs(
        fn (string $message, array $context) => ! str_contains(json_encode($context), 'hunter2')
    );
    Log::shouldNotHaveReceived('error');
});

it('counts a refused message as failed and logs the reason without the token', function () {
    fakeSmsReply([['token' => 'secret-token', 'status' => 'FAILED', 'statusmsg' => 'Invalid Token secret-token']]);

    expect(app(SmsService::class)->sendSms('01711111111', 'Hello'))->toBeFalse();

    Log::shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context) => str_contains(json_encode($context), 'Invalid Token')
            && ! str_contains(json_encode($context), 'secret-token')
    );
    Log::shouldNotHaveReceived('info');
});

it('counts the send as failed when any recipient is refused', function () {
    fakeSmsReply([
        ['to' => '+8801711111111', 'status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully To +8801711111111'],
        ['to' => '+880123', 'status' => 'FAILED', 'statusmsg' => '+880123 Invalid Number'],
    ]);

    expect(app(SmsService::class)->sendSms('01711111111,123', 'Hello'))->toBeFalse();
});

it('counts a reply it does not understand as failed', function (array|string $body, int $status) {
    fakeSmsReply($body, $status);

    expect(app(SmsService::class)->sendSms('01711111111', 'Hello'))->toBeFalse();
    Log::shouldHaveReceived('error')->once();
})->with([
    'plain text' => ['ok', 200],
    'empty body' => ['', 200],
    'empty list' => [[], 200],
    'no status' => [[['to' => '+8801711111111']], 200],
    'server error' => [[['status' => 'SENT']], 500],
]);

it('counts a connection problem as failed', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    expect(app(SmsService::class)->sendSms('01711111111', 'Hello'))->toBeFalse();
});
