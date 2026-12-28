<?php

use App\Models\User;
use App\Notifications\MembershipApprovedSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('texts the member their password without writing it to the log', function () {
    config(['services.bdbulksms.token' => 'test-token']);
    // The provider's real reply repeats the message text.
    Http::fake(['api.bdbulksms.net/*' => fn ($request) => Http::response([
        ['message' => $request['message'], 'status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully'],
    ])]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.json_encode($event->context);
    });

    User::factory()->create(['phone' => '01711111111'])
        ->notify(new MembershipApprovedSms('hunter2-secret', 'G-2020-0001'));

    Http::assertSent(fn ($request) => $request['to'] === '01711111111'
        && str_contains($request['message'], 'Password: hunter2-secret'));
    expect($logged)->not->toBeEmpty()
        ->and(implode("\n", $logged))->not->toContain('hunter2-secret');
});

it('links to the site address from config, which still works when config is cached', function () {
    config(['app.frontend_url' => 'https://site.test/']);

    expect((new MembershipApprovedSms('hunter2-secret', 'G-2020-0001'))->toSms(new User))
        ->toEndWith('Login at: https://site.test');

    config(['app.frontend_url' => null]);

    expect((new MembershipApprovedSms('hunter2-secret', 'G-2020-0001'))->toSms(new User))
        ->toEndWith('Password: hunter2-secret');
});

it('keeps a record of the approval without the password', function () {
    Http::fake(['api.bdbulksms.net/*' => Http::response([['status' => 'SENT']])]);
    $member = User::factory()->create(['phone' => '01711111111']);

    $member->notify(new MembershipApprovedSms('hunter2-secret', 'G-2020-0001'));

    $record = $member->notifications()->sole();
    expect($record->data['member_id'])->toBe('G-2020-0001')
        ->and(json_encode($record->data))->not->toContain('hunter2-secret');
});
