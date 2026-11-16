<?php

use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

function examScholarship(array $overrides = []): Scholarship
{
    return Scholarship::create(array_merge([
        'title' => 'Special Scholarship 2027',
        'is_active' => true,
        'has_admit_card' => true,
        'exam_title' => 'SPECIAL SCHOLARSHIP EXAMINATION-2027',
        'exam_centre' => 'Jahapur Secondary School',
        'exam_year' => 2027,
        'exam_subjects' => ['Bangla', 'English'],
        'exam_instructions' => 'Mandatory: Bring the card.',
    ], $overrides));
}

/**
 * @return array<string, mixed>
 */
function baseApplication(Scholarship $scholarship): array
{
    return [
        'scholarship_id' => $scholarship->id,
        'applicant_name' => 'Rahim Uddin',
        'applicant_phone' => '01711111111',
        'applicant_signature' => UploadedFile::fake()->image('s.png'),
    ];
}

/**
 * @return array<string, mixed>
 */
function candidateFields(): array
{
    return [
        'school_name' => 'Jahapur Secondary School',
        'class_or_grade' => 'Seven',
        'eiin' => '102030',
        'father_name' => 'Md. Karim Uddin',
        'mother_name' => 'Mst. Rokeya Begum',
        'date_of_birth' => '2014-05-01',
        'gender' => 'FEMALE',
        'photo' => UploadedFile::fake()->image('p.jpg'),
    ];
}

it('requires candidate fields for an exam scholarship', function () {
    $this->postJson('/api/scholarship-applications', baseApplication(examScholarship()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'eiin', 'father_name', 'mother_name', 'date_of_birth', 'gender', 'photo', 'school_name', 'class_or_grade',
        ]);
});

it('accepts a complete exam application and stores the photo', function () {
    $response = $this->postJson('/api/scholarship-applications', array_merge(
        baseApplication(examScholarship()),
        candidateFields(),
    ));

    $response->assertCreated()
        ->assertJsonPath('data.eiin', '102030')
        ->assertJsonPath('data.father_name', 'Md. Karim Uddin')
        ->assertJsonPath('data.mother_name', 'Mst. Rokeya Begum')
        ->assertJsonPath('data.date_of_birth', '2014-05-01')
        ->assertJsonPath('data.gender', 'FEMALE')
        ->assertJsonPath('data.roll_number', null);

    $application = ScholarshipApplication::firstOrFail();
    expect($application->photo)->toStartWith('scholarship-applications/photo_');
    Storage::disk('public')->assertExists($application->photo);
    expect($response->json('data.photo'))->toBe(Storage::disk('public')->url($application->photo));
});

it('keeps candidate fields optional for a non-exam scholarship', function () {
    $scholarship = Scholarship::create(['title' => 'Regular', 'is_active' => true]);

    $this->postJson('/api/scholarship-applications', baseApplication($scholarship))
        ->assertCreated()
        ->assertJsonPath('data.photo', null);
});

it('rejects an invalid eiin and a future birth date', function () {
    $this->postJson('/api/scholarship-applications', array_merge(
        baseApplication(examScholarship()),
        candidateFields(),
        ['eiin' => '12AB', 'date_of_birth' => now()->addDay()->format('Y-m-d')],
    ))->assertUnprocessable()
        ->assertJsonValidationErrors(['eiin', 'date_of_birth']);
});

it('rejects unknown scholarship without a server error', function () {
    $this->postJson('/api/scholarship-applications', [
        'scholarship_id' => 99999,
        'applicant_name' => 'Rahim Uddin',
        'applicant_phone' => '01711111111',
        'applicant_signature' => UploadedFile::fake()->image('s.png'),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['scholarship_id']);
});
