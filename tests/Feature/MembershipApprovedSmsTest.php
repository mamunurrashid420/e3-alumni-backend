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
