<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/**
 * @return array<string, string>
 */
function changePasswordPayload(string $current = 'oldpass12', string $new = 'newpass123'): array
{
    return [
        'current_password' => $current,
        'password' => $new,
        'password_confirmation' => $new,
    ];
}

it('changes the password and keeps only the current token', function () {
    $user = User::factory()->member()->create(['password' => Hash::make('oldpass12')]);
    $current = $user->createToken('current')->plainTextToken;
    $user->createToken('other');

    $this->withToken($current)
        ->putJson('/api/user/password', changePasswordPayload())
        ->assertOk()
        ->assertJson(['message' => 'Your password has been changed.']);

    expect(Hash::check('newpass123', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->pluck('name')->all())->toBe(['current']);
});

it('rejects a wrong current password', function () {
    $user = User::factory()->member()->create(['password' => Hash::make('oldpass12')]);
    $token = $user->createToken('current')->plainTextToken;

    $this->withToken($token)
        ->putJson('/api/user/password', changePasswordPayload('wrongpass'))
        ->assertUnprocessable()
        ->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');

    expect(Hash::check('oldpass12', $user->fresh()->password))->toBeTrue();
});

it('requires a confirmed new password of at least 8 characters', function () {
    $user = User::factory()->member()->create(['password' => Hash::make('oldpass12')]);
    $token = $user->createToken('current')->plainTextToken;

    $this->withToken($token)
        ->putJson('/api/user/password', changePasswordPayload('oldpass12', 'short1'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

it('requires authentication to change the password', function () {
    $this->putJson('/api/user/password', changePasswordPayload())->assertUnauthorized();
});

it('limits change-password to 5 per hour per user', function () {
    $user = User::factory()->member()->create(['password' => Hash::make('oldpass12')]);
    $token = $user->createToken('current')->plainTextToken;

    foreach (range(1, 5) as $i) {
        $this->withToken($token)
            ->putJson('/api/user/password', changePasswordPayload('wrongpass'))
            ->assertUnprocessable();
    }

    $this->withToken($token)
        ->putJson('/api/user/password', changePasswordPayload('wrongpass'))
        ->assertStatus(429);
});
