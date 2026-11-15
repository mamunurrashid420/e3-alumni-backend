<?php

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\SelfDeclaration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->travelTo('2027-06-15');
    $this->term = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $this->post = MemberType::factory()->create(['name' => 'Treasurer']);
});

function fileDeclaration(User $user, int $postId): TestResponse
{
    return test()->actingAs($user, 'sanctum')->post('/api/self-declarations', [
        'name' => 'Me',
        'signature_file' => UploadedFile::fake()->create('s.jpg', 100, 'image/jpeg'),
        'secondary_member_type_id' => $postId,
        'date' => now()->toDateString(),
    ], ['Accept' => 'application/json']);
}

it('files into the term containing today', function () {
    fileDeclaration(User::factory()->member()->create(), $this->post->id)->assertCreated();

    expect(SelfDeclaration::sole()->committee_term_id)->toBe($this->term->id);
});

it('refuses filing between terms', function () {
    $this->travelTo('2029-02-01');

    fileDeclaration(User::factory()->member()->create(), $this->post->id)
        ->assertUnprocessable()->assertJsonPath('message', 'Self-declarations for the next committee are not open yet.');
});

it('lets a member who already has a secondary type file for this term', function () {
    $member = User::factory()->member()->create(['secondary_member_type_id' => $this->post->id]);

    fileDeclaration($member, $this->post->id)->assertCreated();
});

it('refuses a second declaration once one is approved in the same term', function () {
    $member = User::factory()->member()->create();
    SelfDeclaration::factory()->approved()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id]);

    fileDeclaration($member, $this->post->id)->assertUnprocessable()
        ->assertJsonPath('message', 'Your self-declaration for this committee term is already approved.');
});

it('allows filing again in a new term after an approved one in the old term', function () {
    $member = User::factory()->member()->create();
    SelfDeclaration::factory()->approved()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id]);
    $next = CommitteeTerm::factory()->create(['starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
    $this->travelTo('2029-02-01');

    fileDeclaration($member, $this->post->id)->assertCreated();
    expect(SelfDeclaration::latest('id')->first()->committee_term_id)->toBe($next->id);
});

it('adds the member to the term committee on approval and does not set the secondary type', function () {
    $member = User::factory()->member()->create(['name' => 'Arif', 'secondary_member_type_id' => null]);
    $decl = SelfDeclaration::factory()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")
        ->assertOk()->assertJsonPath('added_to_committee', true)
        ->assertJsonPath('message', 'Self-declaration approved. Arif was added to the 2026–2029 executive committee as Treasurer.')
        ->assertJsonPath('self_declaration.committee_term.label', '2026–2029');

    $entry = ExecutiveCommitteeMember::sole();
    expect($entry->user_id)->toBe($member->id)
        ->and($entry->member_type_id)->toBe($this->post->id)
        ->and($entry->name)->toBeNull()
        ->and($entry->served_from->toDateString())->toBe('2026-01-07')
        ->and($entry->served_to->toDateString())->toBe('2029-01-06')
        ->and($member->fresh()->secondary_member_type_id)->toBeNull();
});

it('places an approved member after the last entry', function () {
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 7]);
    $decl = SelfDeclaration::factory()->create(['committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")->assertOk();

    expect(ExecutiveCommitteeMember::where('user_id', $decl->user_id)->sole()->sort_order)->toBe(8);
});

it('does not add a second entry when the member already holds that post in the term', function () {
    $member = User::factory()->member()->create(['name' => 'Arif']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $this->post->id]);
    $decl = SelfDeclaration::factory()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")
        ->assertJsonPath('added_to_committee', false)
        ->assertJsonPath('message', 'Self-declaration approved. Arif is already on the 2026–2029 executive committee as Treasurer.');
    expect(ExecutiveCommitteeMember::count())->toBe(1);
});

it('puts a late approval into the declaration term, not the current one', function () {
    $decl = SelfDeclaration::factory()->create(['committee_term_id' => $this->term->id, 'secondary_member_type_id' => $this->post->id]);
    CommitteeTerm::factory()->create(['starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
    $this->travelTo('2029-03-01');

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->postJson("/api/self-declarations/{$decl->id}/approve")->assertOk();

    expect(ExecutiveCommitteeMember::sole()->committee_term_id)->toBe($this->term->id);
});

it('tells the member the open term and their declaration in it', function () {
    $member = User::factory()->member()->create();
    SelfDeclaration::factory()->rejected()->create(['user_id' => $member->id, 'committee_term_id' => $this->term->id, 'rejected_reason' => 'Blurry', 'secondary_member_type_id' => $this->post->id]);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/self-declaration')->assertOk()
        ->assertJsonPath('term.label', '2026–2029')
        ->assertJsonPath('declaration.status', 'REJECTED')
        ->assertJsonPath('declaration.rejected_reason', 'Blurry')
        ->assertJsonPath('declaration.secondary_member_type.name', 'Treasurer');
});

it('tells the member nothing is open between terms', function () {
    $this->travelTo('2029-02-01');

    $this->actingAs(User::factory()->member()->create(), 'sanctum')->getJson('/api/user/self-declaration')->assertOk()
        ->assertJsonPath('term', null)
        ->assertJsonPath('declaration', null);
});

it('ignores declarations from earlier terms in the member status', function () {
    $member = User::factory()->member()->create();
    $old = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    SelfDeclaration::factory()->approved()->create(['user_id' => $member->id, 'committee_term_id' => $old->id]);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/self-declaration')->assertJsonPath('declaration', null);
});

it('filters the admin list by term', function () {
    $old = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    SelfDeclaration::factory()->create(['committee_term_id' => $old->id]);
    SelfDeclaration::factory()->create(['committee_term_id' => $this->term->id]);

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->getJson("/api/self-declarations?term={$this->term->id}")
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.committee_term.label', '2026–2029');
});
