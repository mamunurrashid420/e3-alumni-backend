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
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
    $this->event = Event::factory()->create(['title' => 'Reunion 2027', 'event_at' => now()->addMonth()]);
    $this->register = fn (array $data): EventRegistration => EventRegistration::create($data + [
        'event_id' => $this->event->id, 'status' => 'APPROVED', 'registered_at' => now(),
    ]);
    $this->book = fn (): array => $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/events/{$this->event->id}/souvenir-book")->assertOk()->json('data');
});

it('is for super admins only', function () {
    $this->getJson("/api/events/{$this->event->id}/souvenir-book")->assertUnauthorized();
    $this->actingAs(User::factory()->member()->create(), 'sanctum')
        ->getJson("/api/events/{$this->event->id}/souvenir-book")->assertForbidden();
});

it('puts only approved people in the book and counts those waiting', function () {
    ($this->register)(['name' => 'Approved', 'ssc_jsc' => 'SSC 2005']);
    ($this->register)(['name' => 'Waiting', 'status' => 'PENDING']);
    ($this->register)(['name' => 'Refused', 'status' => 'REJECTED']);
    EventRegistration::create(['event_id' => Event::factory()->create()->id, 'name' => 'Elsewhere', 'status' => 'APPROVED', 'registered_at' => now()]);

    $book = ($this->book)();

    expect(collect($book['groups'])->flatMap(fn ($group) => $group['people'])->pluck('name')->all())->toBe(['Approved'])
        ->and($book['pending_count'])->toBe(1)
        ->and($book['event']['title'])->toBe('Reunion 2027');
});

it('groups people by batch however it was typed, guests last', function () {
    foreach ([
        ['Guest One', null, 'Guest'], ['Teacher One', null, 'Teacher'], ['Zahid', 'SSC 2003', 'Ex-student'], ['anis', 'SSC-2003', 'Ex-student'],
        ['Babul', '2003', null], ['Older', 'SSC 1987', 'Member'], ['Junior', 'JSC 2012', 'Ex-student'], ['No Batch', null, 'Member'],
    ] as [$name, $batch, $type]) {
        ($this->register)(['name' => $name, 'ssc_jsc' => $batch, 'participant_type' => $type]);
    }

    $groups = collect(($this->book)()['groups'])->mapWithKeys(fn ($group) => [$group['heading'] => array_column($group['people'], 'name')]);

    expect($groups->all())->toBe([
        'SSC 1987' => ['Older'],
        'SSC 2003' => ['anis', 'Babul', 'Zahid'],
        'JSC 2012' => ['Junior'],
        'Member' => ['No Batch'],
        'Teacher' => ['Teacher One'],
        'Guest' => ['Guest One'],
    ]);
});

it('falls back to the member account and leaves out a photo whose file is missing', function () {
    $member = User::factory()->member()->create(['name' => 'Karim Uddin', 'email' => 'karim@example.com', 'phone' => '01711000001']);
    MemberProfile::create(['user_id' => $member->id, 'photo' => UploadedFile::fake()->image('me.jpg')->store('member-profiles', 'public')]);
    ($this->register)(['user_id' => $member->id, 'ssc_jsc' => 'SSC 2005', 'father_name' => 'Abdul Karim']);
    ($this->register)(['name' => 'Lost Photo', 'ssc_jsc' => 'SSC 2005', 'photo' => 'events/gone.jpg']);

    [$karim, $lost] = ($this->book)()['groups'][0]['people'];

    expect($karim)->toMatchArray(['name' => 'Karim Uddin', 'email' => 'karim@example.com', 'phone' => '01711000001', 'father_name' => 'Abdul Karim'])
        ->and($karim['photo'])->toContain('/storage/member-profiles/')
        ->and($lost['photo'])->toBeNull();
});

it('prints the messages that have text', function () {
    app(SiteSettings::class)->update([
        'leadership.president.name' => 'Test President', 'leadership.president.message_html' => '<p>Welcome</p>',
        'leadership.secretary_general.message_html' => null,
    ], $this->admin);

    $messages = ($this->book)()['messages'];

    expect($messages)->toHaveCount(1)
        ->and($messages[0])->toMatchArray(['name' => 'Test President', 'html' => '<p>Welcome</p>', 'signature' => null]);
});

it('uses the committees in office on the event date', function () {
    $term = CommitteeTerm::factory()->create();
    $post = MemberType::factory()->create(['name' => 'Treasurer']);
    ExecutiveCommitteeMember::factory()->create(['committee_term_id' => $term->id, 'member_type_id' => $post->id, 'name' => 'In Office']);
    ExecutiveCommitteeMember::factory()->create(['committee_term_id' => $term->id, 'member_type_id' => $post->id, 'name' => 'Left Early', 'served_to' => today()->toDateString()]);
    ExecutiveCommitteeMember::factory()->create(['committee_term_id' => CommitteeTerm::factory()->past(), 'name' => 'Last Term']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $term->id, 'committee' => SubCommittee::Organising, 'name' => 'Organiser', 'designation' => 'Convener']);
    SubCommitteeMember::factory()->create(['committee_term_id' => $term->id, 'committee' => SubCommittee::Sports]);

    expect(($this->book)()['committees'])->toBe([
        ['title' => 'Executive Committee', 'people' => [['name' => 'In Office', 'post' => 'Treasurer', 'photo' => null]]],
        ['title' => 'Organising Committee', 'people' => [['name' => 'Organiser', 'post' => 'Convener', 'photo' => null]]],
    ]);
});

it('still works with no committees, people or photos', function () {
    expect(($this->book)())->toMatchArray(['committees' => [], 'groups' => [], 'photos' => [], 'pending_count' => 0]);
});
