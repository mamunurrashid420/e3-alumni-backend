<?php

use App\Models\AdvisoryBodyMember;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-06-15');
    $this->past = CommitteeTerm::factory()->create(['label' => '2023–2025', 'starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $this->current = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $this->upcoming = CommitteeTerm::factory()->create(['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
});

it('shows only people serving today on the current committee', function () {
    ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['name' => 'Now']);
    ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['name' => 'Replaced', 'served_to' => '2027-03-31']);

    $this->getJson('/api/about/executive-committee')->assertOk()
        ->assertJsonPath('term.id', $this->current->id)
        ->assertJsonPath('term.label', '2026–2029')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Now');
});

it('treats ?term= for the current term like no term', function () {
    ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['name' => 'Replaced', 'served_to' => '2027-03-31']);

    $this->getJson("/api/about/executive-committee?term={$this->current->id}")->assertJsonCount(0, 'data');
});

it('shows a past committee without replaced people who are hidden from the archive', function () {
    ExecutiveCommitteeMember::factory()->for($this->past, 'term')->create(['name' => 'Full']);
    ExecutiveCommitteeMember::factory()->for($this->past, 'term')->create(['name' => 'Hidden', 'served_to' => '2024-01-01', 'show_in_archive' => false]);
    ExecutiveCommitteeMember::factory()->for($this->past, 'term')->create(['name' => 'Shown', 'served_to' => '2024-01-01']);

    $names = collect($this->getJson("/api/about/executive-committee?term={$this->past->id}")->json('data'))->pluck('name');
    expect($names->all())->toEqualCanonicalizing(['Full', 'Shown']);
});

it('hides upcoming terms from the public but not from super admins', function () {
    $this->getJson("/api/about/executive-committee?term={$this->upcoming->id}")->assertNotFound();
    $this->getJson("/api/about/advisory-body?term={$this->upcoming->id}")->assertNotFound();
    $this->getJson('/api/about/executive-committee?term=999999')->assertNotFound();

    $admin = User::factory()->superAdmin()->create();
    ExecutiveCommitteeMember::factory()->for($this->upcoming, 'term')->create();
    $this->actingAs($admin, 'sanctum')->getJson("/api/about/advisory-body?term={$this->upcoming->id}")->assertOk();
    $this->actingAs($admin, 'sanctum')->getJson("/api/about/executive-committee?term={$this->upcoming->id}")->assertOk()->assertJsonCount(1, 'data');
});

it('never exposes signatures publicly', function () {
    $president = MemberType::factory()->create(['name' => 'President']);
    ExecutiveCommitteeMember::factory()->for($this->current, 'term')->create(['member_type_id' => $president->id, 'signature' => 'about-us/executive-committee/signatures/s.png']);

    $entry = $this->getJson('/api/about/executive-committee')->json('data.0');
    expect($entry)->not->toHaveKey('signature')->not->toHaveKey('typed_name');
});

it('shows the full roster of the last term during a gap', function () {
    $this->travelTo('2032-06-01');
    ExecutiveCommitteeMember::factory()->for($this->upcoming, 'term')->create(['name' => 'Last']);

    $this->getJson('/api/about/executive-committee')->assertJsonPath('term.id', $this->upcoming->id)->assertJsonCount(1, 'data');
});

it('returns the current advisory body by default and a past one by term', function () {
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $this->current->id, 'name' => 'Current Advisor']);
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $this->past->id, 'name' => 'Old Advisor']);

    $this->getJson('/api/about/advisory-body')->assertJsonPath('term.id', $this->current->id)
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Current Advisor');
    $this->getJson("/api/about/advisory-body?term={$this->past->id}")->assertJsonPath('data.0.name', 'Old Advisor');
});

it('requires a term when adding an advisor', function () {
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->postJson('/api/about/advisory-body', ['name' => 'Jane'])
        ->assertUnprocessable()->assertJsonValidationErrors(['committee_term_id']);
});

it('returns an empty roster when there are no terms', function () {
    CommitteeTerm::query()->delete();

    $this->getJson('/api/about/executive-committee')->assertOk()->assertJsonPath('term', null)->assertJsonCount(0, 'data');
    $this->getJson('/api/about/advisory-body')->assertOk()->assertJsonPath('term', null)->assertJsonCount(0, 'data');
});
