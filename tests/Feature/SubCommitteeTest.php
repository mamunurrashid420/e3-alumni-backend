<?php

use App\Enums\SubCommittee;
use App\Models\CommitteeTerm;
use App\Models\SubCommitteeMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-06-01');
    $this->past = CommitteeTerm::factory()->create(['label' => '2023–2026', 'starts_on' => '2023-01-07', 'ends_on' => '2026-01-06']);
    $this->current = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $this->upcoming = CommitteeTerm::factory()->create(['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
    $this->row = fn (array $attributes = []) => SubCommitteeMember::factory()->create(array_merge([
        'committee_term_id' => $this->current->id,
        'committee' => SubCommittee::Sports,
    ], $attributes));
});

it('lists the current term of one committee in sort order', function () {
    ($this->row)(['name' => 'B', 'sort_order' => 2]);
    ($this->row)(['name' => 'A', 'sort_order' => 1]);
    ($this->row)(['name' => 'W', 'committee' => SubCommittee::Women]);
    ($this->row)(['name' => 'Old', 'committee_term_id' => $this->past->id]);

    $response = $this->getJson('/api/sub-committees?committee=sports')->assertOk();

    expect($response->json('term.id'))->toBe($this->current->id)
        ->and(array_column($response->json('data'), 'name'))->toBe(['A', 'B']);
});

it('lists a past term by id and hides upcoming terms from the public', function () {
    ($this->row)(['name' => 'Old', 'committee_term_id' => $this->past->id]);

    $this->getJson("/api/sub-committees?committee=sports&term={$this->past->id}")
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Old');
    $this->getJson("/api/sub-committees?committee=sports&term={$this->upcoming->id}")->assertNotFound();
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson("/api/sub-committees?committee=sports&term={$this->upcoming->id}")
        ->assertOk();
});

it('hides remarks from the public and members but shows them to super admins', function () {
    ($this->row)(['remarks' => 'internal']);

    $this->getJson('/api/sub-committees?committee=sports')->assertOk()->assertJsonMissingPath('data.0.remarks');
    $this->actingAs(User::factory()->member()->create(), 'sanctum')
        ->getJson('/api/sub-committees?committee=sports')
        ->assertOk()
        ->assertJsonMissingPath('data.0.remarks');
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson('/api/sub-committees?committee=sports')
        ->assertOk()
        ->assertJsonPath('data.0.remarks', 'internal');
});

it('rejects a missing or unknown committee', function () {
    $this->getJson('/api/sub-committees')->assertUnprocessable()->assertJsonValidationErrors('committee');
    $this->getJson('/api/sub-committees?committee=nope')->assertUnprocessable()->assertJsonValidationErrors('committee');
});

it('searches name, mobile, village and designation', function () {
    ($this->row)(['name' => 'Rahim', 'village' => 'Jahapur', 'designation' => null, 'mobile_number' => '01711']);
    ($this->row)(['name' => 'Karim', 'village' => 'Babuganj', 'designation' => 'Convener', 'mobile_number' => '01922']);

    expect(array_column($this->getJson('/api/sub-committees?committee=sports&search=JAHA')->json('data'), 'name'))->toBe(['Rahim'])
        ->and(array_column($this->getJson('/api/sub-committees?committee=sports&search=conv')->json('data'), 'name'))->toBe(['Karim'])
        ->and(array_column($this->getJson('/api/sub-committees?committee=sports&search=0192')->json('data'), 'name'))->toBe(['Karim']);
});

it('returns no term when none has started', function () {
    CommitteeTerm::query()->delete();

    $this->getJson('/api/sub-committees?committee=sports')
        ->assertOk()
        ->assertJsonPath('term', null)
        ->assertJsonCount(0, 'data');
});
