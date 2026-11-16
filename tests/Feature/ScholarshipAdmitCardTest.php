<?php

use App\Models\Scholarship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
});

it('stores exam details on a scholarship', function () {
    $response = $this->actingAs($this->admin, 'sanctum')->postJson('/api/scholarships', [
        'title' => 'Special Scholarship',
        'has_admit_card' => true,
        'exam_title' => 'SPECIAL SCHOLARSHIP EXAMINATION-2027',
        'exam_centre' => 'Jahapur Secondary School',
        'exam_year' => 2027,
        'exam_subjects' => ['Bangla', 'English'],
        'exam_instructions' => 'Mandatory: Bring the card.',
        'results_published_on' => '2027-01-15',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.has_admit_card', true)
        ->assertJsonPath('data.exam_title', 'SPECIAL SCHOLARSHIP EXAMINATION-2027')
        ->assertJsonPath('data.exam_centre', 'Jahapur Secondary School')
        ->assertJsonPath('data.exam_year', 2027)
        ->assertJsonPath('data.exam_subjects', ['Bangla', 'English'])
        ->assertJsonPath('data.exam_instructions', 'Mandatory: Bring the card.')
        ->assertJsonPath('data.results_published_on', '2027-01-15');
});

it('requires exam details when admit card is on', function () {
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/scholarships', [
        'title' => 'Special Scholarship',
        'has_admit_card' => true,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['exam_title', 'exam_centre', 'exam_year', 'exam_subjects', 'exam_instructions']);
});

it('requires exam details when admit card is switched on by an update', function () {
    $scholarship = Scholarship::create(['title' => 'Plain']);

    $this->actingAs($this->admin, 'sanctum')->putJson("/api/scholarships/{$scholarship->id}", [
        'has_admit_card' => true,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['exam_title', 'exam_centre', 'exam_year', 'exam_subjects', 'exam_instructions']);
});

it('does not require exam details when admit card is off', function () {
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/scholarships', [
        'title' => 'Regular Scholarship',
    ])->assertCreated()
        ->assertJsonPath('data.has_admit_card', false)
        ->assertJsonPath('data.exam_subjects', null);
});

it('exposes has_admit_card on the public list', function () {
    Scholarship::create([
        'title' => 'Talent Hunt',
        'is_active' => true,
        'has_admit_card' => true,
        'exam_title' => 'TALENT HUNT-2026',
        'exam_centre' => 'Jahapur',
        'exam_year' => 2026,
        'exam_subjects' => ['Bangla'],
        'exam_instructions' => 'Mandatory: Bring the card.',
    ]);

    $this->getJson('/api/scholarships')
        ->assertSuccessful()
        ->assertJsonPath('data.0.has_admit_card', true)
        ->assertJsonPath('data.0.exam_year', 2026);
});

it('rejects a null admit card flag instead of failing on save', function () {
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/scholarships', [
        'title' => 'Regular Scholarship',
        'has_admit_card' => null,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['has_admit_card']);
});
