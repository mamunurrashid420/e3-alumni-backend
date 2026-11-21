<?php

use App\Channels\SmsChannel;
use App\Models\User;
use App\Notifications\PasswordResetCodeSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

const GENERIC_FORGOT_RESPONSE = ['message' => 'If an account matches, a code has been sent to its registered phone or email.'];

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

it('limits forgot-password to 20 requests per hour per ip', function () {
    foreach (range(1, 20) as $i) {
        $this->postJson('/api/forgot-password', ['email_or_phone' => sprintf('019900000%02d', $i)])->assertOk();
    }

    $this->postJson('/api/forgot-password', ['email_or_phone' => '01990000021'])->assertStatus(429);
});

/**
 * Request a reset code for the user and return the code that was texted.
 */
function requestResetCode(User $user): string
{
    test()->postJson('/api/forgot-password', ['email_or_phone' => $user->phone])->assertOk();

    return Notification::sent($user, PasswordResetCodeSms::class)->last()->code;
}

/**
 * @return array<string, string>
 */
function resetPayload(User $user, string $code, string $password = 'newpass123'): array
{
    return [
        'email_or_phone' => $user->phone,
        'code' => $code,
        'password' => $password,
        'password_confirmation' => $password,
    ];
}

function wrongCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

it('resets the password with a valid code and revokes all tokens', function () {
    $user = member();
    $user->createToken('a');
    $user->createToken('b');
    $code = requestResetCode($user);

    $this->postJson('/api/reset-password', resetPayload($user, $code))
        ->assertOk()
        ->assertJson(['message' => 'Your password has been reset. You can now log in.']);

    $user->refresh();
    expect(Hash::check('newpass123', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->passwordResetCode)->toBeNull();
});

it('rejects a wrong code with the generic error', function () {
    $user = member();
    $oldHash = $user->password;
    $code = requestResetCode($user);

    $this->postJson('/api/reset-password', resetPayload($user, wrongCode($code)))
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The code is invalid or has expired.');

    expect($user->fresh()->password)->toBe($oldHash)
        ->and($user->fresh()->passwordResetCode->attempts)->toBe(1);
});

it('rejects an expired code', function () {
    $user = member();
    $code = requestResetCode($user);

    $this->travel(11)->minutes();

    $this->postJson('/api/reset-password', resetPayload($user, $code))
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The code is invalid or has expired.');
});

it('deletes the code after 5 wrong attempts', function () {
    $user = member();
    $code = requestResetCode($user);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/reset-password', resetPayload($user, wrongCode($code)))->assertUnprocessable();
    }

    expect($user->fresh()->passwordResetCode)->toBeNull();

    $this->postJson('/api/reset-password', resetPayload($user, $code))
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The code is invalid or has expired.');
});

it('does not accept one member\'s code for another', function () {
    $a = member();
    $b = member();
    $codeA = requestResetCode($a);
    $codeB = requestResetCode($b);

    if ($codeA === $codeB) {
        $this->markTestSkipped('Both members drew the same random code.');
    }

    $this->postJson('/api/reset-password', resetPayload($b, $codeA))
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The code is invalid or has expired.');
});

it('stops accepting the old code after a new one is requested', function () {
    $user = member();
    $oldCode = requestResetCode($user);
    $this->travel(121)->seconds();
    $newCode = requestResetCode($user);

    if ($oldCode === $newCode) {
        $this->markTestSkipped('Both requests drew the same random code.');
    }

    $this->postJson('/api/reset-password', resetPayload($user, $oldCode))->assertUnprocessable();
    $this->postJson('/api/reset-password', resetPayload($user, $newCode))->assertOk();
});

it('rejects an unknown account with the same generic error', function () {
    $this->postJson('/api/reset-password', [
        'email_or_phone' => '01999999999',
        'code' => '123456',
        'password' => 'newpass123',
        'password_confirmation' => 'newpass123',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The code is invalid or has expired.');
});

it('requires a confirmed password of at least 8 characters', function (string $password, string $confirmation) {
    $user = member();
    $code = requestResetCode($user);

    $this->postJson('/api/reset-password', array_merge(resetPayload($user, $code), [
        'password' => $password,
        'password_confirmation' => $confirmation,
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect($user->fresh()->passwordResetCode)->not->toBeNull();
})->with([
    'too short' => ['short1', 'short1'],
    'not confirmed' => ['newpass123', 'different123'],
]);

it('limits reset-password to 10 requests per hour per ip', function () {
    $payload = [
        'email_or_phone' => '01999999999',
        'code' => '123456',
        'password' => 'newpass123',
        'password_confirmation' => 'newpass123',
    ];

    foreach (range(1, 10) as $i) {
        $this->postJson('/api/reset-password', $payload)->assertUnprocessable();
    }

    $this->postJson('/api/reset-password', $payload)->assertStatus(429);
});

it('refuses even the right code once 5 wrong attempts are recorded', function () {
    $user = member();
    $oldHash = $user->password;
    $code = requestResetCode($user);
    $user->passwordResetCode()->update(['attempts' => 5]);

    $this->postJson('/api/reset-password', resetPayload($user, $code))
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'The code is invalid or has expired.');

    expect($user->fresh()->password)->toBe($oldHash)
        ->and($user->fresh()->passwordResetCode)->toBeNull();
});
