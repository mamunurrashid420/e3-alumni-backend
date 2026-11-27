<?php

use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

it('seeds the five starting programs', function () {
    expect(Program::query()->orderBy('sort_order')->pluck('title')->all())->toBe([
        'Academic Coaching',
        'Model Tests',
        'Special Care',
        'Training & Courses',
        'Relevant Contacts',
    ]);
});

it('lists only visible programs publicly', function () {
    Program::query()->where('title', 'Model Tests')->update(['is_visible' => false]);

    $this->getJson('/api/programs')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.title', 'Academic Coaching')
        ->assertJsonPath('data.1.title', 'Special Care')
        ->assertJsonStructure(['data' => [['id', 'title', 'description', 'details', 'icon', 'photo_url', 'is_visible', 'sort_order']]]);

    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin, 'sanctum')->getJson('/api/programs')->assertJsonCount(5, 'data');
});

it('creates a program with a photo', function () {
    $admin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($admin, 'sanctum')->post('/api/programs', [
        'title' => 'Debate Club',
        'description' => 'Weekly debate practice.',
        'icon' => 'trophy',
        'photo' => UploadedFile::fake()->image('p.jpg'),
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.title', 'Debate Club')
        ->assertJsonPath('data.icon', 'trophy')
        ->assertJsonPath('data.sort_order', 6)
        ->assertJsonPath('data.is_visible', true);

    $program = Program::query()->where('title', 'Debate Club')->first();
    expect($program->photo)->toStartWith('programs/program_');
    Storage::disk('public')->assertExists($program->photo);
    expect($response->json('data.photo_url'))->toEndWith($program->photo);
});

it('validates programs', function (array $payload, string $errorKey) {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/programs', array_merge(['title' => 'Ok', 'description' => 'Ok', 'icon' => 'heart'], $payload))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$errorKey]);
})->with([
    'missing title' => [['title' => ''], 'title'],
    'long title' => [['title' => str_repeat('a', 61)], 'title'],
    'long description' => [['description' => str_repeat('a', 201)], 'description'],
    'unknown icon' => [['icon' => 'rocket'], 'icon'],
    'long details' => [['details' => str_repeat('a', 20001)], 'details'],
]);

it('stores cleaned details', function () {
    $admin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/programs', [
        'title' => 'Debate Club',
        'description' => 'Weekly debate practice.',
        'icon' => 'trophy',
        'details' => '<p>Hi <strong>there</strong></p><script>alert(1)</script><p><a href="https://x.org">l</a></p>',
    ])->assertCreated();

    $details = $response->json('data.details');
    expect($details)->toContain('<strong>there</strong>')
        ->toContain('href="https://x.org"')
        ->not->toContain('<script');
});

it('stores an empty editor as no details', function () {
    $admin = User::factory()->superAdmin()->create();
    $program = Program::factory()->create(['details' => '<p>Old</p>']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/programs/{$program->id}", ['details' => '<p></p>'])
        ->assertOk()
        ->assertJsonPath('data.details', null);

    expect($program->fresh()->details)->toBeNull();
});

it('keeps details when an update leaves them out', function () {
    $admin = User::factory()->superAdmin()->create();
    $program = Program::factory()->create(['details' => '<p>Keep</p>']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/programs/{$program->id}", ['is_visible' => false])
        ->assertOk()
        ->assertJsonPath('data.details', '<p>Keep</p>');
});

it('keeps long Bangla details whole', function () {
    $admin = User::factory()->superAdmin()->create();
    $program = Program::factory()->create();
    $details = '<p>'.str_repeat('বাংলা', 3000).'</p>';

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/programs/{$program->id}", ['details' => $details])
        ->assertOk();

    expect($program->fresh()->details)->toBe($details);
});

it('updates and replaces the photo', function () {
    $admin = User::factory()->superAdmin()->create();
    Storage::disk('public')->put('programs/old.jpg', 'x');
    $program = Program::factory()->create(['photo' => 'programs/old.jpg']);

    $this->actingAs($admin, 'sanctum')->post("/api/programs/{$program->id}", [
        '_method' => 'PUT',
        'title' => 'Renamed',
        'photo' => UploadedFile::fake()->image('new.jpg'),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Renamed');

    Storage::disk('public')->assertMissing('programs/old.jpg');
    Storage::disk('public')->assertExists($program->fresh()->photo);
});

it('removes a photo on request', function () {
    $admin = User::factory()->superAdmin()->create();
    Storage::disk('public')->put('programs/old.jpg', 'x');
    $program = Program::factory()->create(['photo' => 'programs/old.jpg']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/programs/{$program->id}", ['remove_photo' => true])
        ->assertOk()
        ->assertJsonPath('data.photo_url', null);

    Storage::disk('public')->assertMissing('programs/old.jpg');
});

it('deletes a program and its photo', function () {
    $admin = User::factory()->superAdmin()->create();
    Storage::disk('public')->put('programs/old.jpg', 'x');
    $program = Program::factory()->create(['photo' => 'programs/old.jpg']);

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/programs/{$program->id}")->assertNoContent();

    expect(Program::query()->find($program->id))->toBeNull();
    Storage::disk('public')->assertMissing('programs/old.jpg');
});

it('reorders programs', function () {
    $admin = User::factory()->superAdmin()->create();
    $ids = Program::query()->orderBy('sort_order')->pluck('id')->reverse()->values()->all();

    $this->actingAs($admin, 'sanctum')->postJson('/api/programs/reorder', ['ids' => $ids])->assertOk();

    expect(Program::query()->orderBy('sort_order')->pluck('id')->all())->toBe($ids);
    expect(Program::query()->find($ids[0])->sort_order)->toBe(1);
});

it('rejects a reorder that does not list every program exactly once', function (Closure $makeIds) {
    $admin = User::factory()->superAdmin()->create();
    $before = Program::query()->orderBy('sort_order')->pluck('sort_order', 'id')->all();
    $ids = Program::query()->orderBy('sort_order')->pluck('id')->reverse()->values()->all();

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/programs/reorder', ['ids' => $makeIds($ids)])
        ->assertUnprocessable();

    expect(Program::query()->orderBy('sort_order')->pluck('sort_order', 'id')->all())->toBe($before);
})->with([
    'missing an id' => [fn () => fn (array $ids) => array_slice($ids, 1)],
    'duplicated id' => [fn () => fn (array $ids) => [...array_slice($ids, 1), $ids[1]]],
    'unknown id' => [fn () => fn (array $ids) => [...array_slice($ids, 1), 999999]],
]);

it('forbids members from writing programs', function () {
    $member = User::factory()->member()->create();
    $program = Program::query()->first();
    $this->actingAs($member, 'sanctum');

    $this->postJson('/api/programs', ['title' => 'x', 'description' => 'x', 'icon' => 'heart'])->assertForbidden();
    $this->putJson("/api/programs/{$program->id}", ['title' => 'x'])->assertForbidden();
    $this->deleteJson("/api/programs/{$program->id}")->assertForbidden();
    $this->postJson('/api/programs/reorder', ['ids' => [$program->id]])->assertForbidden();
});

it('rejects a reorder whose ids are not a plain list', function () {
    $admin = User::factory()->superAdmin()->create();
    $ids = Program::query()->orderBy('sort_order')->pluck('id')->all();
    $keyed = array_combine(array_map(fn (int $i): string => 'k'.$i, array_keys($ids)), $ids);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/programs/reorder', ['ids' => $keyed])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids']);
});

it('shows a visible program', function () {
    $program = Program::factory()->create(['title' => 'Debate Club', 'details' => '<p>More</p>']);

    $this->getJson("/api/programs/{$program->id}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Debate Club')
        ->assertJsonPath('data.details', '<p>More</p>');
});

it('hides a hidden program except from a super admin', function () {
    $program = Program::factory()->create(['is_visible' => false]);

    $this->getJson("/api/programs/{$program->id}")->assertNotFound();

    $member = User::factory()->member()->create();
    $this->actingAs($member, 'sanctum')->getJson("/api/programs/{$program->id}")->assertNotFound();

    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin, 'sanctum')->getJson("/api/programs/{$program->id}")->assertOk();
});

it('returns 404 for an unknown program', function () {
    $this->getJson('/api/programs/999999')->assertNotFound();
});

it('returns 404 for a non-numeric program id', function () {
    $this->getJson('/api/programs/abc')->assertNotFound();
});
