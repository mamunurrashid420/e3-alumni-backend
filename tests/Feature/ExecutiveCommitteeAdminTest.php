<?php

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->travelTo('2027-06-15');
    $this->admin = User::factory()->superAdmin()->create();
    $this->term = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
});

it('adds a typed entry with term dates and next sort order by default', function () {
    $post = MemberType::where('name', 'Executive Member')->sole();
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 4]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', [
        'committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'name' => 'Hafsa',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Hafsa')
        ->assertJsonPath('data.post.name', 'Executive Member')
        ->assertJsonPath('data.served_from', '2026-01-07')
        ->assertJsonPath('data.served_to', '2029-01-06')
        ->assertJsonPath('data.sort_order', 5);
});

it('requires a name for typed entries but not for linked ones', function () {
    $post = MemberType::factory()->create();
    $member = User::factory()->member()->create(['name' => 'Linked Person', 'member_id' => 'G-2000-0001']);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $post->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'user_id' => $member->id])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Linked Person')
        ->assertJsonPath('data.member_id', 'G-2000-0001')
        ->assertJsonPath('data.typed_name', null);
});

it('refuses to link a super admin account', function () {
    $post = MemberType::factory()->create();

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'user_id' => $this->admin->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
});

it('rejects served dates outside the term or out of order', function () {
    $post = MemberType::factory()->create();

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', [
        'committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'name' => 'X', 'served_from' => '2026-01-06',
    ])->assertUnprocessable()->assertJsonValidationErrors(['served_from']);
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/executive-committee', [
        'committee_term_id' => $this->term->id, 'member_type_id' => $post->id, 'name' => 'X', 'served_from' => '2027-06-01', 'served_to' => '2027-05-01',
    ])->assertUnprocessable()->assertJsonValidationErrors(['served_to']);
});

it('accepts a signature only for President or Secretary General', function () {
    $treasurer = MemberType::factory()->create(['name' => 'Treasurer']);
    $president = MemberType::factory()->create(['name' => 'President']);

    $this->actingAs($this->admin, 'sanctum')->post('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $treasurer->id, 'name' => 'T', 'signature' => UploadedFile::fake()->image('s.jpg')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['signature' => 'A signature can only be added for the President or Secretary General.']);

    $response = $this->actingAs($this->admin, 'sanctum')->post('/api/executive-committee', ['committee_term_id' => $this->term->id, 'member_type_id' => $president->id, 'name' => 'P', 'signature' => UploadedFile::fake()->image('s.jpg')], ['Accept' => 'application/json'])
        ->assertCreated();
    expect($response->json('data.signature'))->toContain('about-us/executive-committee/signatures/');
    Storage::disk('public')->assertExists(ExecutiveCommitteeMember::sole()->signature);
});

it('drops the signature file when the post changes away from President', function () {
    $president = MemberType::factory()->create(['name' => 'President']);
    $other = MemberType::factory()->create(['name' => 'Treasurer']);
    Storage::disk('public')->put('about-us/executive-committee/signatures/s.png', 'x');
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['member_type_id' => $president->id, 'signature' => 'about-us/executive-committee/signatures/s.png']);

    $this->actingAs($this->admin, 'sanctum')->post("/api/executive-committee/{$entry->id}", ['_method' => 'PUT', 'member_type_id' => $other->id], ['Accept' => 'application/json'])->assertOk();

    Storage::disk('public')->assertMissing('about-us/executive-committee/signatures/s.png');
    expect($entry->fresh()->signature)->toBeNull();
});

it('replaces and removes photos on update', function () {
    Storage::disk('public')->put('about-us/executive-committee/old.jpg', 'x');
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['photo' => 'about-us/executive-committee/old.jpg']);

    $this->actingAs($this->admin, 'sanctum')->post("/api/executive-committee/{$entry->id}", ['_method' => 'PUT', 'photo' => UploadedFile::fake()->image('new.jpg')], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertMissing('about-us/executive-committee/old.jpg');
    $newPhoto = $entry->fresh()->photo;
    Storage::disk('public')->assertExists($newPhoto);

    $this->actingAs($this->admin, 'sanctum')->post("/api/executive-committee/{$entry->id}", ['_method' => 'PUT', 'remove_photo' => '1'], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertMissing($newPhoto);
    expect($entry->fresh()->photo)->toBeNull();
});

it('validates updated served dates against the term', function () {
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create();

    $this->actingAs($this->admin, 'sanctum')->putJson("/api/executive-committee/{$entry->id}", ['served_to' => '2029-02-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['served_to']);
});

it('lists one term in order and deletes an entry with its files', function () {
    $b = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 2]);
    Storage::disk('public')->put('about-us/executive-committee/a.jpg', 'x');
    $a = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create(['sort_order' => 1, 'photo' => 'about-us/executive-committee/a.jpg']);
    ExecutiveCommitteeMember::factory()->create(['committee_term_id' => CommitteeTerm::factory()->past()->create()->id]);

    $this->actingAs($this->admin, 'sanctum')->getJson("/api/executive-committee?term={$this->term->id}")
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $a->id)->assertJsonPath('data.1.id', $b->id);

    $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/executive-committee/{$a->id}")->assertNoContent();
    Storage::disk('public')->assertMissing('about-us/executive-committee/a.jpg');
});

it('forbids members', function () {
    $this->actingAs(User::factory()->member()->create(), 'sanctum')
        ->getJson("/api/executive-committee?term={$this->term->id}")->assertForbidden();
});

it('accepts jpg and png signatures but not a pdf', function () {
    $president = MemberType::firstOrCreate(['name' => MemberType::PRESIDENT]);
    $payload = ['committee_term_id' => $this->term->id, 'member_type_id' => $president->id, 'name' => 'P'];
    $pdf = ['signature' => UploadedFile::fake()->create('s.pdf', 10, 'application/pdf')];
    $json = ['Accept' => 'application/json'];

    $this->actingAs($this->admin, 'sanctum')
        ->post('/api/executive-committee', $payload + $pdf, $json)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['signature' => 'The signature must be a JPG or PNG image.']);

    $id = $this->post('/api/executive-committee', $payload + ['signature' => UploadedFile::fake()->image('s.png')], $json)
        ->assertCreated()->json('data.id');
    $this->post("/api/executive-committee/{$id}", ['_method' => 'PUT', 'signature' => UploadedFile::fake()->image('s.jpg')], $json)
        ->assertSuccessful();
    $this->post("/api/executive-committee/{$id}", ['_method' => 'PUT'] + $pdf, $json)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['signature']);
});
