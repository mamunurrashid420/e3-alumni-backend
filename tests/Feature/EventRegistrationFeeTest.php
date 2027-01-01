<?php

use App\Enums\EventKind;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTeamMember;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

/**
 * Open picnic with Member 500, Guest 1000, Ex-student 800 (needs a batch) and Teacher 300.
 */
function picnic(array $attributes = []): Event
{
    return Event::factory()->open()
        ->withFees(500, 1000, ['Ex-student' => 800, 'Teacher' => 300])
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
    MemberProfile::create($profile + ['user_id' => $member->id, 'photo' => 'member-profiles/me.jpg']);

    return $member;
}

/**
 * A non-member's form, as an Ex-student unless told otherwise.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function guestForm(Event $event, array $overrides = []): array
{
    return array_merge([
        'participant_fee_id' => feeId($event, 'Ex-student'),
        'photo' => UploadedFile::fake()->image('me.jpg'),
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

it('stores gathering fields and drops team fields on gathering events', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, [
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

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, [
        'email' => 'rahim@example.com',
        'workplace' => 'Jahapur School',
    ]))->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect($registration->email)->toBe('rahim@example.com')
        ->and($registration->workplace)->toBe('Jahapur School');
});

it('rejects an invalid email', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['email' => 'not-an-email']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    expect(EventRegistration::count())->toBe(0);
});

it('returns email and workplace to the admin', function () {
    $event = picnic();
    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, [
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

// --- Participant type and guests ---

it('charges a member their fee plus their guests', function () {
    $event = picnic();

    $this->actingAs(memberWithProfile(), 'sanctum')
        ->postJson("/api/events/{$event->id}/register", ['guests' => 2, 'participant_fee_id' => feeId($event, 'Teacher')])
        ->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect(linesOf($registration))->toBe([['Member', 1, '500.00'], ['Guest', 2, '2000.00']])
        ->and($registration->participant_type)->toBe('Member')
        ->and($registration->participant_fee)->toBe('500.00')
        ->and($registration->total_fees)->toBe('2500.00')
        ->and($registration->guest_count)->toBe(2);
});

it('charges a non-member only the type they chose', function (string $type, string $amount) {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['participant_fee_id' => feeId($event, $type)]))
        ->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect(linesOf($registration))->toBe([[$type, 1, $amount]])
        ->and($registration->participant_type)->toBe($type)
        ->and($registration->total_fees)->toBe($amount)
        ->and($registration->guest_count)->toBe(0);
})->with([['Ex-student', '800.00'], ['Teacher', '300.00']]);

it('adds guests at the guest price without counting the registrant', function () {
    $event = Event::factory()->open()->withFees(500, 333.33, ['Ex-student' => 800])->create(['kind' => EventKind::Picnic])->fresh();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['guests' => 3]))->assertCreated();

    $registration = EventRegistration::firstOrFail();
    expect(linesOf($registration))->toBe([['Ex-student', 1, '800.00'], ['Guest', 3, '999.99']])
        ->and($registration->total_fees)->toBe('1799.99')
        ->and($registration->guest_count)->toBe(3);
});

it('refuses a participant type a non-member cannot use', function (Closure $feeId, string $message) {
    $event = picnic();

    $response = $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['participant_fee_id' => $feeId($event)]))
        ->assertUnprocessable()->assertJsonValidationErrors(['participant_fee_id']);

    expect($response->json('errors.participant_fee_id.0'))->toContain($message);
    expect(EventRegistration::count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'nothing chosen' => [fn (Event $e) => null, 'required'],
    'member' => [fn (Event $e) => feeId($e, 'Member'), 'Log in'],
    'guest' => [fn (Event $e) => feeId($e, 'Guest'), 'participant type'],
    'another event' => [fn (Event $e) => feeId(Event::factory()->withFees(1, 1, ['Other' => 1])->create()->fresh(), 'Other'), 'reload'],
]);

it('limits guests to between 0 and 50', function (mixed $guests) {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['guests' => $guests]))
        ->assertUnprocessable()->assertJsonValidationErrors(['guests']);
})->with([-1, 51]);

it('keeps the charged price and type after the admin edits or deletes the row', function () {
    $event = picnic();
    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['guests' => 1]))->assertCreated();

    $event->fees()->whereKey(feeId($event, 'Guest'))->update(['amount' => 5000]);
    $event->fees()->whereKey(feeId($event, 'Ex-student'))->delete();

    $registration = EventRegistration::firstOrFail();
    expect(linesOf($registration))->toBe([['Ex-student', 1, '800.00'], ['Guest', 1, '1000.00']])
        ->and($registration->participantTypeName())->toBe('Ex-student')
        ->and($registration->total_fees)->toBe('1800.00');
});

it('requires a batch only for types that need one', function () {
    $event = picnic();
    $url = "/api/events/{$event->id}/register-guest";

    $this->postJson($url, guestForm($event, ['ssc_jsc' => null]))->assertUnprocessable()->assertJsonValidationErrors(['ssc_jsc']);
    $this->postJson($url, guestForm($event, ['ssc_jsc' => 'SSC 1950']))->assertUnprocessable()->assertJsonValidationErrors(['ssc_jsc']);
    $this->postJson($url, guestForm($event, ['ssc_jsc' => '2005']))->assertUnprocessable()->assertJsonValidationErrors(['ssc_jsc']);
    $this->postJson($url, guestForm($event, ['ssc_jsc' => null, 'participant_fee_id' => feeId($event, 'Teacher')]))->assertCreated();

    expect(EventRegistration::sole()->ssc_jsc)->toBeNull();
});

it('rejects fields sent by an out-of-date page', function () {
    $event = picnic();

    foreach (['counts' => [1 => 1], 'guest_count' => 3, 'participant_fee' => 1, 'total_fees' => 1] as $field => $value) {
        $response = $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, [$field => $value]));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
        expect($response->json("errors.{$field}.0"))->toContain('reload');
    }

    expect(EventRegistration::count())->toBe(0);
});

// --- Photos ---

it('requires a photo from non-members and from members without a profile photo', function () {
    $event = picnic();

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['photo' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['photo']);
    $this->actingAs(memberWithProfile(['ssc_year' => 2005, 'photo' => null]), 'sanctum')
        ->postJson("/api/events/{$event->id}/register")
        ->assertUnprocessable()->assertJsonValidationErrors(['photo']);
});

it('accepts photos up to 10 MB and refuses larger ones and documents', function () {
    $event = picnic();
    $url = "/api/events/{$event->id}/register-guest";

    $this->postJson($url, guestForm($event, ['photo' => UploadedFile::fake()->image('big.jpg')->size(10241)]))
        ->assertUnprocessable()->assertJsonValidationErrors(['photo']);
    $this->postJson($url, guestForm($event, ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')]))
        ->assertUnprocessable()->assertJsonValidationErrors(['photo']);
    $this->postJson($url, guestForm($event, [
        'photo' => UploadedFile::fake()->image('ok.jpg')->size(10240),
        'payment_document' => UploadedFile::fake()->create('pay.pdf', 10240, 'application/pdf'),
    ]))->assertCreated();
});

it('shows the sent photo, or the member profile photo, to the admin', function () {
    $event = picnic();
    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event, ['guests' => 1]))->assertCreated();
    $sent = EventRegistration::sole();
    Storage::disk('public')->assertExists($sent->photo);
    $this->travel(1)->minutes();
    $this->actingAs(memberWithProfile(), 'sanctum')->postJson("/api/events/{$event->id}/register")->assertCreated();

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->getJson("/api/events/{$event->id}/registrations")
        ->assertSuccessful()
        ->assertJsonPath('data.0.participant_type', 'Member')
        ->assertJsonPath('data.0.photo_url', Storage::disk('public')->url('member-profiles/me.jpg'))
        ->assertJsonPath('data.1.participant_type', 'Ex-student')
        ->assertJsonPath('data.1.photo_url', Storage::disk('public')->url($sent->photo))
        ->assertJsonPath('data.1.fees.1.name', 'Guest')
        ->assertJsonPath('data.1.fees.1.subtotal', 1000);
});

it('deletes the registration photo, but never the profile photo, when a member unregisters', function () {
    $event = picnic();
    Storage::disk('public')->put('member-profiles/me.jpg', 'x');
    $member = memberWithProfile();
    $this->actingAs($member, 'sanctum')
        ->postJson("/api/events/{$event->id}/register", ['photo' => UploadedFile::fake()->image('me.jpg')])->assertCreated();
    $photo = EventRegistration::sole()->photo;

    $this->deleteJson("/api/events/{$event->id}/register")->assertNoContent();

    Storage::disk('public')->assertMissing($photo);
    Storage::disk('public')->assertExists('member-profiles/me.jpg');
});

it('deletes the registration photo when the admin deletes the member', function () {
    $event = picnic();
    $member = memberWithProfile();
    $this->actingAs($member, 'sanctum')
        ->postJson("/api/events/{$event->id}/register", ['photo' => UploadedFile::fake()->image('me.jpg')])->assertCreated();
    $photo = EventRegistration::sole()->photo;
    Storage::disk('public')->assertExists($photo);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->deleteJson("/api/members/{$member->id}")->assertOk();

    expect(EventRegistration::count())->toBe(0);
    Storage::disk('public')->assertMissing($photo);
});

it('refuses a registration whose photo could not be saved', function () {
    $event = picnic();
    $disk = Mockery::mock(Storage::disk('public'))->makePartial();
    $disk->shouldReceive('putFileAs')->andReturn(false);
    Storage::set('public', $disk);

    $this->postJson("/api/events/{$event->id}/register-guest", guestForm($event))->assertServerError();

    expect(EventRegistration::count())->toBe(0);
});

// --- Competitions ---

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function teamForm(Event $event, array $overrides = []): array
{
    return guestForm($event, array_merge([
        'ssc_jsc' => null,
        'team_name' => 'Jahapur XI',
        'institute_name' => 'Jahapur Secondary School',
        'team_member_count' => 3,
        'team_members' => [
            ['name' => 'Karim', 'phone' => '01722222222', 'father_name' => 'Abdul', 'email' => 'karim@example.com'],
            ['name' => 'Salam', 'phone' => '01733333333'],
        ],
        'team_photo' => UploadedFile::fake()->image('team.jpg'),
        'institute_photo' => UploadedFile::fake()->image('school.jpg'),
    ], $overrides));
}

function cricket(): Event
{
    return Event::factory()->open()->withFees(200, 300, ['Ex-student' => 250])
        ->create(['kind' => EventKind::Sports, 'team_label' => 'House'])->fresh();
}

it('stores a team with its people and photos, and drops gathering fields', function () {
    $event = cricket();

    $this->postJson("/api/events/{$event->id}/register-guest", teamForm($event, ['occupation' => 'Teacher', 'workplace' => 'X']))
        ->assertCreated();

    $registration = EventRegistration::sole();
    expect($registration->occupation)->toBeNull()
        ->and($registration->workplace)->toBeNull()
        ->and($registration->team_name)->toBe('Jahapur XI')
        ->and($registration->institute_name)->toBe('Jahapur Secondary School')
        ->and($registration->team_member_count)->toBe(3)
        ->and($registration->teamMembers->pluck('name')->all())->toBe(['Karim', 'Salam']);
    Storage::disk('public')->assertExists([$registration->photo, $registration->team_photo, $registration->institute_photo]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->getJson("/api/events/{$event->id}/registrations")
        ->assertJsonPath('data.0.team_members.0.email', 'karim@example.com')
        ->assertJsonPath('data.0.team_members.1.father_name', null)
        ->assertJsonPath('data.0.team_photo_url', Storage::disk('public')->url($registration->team_photo));

    $this->deleteJson("/api/events/{$event->id}")->assertNoContent();
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(EventTeamMember::count())->toBe(0);
});

it('checks the team details', function (array $overrides, string $error) {
    $event = cricket();

    $this->postJson("/api/events/{$event->id}/register-guest", teamForm($event, $overrides))
        ->assertUnprocessable()->assertJsonValidationErrors([$error]);

    expect(EventRegistration::count())->toBe(0);
})->with([
    'no team name' => [['team_name' => null], 'team_name'],
    'no team photo' => [['team_photo' => null], 'team_photo'],
    'no count' => [['team_member_count' => null], 'team_member_count'],
    'too many people' => [['team_member_count' => 51], 'team_member_count'],
    'fewer people than the count' => [['team_member_count' => 4], 'team_members'],
    'more people than the count' => [['team_member_count' => 2], 'team_members'],
    'a person without a phone' => [['team_members' => [['name' => 'Karim', 'phone' => ''], ['name' => 'Salam', 'phone' => '017']]], 'team_members.0.phone'],
    'a wrong email' => [['team_members' => [['name' => 'Karim', 'phone' => '017', 'email' => 'nope'], ['name' => 'Salam', 'phone' => '017']]], 'team_members.0.email'],
]);

it('lets a leader enter alone, without institute details', function () {
    $event = cricket();

    $this->postJson("/api/events/{$event->id}/register-guest", teamForm($event, [
        'team_member_count' => 1, 'team_members' => null, 'institute_name' => null, 'institute_photo' => null,
    ]))->assertCreated();

    expect(EventRegistration::sole()->teamMembers)->toHaveCount(0);
});

it('lets a member lead a team', function () {
    $event = cricket();
    $form = teamForm($event);
    unset($form['participant_fee_id'], $form['photo']);

    $this->actingAs(memberWithProfile(), 'sanctum')->postJson("/api/events/{$event->id}/register", $form)->assertCreated();

    expect(EventRegistration::sole()->participant_type)->toBe('Member')
        ->and(EventTeamMember::count())->toBe(2);
});
