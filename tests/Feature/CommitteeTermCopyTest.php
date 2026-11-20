<?php

use App\Enums\SubCommittee;
use App\Models\AdvisoryBodyMember;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\SubCommitteeMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2028-12-01');
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
    $this->source = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $this->newTerm = fn (array $flags) => $this->actingAs($this->admin, 'sanctum')->postJson('/api/committee-terms', array_merge([
        'label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06', 'copy_from_term_id' => $this->source->id,
    ], $flags))->assertCreated()->json('data.id');
});

it('copies only entries serving at the end of the source term, with new dates and own files', function () {
    Storage::disk('public')->put('about-us/executive-committee/photo_a.jpg', 'img');
    Storage::disk('public')->put('about-us/executive-committee/signatures/signature_a.png', 'sig');
    Storage::disk('public')->put('about-us/advisory-body/photo_b.jpg', 'adv');
    ExecutiveCommitteeMember::factory()->for($this->source, 'term')->create([
        'name' => 'Stays', 'photo' => 'about-us/executive-committee/photo_a.jpg',
        'signature' => 'about-us/executive-committee/signatures/signature_a.png', 'sort_order' => 3,
    ]);
    ExecutiveCommitteeMember::factory()->for($this->source, 'term')->create(['name' => 'Replaced', 'served_to' => '2027-01-01']);
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $this->source->id, 'name' => 'Advisor', 'photo' => 'about-us/advisory-body/photo_b.jpg']);

    $id = ($this->newTerm)(['copy_executive' => true, 'copy_advisory' => true]);

    $copied = ExecutiveCommitteeMember::where('committee_term_id', $id)->get();
    expect($copied)->toHaveCount(1)
        ->and($copied[0]->name)->toBe('Stays')
        ->and($copied[0]->sort_order)->toBe(3)
        ->and($copied[0]->served_from->toDateString())->toBe('2029-01-07')
        ->and($copied[0]->served_to->toDateString())->toBe('2032-01-06')
        ->and($copied[0]->photo)->not->toBe('about-us/executive-committee/photo_a.jpg')
        ->and($copied[0]->signature)->not->toBe('about-us/executive-committee/signatures/signature_a.png');
    Storage::disk('public')->assertExists([$copied[0]->photo, $copied[0]->signature]);
    expect(Storage::disk('public')->get($copied[0]->photo))->toBe('img');

    $advisor = AdvisoryBodyMember::where('committee_term_id', $id)->sole();
    expect($advisor->name)->toBe('Advisor')->and($advisor->photo)->not->toBe('about-us/advisory-body/photo_b.jpg');
    Storage::disk('public')->assertExists($advisor->photo);
});

it('keeps the copy photo when the source term is deleted', function () {
    Storage::disk('public')->put('about-us/executive-committee/photo_a.jpg', 'img');
    ExecutiveCommitteeMember::factory()->for($this->source, 'term')->create(['photo' => 'about-us/executive-committee/photo_a.jpg']);

    $id = ($this->newTerm)(['copy_executive' => true]);
    $copy = ExecutiveCommitteeMember::where('committee_term_id', $id)->sole();

    $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/committee-terms/{$this->source->id}")->assertNoContent();

    Storage::disk('public')->assertMissing('about-us/executive-committee/photo_a.jpg');
    Storage::disk('public')->assertExists($copy->photo);
});

it('copies a linked entry without a photo file as null when the source file is missing', function () {
    $member = User::factory()->member()->create();
    ExecutiveCommitteeMember::factory()->for($this->source, 'term')->linkedTo($member)->create(['photo' => 'about-us/executive-committee/gone.jpg']);

    $id = ($this->newTerm)(['copy_executive' => true]);

    $copy = ExecutiveCommitteeMember::where('committee_term_id', $id)->sole();
    expect($copy->user_id)->toBe($member->id)->and($copy->photo)->toBeNull();
});

it('copies sub-committees with their own photo files', function () {
    Storage::disk('public')->put('committees/sub-committees/photo_s.jpg', 'img');
    SubCommitteeMember::factory()->create([
        'committee_term_id' => $this->source->id, 'committee' => SubCommittee::Sports, 'name' => 'Sporty',
        'photo' => 'committees/sub-committees/photo_s.jpg', 'sort_order' => 2, 'remarks' => 'note',
    ]);
    SubCommitteeMember::factory()->create(['committee_term_id' => $this->source->id, 'committee' => SubCommittee::Women, 'name' => 'Wing']);

    $id = ($this->newTerm)(['copy_sub_committees' => true]);

    $copies = SubCommitteeMember::where('committee_term_id', $id)->orderBy('name')->get();
    expect($copies->pluck('name')->all())->toBe(['Sporty', 'Wing'])
        ->and($copies[0]->committee)->toBe(SubCommittee::Sports)
        ->and($copies[0]->sort_order)->toBe(2)
        ->and($copies[0]->remarks)->toBe('note')
        ->and($copies[1]->committee)->toBe(SubCommittee::Women)
        ->and($copies[0]->photo)->not->toBe('committees/sub-committees/photo_s.jpg');
    Storage::disk('public')->assertExists(['committees/sub-committees/photo_s.jpg', $copies[0]->photo]);
});

it('copies no sub-committees unless asked', function () {
    SubCommitteeMember::factory()->create(['committee_term_id' => $this->source->id]);

    $id = ($this->newTerm)(['copy_executive' => true, 'copy_advisory' => true]);

    expect(SubCommitteeMember::where('committee_term_id', $id)->count())->toBe(0);
});

it('copies nothing when no copy flags are set', function () {
    ExecutiveCommitteeMember::factory()->for($this->source, 'term')->create();
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $this->source->id]);

    $id = ($this->newTerm)([]);

    expect(ExecutiveCommitteeMember::where('committee_term_id', $id)->count())->toBe(0)
        ->and(AdvisoryBodyMember::where('committee_term_id', $id)->count())->toBe(0);
});
