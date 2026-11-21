<?php

use App\Enums\EventKind;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Open picnic with Member 500, Guest 1000, Ex-student 800 and Child (under 3) 0.
 */
function picnic(array $attributes = []): Event
{
    return Event::factory()->open()
        ->withFees(500, 1000, ['Ex-student' => 800, 'Child (under 3)' => 0])
        ->create(['kind' => EventKind::Picnic] + $attributes)
        ->fresh();
}

function feeId(Event $event, string $name): int
{
    return $event->fees->firstWhere('name', $name)->id;
}

/**
 * @param  array<string, mixed>  $profile
 */
function memberWithProfile(array $profile = ['ssc_year' => 2005]): User
{
    $member = User::factory()->member()->create(['member_id' => 'G-2005-0001']);
    MemberProfile::create(['user_id' => $member->id] + $profile);

    return $member;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function guestForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Rahim',
        'phone' => '01711111111',
        'address' => 'Jahapur',
        'ssc_jsc' => 'SSC 2005',
    ], $overrides);
}

/**
 * @return list<array{0: string, 1: int, 2: string}>
 */
function linesOf(EventRegistration $registration): array
{
    return $registration->feeLines()->get()
        ->map(fn ($line): array => [$line->name, $line->count, $line->subtotal])
        ->all();
}

it('charges a member their fee plus the people they bring', function () {
    $event = picnic();
    $member = memberWithProfile();

    $this->actingAs($member, 'sanctum')->postJson("/api/events/{$event->id}/register", [
        'ssc_jsc' => 'SSC 2005',
        'counts' => [feeId($event, 'Guest') => 2, feeId($event, 'Child (under 3)') => 1],
    ])->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->total_fees)->toBe('2500.00')
        ->and($registration->participant_fee)->toBe('500.00')
        ->and($registration->guest_count)->toBe(3)
        ->and(linesOf($registration))->toBe([
            ['Member', 1, '500.00'],
            ['Guest', 2, '2000.00'],
            ['Child (under 3)', 1, '0.00'],
        ]);
});

it('ignores a member count sent by a member', function () {
    $event = picnic();

    $this->actingAs(memberWithProfile(), 'sanctum')->postJson("/api/events/{$event->id}/register", [
        'counts' => [feeId($event, 'Member') => 5],
    ])->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect(linesOf($registration))->toBe([['Member', 1, '500.00']])
        ->and($registration->total_fees)->toBe('500.00');
});

it('charges a non-member the guest fee for themselves', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm())->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect(linesOf($registration))->toBe([['Guest', 1, '1000.00']])
        ->and($registration->total_fees)->toBe('1000.00')
        ->and($registration->participant_fee)->toBe('1000.00')
        ->and($registration->guest_count)->toBe(0);
});

it('counts the registrant inside the guest count', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'counts' => [feeId($event, 'Guest') => 3, feeId($event, 'Ex-student') => 1],
    ]))->assertCreated();

    expect(EventRegistration::firstOrFail()->total_fees)->toBe('3800.00');
});

it('rejects a guest count below one for non-members', function () {
    $event = picnic();
    $guestId = feeId($event, 'Guest');

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm(['counts' => [$guestId => 0]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["counts.{$guestId}"]);
});

it('rejects the member fee for non-members', function () {
    $event = picnic();
    $memberId = feeId($event, 'Member');

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm(['counts' => [$memberId => 1]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["counts.{$memberId}"]);
});

it('rejects a deleted fee row with a reload message', function () {
    $event = picnic();
    $exId = feeId($event, 'Ex-student');
    $event->fees()->whereKey($exId)->delete();

    $response = $this->postJson("/api/events/{$event->id}/register-guest", guestForm(['counts' => [$exId => 1]]));

    $response->assertUnprocessable()->assertJsonValidationErrors(['counts']);
    expect($response->json('errors.counts.0'))->toContain('reload');
});

it('rejects counts above 50', function () {
    $event = picnic();
    $exId = feeId($event, 'Ex-student');

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm(['counts' => [$exId => 51]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(["counts.{$exId}"]);
});

it('treats an empty count as zero', function () {
    $event = picnic();

    $this->post("/api/events/{$event->id}/register-guest", guestForm([
        'counts' => [feeId($event, 'Ex-student') => ''],
    ]), ['Accept' => 'application/json'])->assertCreated();

    expect(linesOf(EventRegistration::firstOrFail()))->toBe([['Guest', 1, '1000.00']]);
});

it('adds decimal amounts without drift', function () {
    $event = Event::factory()->open()->withFees(500, 333.33)->create(['kind' => EventKind::Picnic])->fresh();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'counts' => [feeId($event, 'Guest') => 3],
    ]))->assertCreated();

    expect(EventRegistration::firstOrFail()->total_fees)->toBe('999.99');
});

it('keeps the charged price after the admin edits or deletes a fee row', function () {
    $event = picnic();
    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'counts' => [feeId($event, 'Guest') => 1, feeId($event, 'Ex-student') => 2],
    ]))->assertCreated();

    $event->fees()->whereKey(feeId($event, 'Guest'))->update(['amount' => 5000]);
    $event->fees()->whereKey(feeId($event, 'Ex-student'))->delete();

    $registration = EventRegistration::firstOrFail();
    $exLine = $registration->feeLines()->where('name', 'Ex-student')->firstOrFail();
    expect(linesOf($registration))->toBe([['Guest', 1, '1000.00'], ['Ex-student', 2, '1600.00']])
        ->and($exLine->event_fee_id)->toBeNull()
        ->and($registration->total_fees)->toBe('2600.00');
});

it('requires an SSC/JSC batch on gathering events', function () {
    $event = picnic();
    $url = "/api/events/{$event->id}/register-guest";

    $this->postJson($url, guestForm(['ssc_jsc' => null]))->assertUnprocessable()->assertJsonValidationErrors(['ssc_jsc']);
    $this->postJson($url, guestForm(['ssc_jsc' => 'SSC 1950']))->assertUnprocessable()->assertJsonValidationErrors(['ssc_jsc']);
    $this->postJson($url, guestForm(['ssc_jsc' => '2005']))->assertUnprocessable()->assertJsonValidationErrors(['ssc_jsc']);
    $this->postJson($url, guestForm(['ssc_jsc' => 'JSC 2003']))->assertCreated();

    expect(EventRegistration::firstOrFail()->ssc_jsc)->toBe('JSC 2003');
});

it('does not require a batch on competition events', function () {
    $event = Event::factory()->open()->withFees(200, 300)->create(['kind' => EventKind::Sports])->fresh();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'ssc_jsc' => null,
        'occupation' => 'Teacher',
        'team_name' => 'Jahapur XI',
        'team_member_count' => 11,
    ]))->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->occupation)->toBeNull()
        ->and($registration->ssc_jsc)->toBeNull()
        ->and($registration->team_name)->toBe('Jahapur XI')
        ->and($registration->team_member_count)->toBe(11);
});

it('stores gathering fields and drops team fields on gathering events', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'father_name' => 'Karim',
        'gender' => 'MALE',
        'occupation' => 'Teacher, Jahapur School',
        'team_name' => 'Ignored',
        'team_member_count' => 5,
    ]))->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->father_name)->toBe('Karim')
        ->and($registration->gender)->toBe('MALE')
        ->and($registration->occupation)->toBe('Teacher, Jahapur School')
        ->and($registration->team_name)->toBeNull()
        ->and($registration->team_member_count)->toBeNull();
});

it('fills member details from the profile', function () {
    $event = picnic();
    $member = memberWithProfile([
        'ssc_year' => null,
        'jsc_year' => 2003,
        'father_name' => 'Karim',
        'gender' => 'FEMALE',
        'profession' => 'Engineer',
        'designation' => null,
        'institute_name' => 'BUET',
        'permanent_address' => 'Village Home',
        'present_address' => 'Dhaka Flat',
    ]);
    $member->update(['email' => 'member@example.com']);

    $this->actingAs($member, 'sanctum')->postJson("/api/events/{$event->id}/register", [])->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->ssc_jsc)->toBe('JSC 2003')
        ->and($registration->father_name)->toBe('Karim')
        ->and($registration->gender)->toBe('FEMALE')
        ->and($registration->occupation)->toBe('Engineer')
        ->and($registration->address)->toBe('Village Home')
        ->and($registration->email)->toBe('member@example.com')
        ->and($registration->workplace)->toBe('BUET');
});

it('leaves workplace and address empty when the profile has none', function () {
    $event = picnic();
    $member = memberWithProfile(['ssc_year' => 2005]);

    $this->actingAs($member, 'sanctum')->postJson("/api/events/{$event->id}/register", [])->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->address)->toBeNull()
        ->and($registration->workplace)->toBeNull();
});

it('stores email and workplace from a guest', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'email' => 'rahim@example.com',
        'workplace' => 'Jahapur School',
    ]))->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->email)->toBe('rahim@example.com')
        ->and($registration->workplace)->toBe('Jahapur School');
});

it('rejects an invalid email', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm(['email' => 'not-an-email']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    expect(EventRegistration::count())->toBe(0);
});

it('drops workplace on competition events', function () {
    $event = Event::factory()->open()->withFees(200, 300)->create(['kind' => EventKind::Sports])->fresh();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'ssc_jsc' => null,
        'workplace' => 'X',
        'email' => 'a@b.com',
    ]))->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->workplace)->toBeNull()
        ->and($registration->email)->toBe('a@b.com');
});

it('returns email and workplace to the admin', function () {
    $event = picnic();
    $this->postJson("/api/events/{$event->id}/register-guest", guestForm([
        'email' => 'rahim@example.com',
        'workplace' => 'Jahapur School',
    ]))->assertCreated();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->getJson("/api/events/{$event->id}/registrations")
        ->assertSuccessful()
        ->assertJsonPath('data.0.email', 'rahim@example.com')
        ->assertJsonPath('data.0.workplace', 'Jahapur School');
});

it('requires a member without a batch on the profile to choose one', function () {
    $event = picnic();
    $member = memberWithProfile(['ssc_year' => null, 'jsc_year' => null]);

    $this->actingAs($member, 'sanctum')->postJson("/api/events/{$event->id}/register", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ssc_jsc']);
});

it('does not store the payment file when the registration is rejected', function () {
    Storage::fake('public');
    $event = picnic();

    $this->post("/api/events/{$event->id}/register-guest", guestForm([
        'counts' => [feeId($event, 'Member') => 1],
        'payment_document' => UploadedFile::fake()->create('pay.pdf', 50, 'application/pdf'),
    ]), ['Accept' => 'application/json'])->assertUnprocessable();

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('returns the fee breakdown to the admin', function () {
    $event = picnic();
    $this->postJson("/api/events/{$event->id}/register-guest", guestForm(['father_name' => 'Karim']))->assertCreated();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->getJson("/api/events/{$event->id}/registrations")
        ->assertSuccessful()
        ->assertJsonPath('data.0.fees.0.name', 'Guest')
        ->assertJsonPath('data.0.fees.0.count', 1)
        ->assertJsonPath('data.0.fees.0.subtotal', 1000)
        ->assertJsonPath('data.0.father_name', 'Karim');
});

it('rejects fields sent by an out-of-date page', function () {
    $event = picnic();

    foreach (['guest_count' => 3, 'participant_fee' => 1, 'total_fees' => 1] as $field => $value) {
        $response = $this->postJson("/api/events/{$event->id}/register-guest", guestForm([$field => $value]));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
        expect($response->json("errors.{$field}.0"))->toContain('reload');
    }

    expect(EventRegistration::count())->toBe(0);
});

it('cuts a long occupation from the profile to fit', function () {
    $event = picnic();
    $member = memberWithProfile([
        'ssc_year' => 2005,
        'profession' => str_repeat('p', 200),
        'designation' => str_repeat('d', 200),
        'institute_name' => str_repeat('i', 255),
    ]);

    $this->actingAs($member, 'sanctum')->postJson("/api/events/{$event->id}/register", [])->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect(mb_strlen($registration->occupation))->toBe(255)
        ->and(mb_strlen($registration->workplace))->toBe(255);
});
