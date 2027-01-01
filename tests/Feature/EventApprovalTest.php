<?php

use App\Enums\EventRegistrationStatus;
use App\Mail\MemberMessageMail;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SmsRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    config(['services.bdbulksms.token' => 'test-token', 'app.frontend_url' => 'https://jssalumni.org/']);
    Http::preventStrayRequests();
    $this->smsReply = [['status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully']];
    Http::fake(['api.bdbulksms.net/*' => fn () => Http::response($this->smsReply)]);
    $this->admin = User::factory()->superAdmin()->create();
    $this->event = Event::factory()->open()->create(['title' => 'Grand Reunion', 'card_title' => 'REUNION -2027', 'photo_card_design' => 'events/photo-cards/d.png']);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function eventGuest(Event $event, array $overrides = []): EventRegistration
{
    return EventRegistration::create($overrides + [
        'event_id' => $event->id, 'name' => 'রহিম উদ্দিন', 'phone' => '01711111111', 'email' => 'rahim@example.com', 'registered_at' => now(),
    ]);
}

function reviewUrl(EventRegistration $registration, string $action): string
{
    return "/api/events/{$registration->event_id}/registrations/{$registration->id}/{$action}";
}

it('approves a registration and sends both links by SMS and email', function () {
    $registration = eventGuest($this->event);
    expect($registration->fresh()->status)->toBe(EventRegistrationStatus::Pending);

    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'approve'))
        ->assertOk()
        ->assertJsonPath('sms_status', 'SENT')
        ->assertJsonPath('email_status', 'SENT')
        ->assertJsonPath('data.status', 'APPROVED')
        ->assertJsonMissingPath('data.card_token');

    $registration->refresh();
    $token = $registration->card_token;
    expect($token)->toHaveLength(12)
        ->and($registration->reviewed_by)->toBe($this->admin->id)
        ->and($registration->approval_sms_sent_at)->not->toBeNull()
        ->and($registration->approval_email_sent_at)->not->toBeNull();

    $text = "JSSAA: Registration approved for REUNION -2027\nEvent card: https://jssalumni.org/e/{$token}\nPhoto card: https://jssalumni.org/p/{$token}";
    expect(strlen($text))->toBeLessThanOrEqual(160);
    Http::assertSentCount(1);
    Http::assertSent(fn (SmsRequest $r) => $r['to'] === '01711111111' && $r['message'] === $text);
    Mail::assertSent(MemberMessageMail::class, fn (MemberMessageMail $mail) => $mail->hasTo('rahim@example.com')
        && str_contains($mail->render(), "https://jssalumni.org/p/{$token}") && str_contains($mail->render(), 'রহিম উদ্দিন'));
});

it('keeps the SMS to one part whatever the event is called', function (string $title, string $start) {
    $this->event->update(['card_title' => $title]);
    $registration = eventGuest($this->event);

    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'approve'))->assertOk();

    $token = $registration->fresh()->card_token;
    Http::assertSent(fn (SmsRequest $r) => strlen($r['message']) <= 160
        && str_starts_with($r['message'], $start)
        && str_ends_with($r['message'], "\nPhoto card: https://jssalumni.org/p/{$token}")
        && mb_check_encoding($r['message'], 'ASCII'));
})->with([
    'long' => ['Reunion-2027 of ex-students of Jahapur Secondary School by JSSAA', "JSSAA: Registration approved for Reunion-2027 of ex-students\n"],
    'bangla' => ['পুনর্মিলনী ২০২৭', "JSSAA: Event registration approved.\n"],
]);

it('leaves out the photo card link when the event has no design', function () {
    $this->event->update(['photo_card_design' => null]);
    $registration = eventGuest($this->event);

    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'approve'))->assertOk();

    Http::assertSent(fn (SmsRequest $r) => str_contains($r['message'], '/e/') && ! str_contains($r['message'], 'Photo card'));
});

it('emails members living abroad instead of texting them', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-1', 'lives_abroad' => true, 'email' => 'far@example.com']);
    $registration = eventGuest($this->event, ['user_id' => $member->id, 'email' => null]);

    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'approve'))
        ->assertJsonPath('sms_status', 'SKIPPED')->assertJsonPath('email_status', 'SENT');

    Http::assertNothingSent();
    Mail::assertSent(MemberMessageMail::class, fn (MemberMessageMail $mail) => $mail->hasTo('far@example.com'));
});

it('keeps the approval when the messages fail, and can send them again', function () {
    $this->smsReply = [['status' => 'FAILED', 'statusmsg' => 'Low balance']];
    $registration = eventGuest($this->event, ['email' => null]);

    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'approve'))
        ->assertOk()->assertJsonPath('sms_status', 'FAILED')->assertJsonPath('email_status', 'SKIPPED')->assertJsonPath('data.status', 'APPROVED');
    $token = $registration->fresh()->card_token;
    expect($registration->fresh()->approval_sms_sent_at)->toBeNull();

    $this->smsReply = [['status' => 'SENT']];
    $this->postJson(reviewUrl($registration, 'message'))->assertOk()->assertJsonPath('sms_status', 'SENT');
    expect($registration->fresh()->card_token)->toBe($token)
        ->and($registration->fresh()->approval_sms_sent_at)->not->toBeNull();
});

it('does not send twice when approved twice', function () {
    $registration = eventGuest($this->event);
    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'approve'))->assertOk();
    $this->postJson(reviewUrl($registration, 'approve'))->assertUnprocessable();

    Http::assertSentCount(1);
});

it('rejects without a message, and the links stop working', function () {
    $registration = eventGuest($this->event);
    $this->actingAs($this->admin, 'sanctum')->postJson(reviewUrl($registration, 'message'))->assertUnprocessable();
    $this->postJson(reviewUrl($registration, 'approve'))->assertOk();
    $token = $registration->fresh()->card_token;
    $this->getJson("/api/event-cards/{$token}")->assertOk();

    $this->postJson(reviewUrl($registration, 'reject'), ['rejected_reason' => 'Payment not found'])
        ->assertOk()->assertJsonPath('data.status', 'REJECTED')->assertJsonPath('data.rejected_reason', 'Payment not found')
        ->assertJsonPath('sms_status', null);

    $this->getJson("/api/event-cards/{$token}")->assertNotFound();
    Http::assertSentCount(1);

    $this->postJson(reviewUrl($registration, 'approve'))->assertOk()->assertJsonPath('data.rejected_reason', null);
    $this->getJson("/api/event-cards/{$token}")->assertOk();
});

it('is for admins only and checks the event', function () {
    $registration = eventGuest($this->event);
    $other = Event::factory()->create();

    $this->postJson(reviewUrl($registration, 'approve'))->assertUnauthorized();
    $this->actingAs(User::factory()->member()->create(), 'sanctum');
    foreach (['approve', 'reject', 'message'] as $action) {
        $this->postJson(reviewUrl($registration, $action))->assertForbidden();
    }
    $this->postJson("/api/events/{$this->event->id}/photo-card-design")->assertForbidden();

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/events/{$other->id}/registrations/{$registration->id}/approve")->assertNotFound();
    expect($registration->fresh()->status)->toBe(EventRegistrationStatus::Pending);
});

it('filters registrations by status and counts each status', function () {
    eventGuest($this->event);
    eventGuest($this->event, ['status' => EventRegistrationStatus::Approved, 'name' => 'Approved One']);

    $this->actingAs($this->admin, 'sanctum')->getJson("/api/events/{$this->event->id}/registrations?status=APPROVED")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Approved One')
        ->assertJsonPath('status_counts', ['PENDING' => 1, 'APPROVED' => 1, 'REJECTED' => 0]);
});

it('shows a member their status, and the card code only once approved', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-1']);
    $registration = eventGuest($this->event, ['user_id' => $member->id]);

    $this->getJson("/api/events/{$this->event->id}")->assertOk()->assertJsonMissingPath('data.my_registration');
    $this->actingAs($member, 'sanctum')->getJson("/api/events/{$this->event->id}")
        ->assertJsonPath('data.my_registration.status', 'PENDING')->assertJsonPath('data.my_registration.card_token', null);

    $registration->update(['status' => EventRegistrationStatus::Approved]);
    $this->getJson("/api/events/{$this->event->id}")
        ->assertJsonPath('data.my_registration.status', 'APPROVED')
        ->assertJsonPath('data.my_registration.card_token', $registration->fresh()->card_token);
});

it('gives the public card without contact details', function () {
    $registration = eventGuest($this->event, ['status' => EventRegistrationStatus::Approved]);

    $response = $this->getJson('/api/event-cards/'.$registration->ensureCardToken())
        ->assertOk()
        ->assertJsonPath('data.event.heading', 'REUNION -2027')
        ->assertJsonPath('data.has_photo_card', true);

    expect($response->getContent())->not->toContain('01711111111')->not->toContain('rahim@example.com');
    $this->getJson('/api/event-cards/wrongwrong12')->assertNotFound();
});

it('stores, serves, replaces and removes the photo card design', function () {
    $this->event->update(['photo_card_design' => null]);
    $url = "/api/events/{$this->event->id}/photo-card-design";
    $token = eventGuest($this->event, ['status' => EventRegistrationStatus::Approved])->ensureCardToken();
    $public = "/api/event-cards/{$token}/photo-card-design";

    $this->getJson($public)->assertNotFound();
    $this->actingAs($this->admin, 'sanctum');
    $this->postJson($url, ['design' => UploadedFile::fake()->create('d.pdf', 10, 'application/pdf')])->assertUnprocessable();
    $this->postJson($url, ['design' => UploadedFile::fake()->image('tiny.png', 100, 100)])->assertUnprocessable();

    $this->postJson($url, ['design' => UploadedFile::fake()->image('d.png', 800, 1000)])->assertOk()->assertJsonPath('data.has_photo_card', true);
    $first = $this->event->fresh()->photo_card_design;
    $this->get($url)->assertOk()->assertHeader('content-type', 'image/png');
    $this->get($public, ['Origin' => 'https://jssalumni.org'])->assertOk()->assertHeader('access-control-allow-origin');

    $this->postJson($url, ['design' => UploadedFile::fake()->image('d2.jpg', 800, 1000)])->assertOk();
    Storage::disk('public')->assertMissing($first);

    $this->deleteJson($url)->assertOk()->assertJsonPath('data.has_photo_card', false);
    expect(Storage::disk('public')->allFiles())->toBe([]);
    $this->getJson($public)->assertNotFound();
});

it('keeps one card code when two requests create it at the same time', function () {
    $registration = eventGuest($this->event, ['status' => 'APPROVED']);
    $sameRow = EventRegistration::findOrFail($registration->id);

    $first = $registration->ensureCardToken();

    expect($sameRow->ensureCardToken())->toBe($first)
        ->and($registration->fresh()->card_token)->toBe($first);
});

it('keeps the old photo card design when the new one could not be saved', function () {
    Storage::disk('public')->put('events/photo-cards/d.png', 'old');
    $disk = Mockery::mock(Storage::disk('public'))->makePartial();
    $disk->shouldReceive('putFileAs')->andReturn(false);
    Storage::set('public', $disk);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/events/{$this->event->id}/photo-card-design", ['design' => UploadedFile::fake()->image('new.png', 600, 600)])
        ->assertServerError();

    expect($this->event->fresh()->photo_card_design)->toBe('events/photo-cards/d.png');
    Storage::disk('public')->assertExists('events/photo-cards/d.png');
});
