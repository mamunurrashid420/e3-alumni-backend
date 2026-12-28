<?php

use App\Enums\MembershipApplicationStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Exports\MembersExport;
use App\Mail\ApplicantMessageMail;
use App\Mail\MemberMessageMail;
use App\Mail\MembershipApprovedMail;
use App\Models\MembershipApplication;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    Http::fake(['api.bdbulksms.net/*' => Http::response([['status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully']])]);
    config(['services.bdbulksms.token' => 'test-token']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function abroadApplicationPayload(array $overrides = []): array
{
    return array_merge([
        'membership_type' => 'GENERAL',
        'full_name' => 'Abroad Applicant',
        'name_bangla' => 'প্রবাসী',
        'father_name' => 'Father Name',
        'gender' => 'MALE',
        'ssc_year' => 2005,
        'present_address' => 'London',
        'permanent_address' => 'Jahapur',
        'mobile_number' => '01711111111',
        'email' => 'abroad@example.com',
        'lives_abroad' => '1',
        'foreign_phone' => '+44 7911 123456',
        'profession' => 'Engineer',
        't_shirt_size' => 'L',
        'blood_group' => 'O+',
        'payment_years' => '1',
        'payment_method' => 'BKASH',
        'photo' => UploadedFile::fake()->image('photo.jpg'),
        'signature' => UploadedFile::fake()->image('signature.png'),
    ], $overrides);
}

function abroadMember(array $attributes = []): User
{
    return User::factory()->member()->create(array_merge([
        'phone' => '01722222222',
        'email' => 'member-abroad@example.com',
        'member_id' => 'G-2005-0001',
        'lives_abroad' => true,
        'foreign_phone' => '+1 555 0100',
    ], $attributes));
}

it('stores the abroad flag and foreign number from the membership form', function () {
    $this->post('/api/membership-applications', abroadApplicationPayload(), ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.lives_abroad', true)
        ->assertJsonPath('data.foreign_phone', '+44 7911 123456');

    $this->assertDatabaseHas('membership_applications', [
        'email' => 'abroad@example.com',
        'mobile_number' => '01711111111',
        'lives_abroad' => true,
        'foreign_phone' => '+44 7911 123456',
    ]);
});

it('accepts "true" from multipart forms and allows no foreign number', function () {
    $this->post('/api/membership-applications', abroadApplicationPayload([
        'lives_abroad' => 'true',
        'foreign_phone' => '',
    ]), ['Accept' => 'application/json'])->assertSuccessful();

    $this->assertDatabaseHas('membership_applications', ['lives_abroad' => true, 'foreign_phone' => null]);
});

it('requires an email from applicants living abroad', function () {
    $this->post('/api/membership-applications', abroadApplicationPayload(['email' => '']), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'Email is required for members living abroad']);
});

it('still requires the 11-digit BD number from applicants living abroad', function () {
    $this->post('/api/membership-applications', abroadApplicationPayload(['mobile_number' => '']), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['mobile_number']);
});

it('rejects a foreign number with letters', function () {
    $this->post('/api/membership-applications', abroadApplicationPayload(['foreign_phone' => 'call me']), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['foreign_phone']);
});

it('drops the foreign number and keeps email optional when not abroad', function () {
    $this->post('/api/membership-applications', abroadApplicationPayload([
        'lives_abroad' => '0',
        'email' => '',
    ]), ['Accept' => 'application/json'])->assertSuccessful();

    $this->assertDatabaseHas('membership_applications', [
        'mobile_number' => '01711111111',
        'lives_abroad' => false,
        'foreign_phone' => null,
    ]);
});

it('copies the abroad details on approval and emails the credentials without any sms', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create([
        'email' => 'abroad@example.com',
        'mobile_number' => '01733333333',
        'lives_abroad' => true,
        'foreign_phone' => '+971 50 123 4567',
        'ssc_year' => 2005,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertSuccessful();

    $user = User::where('phone', '01733333333')->firstOrFail();
    expect($user->lives_abroad)->toBeTrue()
        ->and($user->foreign_phone)->toBe('+971 50 123 4567');

    Mail::assertSent(MembershipApprovedMail::class, fn ($mail) => $mail->hasTo('abroad@example.com'));
    Http::assertNothingSent();
});

it('resends credentials to an abroad member by email instead of sms', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = abroadMember(['password' => Hash::make('old-password')]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/members/{$member->id}/resend-sms")
        ->assertSuccessful()
        ->assertJsonPath('message', 'Credentials emailed successfully.');

    Mail::assertSent(MembershipApprovedMail::class, function (MembershipApprovedMail $mail) use ($member) {
        return $mail->hasTo($member->email) && Hash::check($mail->password, $member->fresh()->password);
    });
    Http::assertNothingSent();
});

it('keeps the old password when the credentials email fails', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = abroadMember(['password' => Hash::make('old-password')]);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/members/{$member->id}/resend-sms")
        ->assertStatus(502);

    expect(Hash::check('old-password', $member->fresh()->password))->toBeTrue();
});

it('refuses to resend to an abroad member without an email', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = abroadMember(['email' => null]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/members/{$member->id}/resend-sms")
        ->assertUnprocessable();

    Http::assertNothingSent();
});

it('emails the payment approval to an abroad member instead of texting', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = abroadMember();
    $payment = Payment::create([
        'member_id' => $member->member_id,
        'name' => $member->name,
        'address' => 'London',
        'mobile_number' => $member->phone,
        'payment_purpose' => PaymentPurpose::YearlySubscriptionGeneralMember,
        'payment_method' => 'BANK_TRANSFER',
        'payment_amount' => 500.00,
        'status' => PaymentStatus::Pending,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/payments/{$payment->id}/approve")
        ->assertSuccessful();

    Mail::assertSent(MemberMessageMail::class, fn (MemberMessageMail $mail) => $mail->hasTo($member->email)
        && str_contains($mail->messageText, 'Amount: BDT 500.00'));
    Http::assertNothingSent();
});

it('sends the password reset code to an abroad member by email', function () {
    $member = abroadMember();

    $this->postJson('/api/forgot-password', ['email_or_phone' => $member->phone])
        ->assertOk();

    $code = null;
    Mail::assertSent(MemberMessageMail::class, function (MemberMessageMail $mail) use ($member, &$code) {
        preg_match('/code is (\d{6})/', $mail->messageText, $m);
        $code = $m[1] ?? null;

        return $mail->hasTo($member->email);
    });
    Http::assertNothingSent();

    $this->postJson('/api/reset-password', [
        'email_or_phone' => $member->phone,
        'code' => $code,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertOk();

    expect(Hash::check('new-password-123', $member->fresh()->password))->toBeTrue();
});

it('sends no reset code to an abroad member without an email', function () {
    $member = abroadMember(['email' => null]);

    $this->postJson('/api/forgot-password', ['email_or_phone' => $member->phone])->assertOk();

    Mail::assertNothingSent();
    Http::assertNothingSent();
    $this->assertDatabaseCount('password_reset_codes', 0);
});

it('messages an abroad applicant by email only', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create([
        'email' => 'abroad@example.com',
        'lives_abroad' => true,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/reject", ['reason' => 'Missing proof.'])
        ->assertSuccessful()
        ->assertJsonPath('applicant_message.sms_status', 'SKIPPED')
        ->assertJsonPath('applicant_message.email_status', 'SENT');

    Mail::assertSent(ApplicantMessageMail::class);
    Http::assertNothingSent();
});

it('lets an admin mark a member as abroad, which then requires an email', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = User::factory()->member()->create(['phone' => '01744444444', 'email' => null]);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/members/{$member->id}", [
            'name' => $member->name,
            'phone' => '01744444444',
            'lives_abroad' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/members/{$member->id}", [
            'name' => $member->name,
            'email' => 'now-abroad@example.com',
            'phone' => '01744444444',
            'lives_abroad' => true,
            'foreign_phone' => '+61 400 000 000',
        ])
        ->assertSuccessful()
        ->assertJsonPath('lives_abroad', true)
        ->assertJsonPath('foreign_phone', '+61 400 000 000');
});

it('keeps the abroad details when an edit leaves them out', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = abroadMember();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/members/{$member->id}", [
            'name' => 'Renamed',
            'email' => $member->email,
            'phone' => $member->phone,
        ])
        ->assertSuccessful();

    expect($member->fresh())
        ->lives_abroad->toBeTrue()
        ->foreign_phone->toBe('+1 555 0100');
});

it('lets members set their own abroad details', function () {
    $member = abroadMember(['lives_abroad' => false, 'foreign_phone' => null]);

    $this->actingAs($member, 'sanctum')
        ->putJson('/api/user', [
            'name' => $member->name,
            'email' => $member->email,
            'phone' => $member->phone,
            'lives_abroad' => true,
            'foreign_phone' => '+44 20 7946 0000',
        ])
        ->assertSuccessful();

    expect($member->fresh())
        ->lives_abroad->toBeTrue()
        ->foreign_phone->toBe('+44 20 7946 0000');
});

it('clears the foreign number when an admin un-ticks abroad on an application', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create([
        'email' => 'abroad@example.com',
        'lives_abroad' => true,
        'foreign_phone' => '+44 7911 123456',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", ['lives_abroad' => false])
        ->assertSuccessful();

    expect($application->fresh())
        ->lives_abroad->toBeFalse()
        ->foreign_phone->toBeNull()
        ->status->toBe(MembershipApplicationStatus::Pending);
});

it('exports the abroad columns for members and applications', function () {
    $admin = User::factory()->superAdmin()->create();
    abroadMember();

    $this->actingAs($admin, 'sanctum')->get('/api/members/export')->assertSuccessful();
    $this->actingAs($admin, 'sanctum')->get('/api/membership-applications/export')->assertSuccessful();

    expect((new MembersExport(User::query()))->headings())->toContain('Lives Abroad', 'Foreign Number');
});
