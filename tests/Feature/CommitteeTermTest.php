<?php

use App\Models\AdvisoryBodyMember;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\SelfDeclaration;
use App\Models\SubCommitteeMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->travelTo('2027-06-15');
});

it('lists only started terms to the public, newest first, with is_current', function () {
    CommitteeTerm::factory()->create(['label' => '2023–2025', 'starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    CommitteeTerm::factory()->create(['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);

    $this->getJson('/api/committee-terms')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.label', '2026–2029')
        ->assertJsonPath('data.0.starts_on', '2026-01-07')
        ->assertJsonPath('data.0.is_current', true)
        ->assertJsonPath('data.1.is_current', false);
});

it('lists upcoming terms to super admins', function () {
    CommitteeTerm::factory()->upcoming()->create();

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson('/api/committee-terms')->assertJsonCount(1, 'data');
});

it('creates a term and rejects overlapping or reversed dates', function () {
    $admin = User::factory()->superAdmin()->create();
    CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    $this->actingAs($admin, 'sanctum')->postJson('/api/committee-terms', ['label' => 'X', 'starts_on' => '2029-01-01', 'ends_on' => '2031-12-31'])
        ->assertUnprocessable()->assertJsonValidationErrors(['starts_on' => 'These dates overlap the 2026–2029 term.']);
    $this->actingAs($admin, 'sanctum')->postJson('/api/committee-terms', ['label' => 'X', 'starts_on' => '2032-01-01', 'ends_on' => '2031-01-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['ends_on']);
    $this->actingAs($admin, 'sanctum')->postJson('/api/committee-terms', ['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06'])
        ->assertCreated()->assertJsonPath('data.label', '2029–2032');
});

it('edits a term without tripping over its own dates', function () {
    $term = CommitteeTerm::factory()->create(['label' => 'Old', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->putJson("/api/committee-terms/{$term->id}", ['label' => '2026–2029'])
        ->assertOk()->assertJsonPath('data.label', '2026–2029');
});

it('moves full-term entries with the term and clamps the rest', function () {
    $term = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $full = ExecutiveCommitteeMember::factory()->for($term, 'term')->create();
    $early = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2027-03-31']);
    $late = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_from' => '2028-10-01']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->putJson("/api/committee-terms/{$term->id}", ['ends_on' => '2028-06-30'])->assertOk();

    expect($full->fresh()->served_to->toDateString())->toBe('2028-06-30')
        ->and($early->fresh()->served_to->toDateString())->toBe('2027-03-31')
        ->and($late->fresh()->served_from->toDateString())->toBe('2028-06-30')
        ->and($late->fresh()->served_to->toDateString())->toBe('2028-06-30');
});

it('refuses to delete a term that has self-declarations', function () {
    $term = CommitteeTerm::factory()->create();
    SelfDeclaration::factory()->create(['committee_term_id' => $term->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->deleteJson("/api/committee-terms/{$term->id}")
        ->assertUnprocessable()->assertJsonPath('message', "This term has self-declarations and can't be deleted.");
});

it('deletes a term with its entries and their files', function () {
    $term = CommitteeTerm::factory()->create();
    Storage::disk('public')->put('about-us/executive-committee/p.jpg', 'x');
    Storage::disk('public')->put('about-us/executive-committee/signatures/s.png', 'x');
    Storage::disk('public')->put('about-us/advisory-body/a.jpg', 'x');
    ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['photo' => 'about-us/executive-committee/p.jpg', 'signature' => 'about-us/executive-committee/signatures/s.png']);
    AdvisoryBodyMember::factory()->create(['committee_term_id' => $term->id, 'photo' => 'about-us/advisory-body/a.jpg']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->deleteJson("/api/committee-terms/{$term->id}")->assertNoContent();

    Storage::disk('public')->assertMissing(['about-us/executive-committee/p.jpg', 'about-us/executive-committee/signatures/s.png', 'about-us/advisory-body/a.jpg']);
    expect(ExecutiveCommitteeMember::count())->toBe(0)->and(AdvisoryBodyMember::count())->toBe(0);
});

it('deletes sub-committee photos with the term', function () {
    $term = CommitteeTerm::factory()->create();
    Storage::disk('public')->put('committees/sub-committees/s.jpg', 'x');
    SubCommitteeMember::factory()->create(['committee_term_id' => $term->id, 'photo' => 'committees/sub-committees/s.jpg']);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->deleteJson("/api/committee-terms/{$term->id}")->assertNoContent();

    Storage::disk('public')->assertMissing('committees/sub-committees/s.jpg');
    expect(SubCommitteeMember::count())->toBe(0);
});

it('forbids members from managing terms', function () {
    $term = CommitteeTerm::factory()->create();
    $member = User::factory()->member()->create();

    $this->actingAs($member, 'sanctum')
        ->postJson('/api/committee-terms', ['label' => 'X', 'starts_on' => '2030-01-01', 'ends_on' => '2031-01-01'])
        ->assertForbidden();
    $this->actingAs($member, 'sanctum')->deleteJson("/api/committee-terms/{$term->id}")->assertForbidden();
});
