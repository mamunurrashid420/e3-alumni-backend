<?php

use App\Enums\SubCommittee;
use App\Models\CommitteeTerm;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberProfile;
use App\Models\MemberType;
use App\Models\SubCommitteeMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
    $this->event = Event::factory()->create([
        'title' => 'Reunion-2027 of ex-students of Jahapur Secondary School by JSSAA',
        'card_title' => 'REUNION -2027',
        'location' => 'Jahapur Secondary School Campus',
        'event_at' => '2027-01-15 04:00:00',
    ]);
});

function cardUrl(Event $event, EventRegistration $registration): string
{
    return "/api/events/{$event->id}/registrations/{$registration->id}/card";
}

it('returns a member card with member id and profile photo as a data url', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-2005-0012']);
    Storage::disk('public')->putFileAs('member-profiles/'.$member->id, UploadedFile::fake()->image('p.jpg', 20, 20), 'photo.jpg');
    MemberProfile::create(['user_id' => $member->id, 'photo' => 'member-profiles/'.$member->id.'/photo.jpg']);
    $registration = EventRegistration::create([
        'event_id' => $this->event->id,
        'user_id' => $member->id,
        'name' => 'Rahim Uddin',
        'father_name' => 'Karim Uddin',
        'gender' => 'MALE',
        'ssc_jsc' => 'SSC 2005',
        'registered_at' => '2026-12-01 06:00:00',
    ]);

    $this->actingAs($this->admin, 'sanctum')->getJson(cardUrl($this->event, $registration))
        ->assertOk()
        ->assertJsonPath('data.registration_id', $registration->id)
        ->assertJsonPath('data.name', 'Rahim Uddin')
        ->assertJsonPath('data.father_name', 'Karim Uddin')
        ->assertJsonPath('data.gender', 'MALE')
        ->assertJsonPath('data.ssc_jsc', 'SSC 2005')
        ->assertJsonPath('data.member_id', 'G-2005-0012')
        ->assertJsonPath('data.event.heading', 'REUNION -2027')
        ->assertJsonPath('data.event.location', 'Jahapur Secondary School Campus')
        ->assertJson(fn ($json) => $json->where('data.photo', fn (string $photo) => str_starts_with($photo, 'data:image/jpeg;base64,'))->etc());
});

it('returns a guest card with no member id or photo, and the event title when there is no card title', function () {
    $this->event->update(['card_title' => null]);
    $registration = EventRegistration::create(['event_id' => $this->event->id, 'name' => 'Guest Person', 'registered_at' => now()]);

    $this->actingAs($this->admin, 'sanctum')->getJson(cardUrl($this->event, $registration))
        ->assertOk()
        ->assertJsonPath('data.member_id', null)
        ->assertJsonPath('data.photo', null)
        ->assertJsonPath('data.event.heading', 'Reunion-2027 of ex-students of Jahapur Secondary School by JSSAA');
});

it('prints the uploaded photo and participant type of a non-member', function () {
    Storage::disk('public')->putFileAs('events/registrations/1/photos', UploadedFile::fake()->image('p.jpg', 20, 20), 'me.jpg');
    $registration = EventRegistration::create([
        'event_id' => $this->event->id, 'name' => 'Rahim', 'participant_type' => 'Ex-student',
        'photo' => 'events/registrations/1/photos/me.jpg', 'registered_at' => now(),
    ]);

    $this->actingAs($this->admin, 'sanctum')->getJson(cardUrl($this->event, $registration))
        ->assertOk()
        ->assertJsonPath('data.participant_type', 'Ex-student')
        ->assertJson(fn ($json) => $json->where('data.photo', fn (string $photo) => str_starts_with($photo, 'data:image/jpeg;base64,'))->etc());
});

it('picks the President, Secretary General and Organising Committee Convener serving on the event date', function () {
    $president = MemberType::factory()->create(['name' => 'President']);
    $sg = MemberType::factory()->create(['name' => 'Secretary General']);
    $old = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $current = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    ExecutiveCommitteeMember::factory()->for($old, 'term')->create(['member_type_id' => $president->id, 'name' => 'Old President']);
    ExecutiveCommitteeMember::factory()->for($current, 'term')->create(['member_type_id' => $president->id, 'name' => 'Current President']);
    ExecutiveCommitteeMember::factory()->for($current, 'term')->create(['member_type_id' => $sg->id, 'name' => 'Current SG']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $old->id, 'committee' => SubCommittee::Organising, 'designation' => 'Convener', 'name' => 'Old Convener']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $current->id, 'committee' => SubCommittee::Sports, 'designation' => 'Convener', 'name' => 'Sports Convener']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $current->id, 'committee' => SubCommittee::Organising, 'designation' => 'Joint Convener', 'name' => 'Joint Convener', 'sort_order' => 0]);
    SubCommitteeMember::factory()->create(['committee_term_id' => $current->id, 'committee' => SubCommittee::Organising, 'designation' => ' convener ', 'name' => 'Organising Convener', 'sort_order' => 5]);
    $registration = EventRegistration::create(['event_id' => $this->event->id, 'name' => 'A', 'registered_at' => now()]);

    $this->actingAs($this->admin, 'sanctum')->getJson(cardUrl($this->event, $registration))
        ->assertOk()
        ->assertJsonPath('data.signatories.president.name', 'Current President')
        ->assertJsonPath('data.signatories.secretary_general.name', 'Current SG')
        ->assertJsonPath('data.signatories.convener.name', 'Organising Convener')
        ->assertJsonPath('data.signatories.convener.signature', null);
});

it('leaves the signatories blank when nobody holds the posts', function () {
    $registration = EventRegistration::create(['event_id' => $this->event->id, 'name' => 'A', 'registered_at' => now()]);

    $this->actingAs($this->admin, 'sanctum')->getJson(cardUrl($this->event, $registration))
        ->assertOk()
        ->assertJsonPath('data.signatories.president.name', null)
        ->assertJsonPath('data.signatories.secretary_general.name', null)
        ->assertJsonPath('data.signatories.convener.name', null);
});

it('returns 404 for a registration of another event', function () {
    $other = Event::factory()->create();
    $registration = EventRegistration::create(['event_id' => $other->id, 'name' => 'A', 'registered_at' => now()]);

    $this->actingAs($this->admin, 'sanctum')->getJson(cardUrl($this->event, $registration))->assertNotFound();
});

it('forbids members', function () {
    $member = User::factory()->member()->create();
    $registration = EventRegistration::create(['event_id' => $this->event->id, 'user_id' => $member->id, 'name' => 'A', 'registered_at' => now()]);

    $this->actingAs($member, 'sanctum')->getJson(cardUrl($this->event, $registration))->assertForbidden();
});

it('saves and clears the card title on an event', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/events/{$this->event->id}", ['card_title' => 'GRAND REUNION'])
        ->assertOk()
        ->assertJsonPath('data.card_title', 'GRAND REUNION');

    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/events/{$this->event->id}", ['card_title' => null])
        ->assertOk()
        ->assertJsonPath('data.card_title', null);
});

it('rejects a card title over 100 characters', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->putJson("/api/events/{$this->event->id}", ['card_title' => str_repeat('A', 101)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('card_title');
});
