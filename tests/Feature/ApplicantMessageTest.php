<?php

use App\Enums\MembershipApplicationStatus;
use App\Mail\ApplicantMessageMail;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\MembershipApprovedSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    Http::fake(['api.bdbulksms.net/*' => Http::response([['status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully']])]);
    config(['services.bdbulksms.token' => 'test-token']);
});

it('rejects an application and tells the applicant why by sms and email', function () {
    $admin = User::factory()->superAdmin()->create(['name' => 'Admin One']);
    $application = MembershipApplication::factory()->pending()->create([
        'full_name' => 'Rahim Uddin',
        'email' => 'rahim@example.com',
        'mobile_number' => '01711111111',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/reject", ['reason' => 'The SSC certificate is unreadable.'])
        ->assertSuccessful()
        ->assertJsonPath('application.status', 'REJECTED')
        ->assertJsonPath('applicant_message.kind', 'REJECTION')
        ->assertJsonPath('applicant_message.sms_status', 'SENT')
        ->assertJsonPath('applicant_message.email_status', 'SENT')
        ->assertJsonPath('applicant_message.sent_by', 'Admin One');

    Http::assertSent(fn ($request) => $request['to'] === '01711111111'
        && str_contains($request['message'], 'Dear Rahim Uddin')
        && str_contains($request['message'], 'has not been approved')
        && str_contains($request['message'], 'Reason: The SSC certificate is unreadable.'));
    Mail::assertSent(ApplicantMessageMail::class, fn (ApplicantMessageMail $mail) => $mail->hasTo('rahim@example.com')
        && str_contains($mail->messageText, 'Reason: The SSC certificate is unreadable.'));

    expect($application->messages()->count())->toBe(1);
});

it('rejects without a reason and still sends the standard notice', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create(['email' => null, 'mobile_number' => '01711111111']);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/reject")
        ->assertSuccessful()
        ->assertJsonPath('applicant_message.sms_status', 'SENT')
        ->assertJsonPath('applicant_message.email_status', 'SKIPPED');

    $body = $application->messages()->value('body');
    expect($body)->toContain('has not been approved')->not->toContain('Reason:');
    Mail::assertNothingSent();
});

it('can reject quietly without messaging the applicant', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/reject", ['notify' => false])
        ->assertSuccessful()
        ->assertJsonPath('applicant_message', null);

    expect($application->fresh()->status)->toBe(MembershipApplicationStatus::Rejected);
    expect($application->messages()->count())->toBe(0);
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

it('sends an information message without changing the status', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create([
        'full_name' => 'Karim',
        'email' => 'karim@example.com',
        'mobile_number' => '01722222222',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/messages", ['body' => 'Please send a clearer photo.'])
        ->assertCreated()
        ->assertJsonPath('data.kind', 'INFO')
        ->assertJsonPath('data.sms_status', 'SENT')
        ->assertJsonPath('data.email_status', 'SENT');

    expect($application->fresh()->status)->toBe(MembershipApplicationStatus::Pending);
    Http::assertSent(fn ($request) => str_contains($request['message'], 'Please send a clearer photo.'));
    Mail::assertSent(ApplicantMessageMail::class, fn (ApplicantMessageMail $mail) => $mail->hasTo('karim@example.com')
        && $mail->subjectLine === 'About your JSSAA membership application');
});

it('lists messages newest first', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create();

    $this->actingAs($admin, 'sanctum')->postJson("/api/membership-applications/{$application->id}/messages", ['body' => 'First']);
    $this->travel(1)->minutes();
    $this->actingAs($admin, 'sanctum')->postJson("/api/membership-applications/{$application->id}/messages", ['body' => 'Second']);

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}/messages")
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');

    expect($response->json('data.0.body'))->toContain('Second');
    expect($response->json('data.1.body'))->toContain('First');
});

it('records a failed sms and a failed email without failing the request', function () {
    config(['services.bdbulksms.token' => null]);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP connection refused'));

    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create(['email' => 'a@example.com', 'mobile_number' => '01733333333']);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/messages", ['body' => 'Hello'])
        ->assertCreated()
        ->assertJsonPath('data.sms_status', 'FAILED')
        ->assertJsonPath('data.email_status', 'FAILED');
});

it('validates the message body', function (array $payload) {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/messages", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
})->with([
    'missing' => [[]],
    'too long' => [['body' => str_repeat('a', 501)]],
]);

it('limits the rejection reason length', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/reject", ['reason' => str_repeat('a', 501)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    expect($application->fresh()->status)->toBe(MembershipApplicationStatus::Pending);
});

it('does not let members message applicants', function () {
    $member = User::factory()->member()->create();
    $application = MembershipApplication::factory()->pending()->create();

    $this->actingAs($member, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/messages", ['body' => 'Hi'])
        ->assertForbidden();
    $this->actingAs($member, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}/messages")
        ->assertForbidden();
});

it('still sends the approval sms when the approval email fails', function () {
    Notification::fake();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP connection refused'));

    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create([
        'email' => 'new@example.com',
        'mobile_number' => '01744444444',
        'ssc_year' => 2010,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertSuccessful();

    $user = User::where('email', 'new@example.com')->firstOrFail();
    Notification::assertSentTo($user, MembershipApprovedSms::class);
    expect($application->fresh()->status)->toBe(MembershipApplicationStatus::Approved);
});
