<?php

use App\Channels\SmsChannel;
use App\Models\User;
use App\Notifications\PasswordResetCodeSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

const GENERIC_FORGOT_RESPONSE = ['message' => 'If an account matches, a code has been sent to its registered phone.'];

beforeEach(function () {
    Notification::fake();
});

/**
 * Create a member with a unique phone number.
 *
 * @param  array<string, mixed>  $attributes
 */
function member(array $attributes = []): User
{
    static $n = 0;
    $n++;

    return User::factory()->member()->create(array_merge([
        'phone' => sprintf('0170%07d', $n),
    ], $attributes));
}

it('sends a 6-digit code by sms to a member found by phone', function () {
    $user = member();

    $this->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])
        ->assertOk()
        ->assertExactJson(GENERIC_FORGOT_RESPONSE);

    Notification::assertSentTo($user, PasswordResetCodeSms::class, function (PasswordResetCodeSms $n) use ($user) {
        return preg_match('/^\d{6}$/', $n->code) === 1
            && Hash::check($n->code, $user->fresh()->passwordResetCode->code_hash)
            && $n->toSms($user) === "Your Jahapur Alumni password reset code is {$n->code}. It expires in 10 minutes. Do not share this code."
            && $n->via($user) === [SmsChannel::class];
    });

    $expiresAt = $user->fresh()->passwordResetCode->expires_at;
    expect($expiresAt->between(now()->addMinutes(9), now()->addMinutes(10)))->toBeTrue();
});

it('finds a member by email and sends the code to their phone', function () {
    $user = member(['email' => 'member@example.com']);

    $this->postJson('/api/forgot-password', ['email_or_phone' => 'member@example.com'])
        ->assertOk()
        ->assertExactJson(GENERIC_FORGOT_RESPONSE);

    Notification::assertSentToTimes($user, PasswordResetCodeSms::class, 1);
    expect($user->fresh()->passwordResetCode)->not->toBeNull();
});

it('returns the same response and sends nothing for an unknown account', function () {
    $this->postJson('/api/forgot-password', ['email_or_phone' => '01999999999'])
        ->assertOk()
        ->assertExactJson(GENERIC_FORGOT_RESPONSE);

    Notification::assertNothingSent();
});

it('sends nothing to accounts that cannot reset by sms', function (Closure $makeUser, string $identifier) {
    $makeUser();

    $this->postJson('/api/forgot-password', ['email_or_phone' => $identifier])
        ->assertOk()
        ->assertExactJson(GENERIC_FORGOT_RESPONSE);

    Notification::assertNothingSent();
    $this->assertDatabaseCount('password_reset_codes', 0);
})->with([
    'disabled member' => [fn () => member(['phone' => '01811111111', 'disabled_at' => now()]), '01811111111'],
    'super admin' => [fn () => User::factory()->superAdmin()->create(['phone' => '01822222222']), '01822222222'],
    'member without phone' => [fn () => member(['phone' => null, 'email' => 'nophone@example.com']), 'nophone@example.com'],
]);

it('sends at most one code per 2 minutes per account', function () {
    $user = member();

    $this->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])->assertOk();
    $this->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])
        ->assertOk()
        ->assertExactJson(GENERIC_FORGOT_RESPONSE);

    Notification::assertSentToTimes($user, PasswordResetCodeSms::class, 1);

    $this->travel(121)->seconds();
    $this->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])->assertOk();

    Notification::assertSentToTimes($user, PasswordResetCodeSms::class, 2);
});

it('sends at most 3 codes per hour and 5 per day per account', function () {
    $user = member();
    $send = function () use ($user) {
        $this->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])
            ->assertOk()
            ->assertExactJson(GENERIC_FORGOT_RESPONSE);
        $this->travel(121)->seconds();
    };

    $send();
    $send();
    $send();
    $send();
    Notification::assertSentToTimes($user, PasswordResetCodeSms::class, 3);

    $this->travel(1)->hours();
    $send();
    $send();
    Notification::assertSentToTimes($user, PasswordResetCodeSms::class, 5);

    $send();
    Notification::assertSentToTimes($user, PasswordResetCodeSms::class, 5);
});

it('limits forgot-password to 5 requests per hour per ip', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/forgot-password', ['email_or_phone' => "0199000000{$i}"])->assertOk();
    }

    $this->postJson('/api/forgot-password', ['email_or_phone' => '01990000006'])->assertStatus(429);
});
