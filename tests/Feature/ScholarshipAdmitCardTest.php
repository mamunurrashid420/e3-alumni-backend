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
        'exam_date' => '2026-12-26',
        'results_published_on' => '2027-01-15',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.has_admit_card', true)
        ->assertJsonPath('data.exam_title', 'SPECIAL SCHOLARSHIP EXAMINATION-2027')
        ->assertJsonPath('data.exam_centre', 'Jahapur Secondary School')
        ->assertJsonPath('data.exam_year', 2027)
        ->assertJsonPath('data.exam_subjects', ['Bangla', 'English'])
        ->assertJsonPath('data.exam_instructions', 'Mandatory: Bring the card.')
        ->assertJsonPath('data.exam_date', '2026-12-26')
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
        'applicant_signature' => UploadedFile::fake()->image('s.jpg'),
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
        'applicant_signature' => UploadedFile::fake()->image('s.jpg'),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['scholarship_id']);
});

it('assigns roll numbers from one counter across scholarships', function () {
    $a = examScholarship(['title' => 'A']);
    $b = examScholarship(['title' => 'B']);
    $first = ScholarshipApplication::factory()->create(['scholarship_id' => $a->id]);
    $second = ScholarshipApplication::factory()->create(['scholarship_id' => $b->id]);
    $third = ScholarshipApplication::factory()->create(['scholarship_id' => $a->id]);

    foreach ([$first, $second, $third] as $application) {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/scholarship-applications/{$application->id}/approve")
            ->assertSuccessful();
    }

    expect($first->fresh()->roll_number)->toBe(1)
        ->and($second->fresh()->roll_number)->toBe(2)
        ->and($third->fresh()->roll_number)->toBe(3);
});

it('returns the roll number in the approve response', function () {
    $application = ScholarshipApplication::factory()->create(['scholarship_id' => examScholarship()->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/approve")
        ->assertJsonPath('data.roll_number', 1);
});

it('does not change roll number when approve is repeated', function () {
    $application = ScholarshipApplication::factory()->create(['scholarship_id' => examScholarship()->id]);

    $this->actingAs($this->admin, 'sanctum')->postJson("/api/scholarship-applications/{$application->id}/approve");
    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/approve")
        ->assertUnprocessable();

    expect($application->fresh()->roll_number)->toBe(1);
});

it('does not give rejected applications a roll number', function () {
    $application = ScholarshipApplication::factory()->create(['scholarship_id' => examScholarship()->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/reject", ['rejected_reason' => 'Incomplete'])
        ->assertSuccessful();

    expect($application->fresh()->roll_number)->toBeNull();
});

it('backfills roll numbers for already approved applications', function () {
    $scholarship = examScholarship();
    $later = ScholarshipApplication::factory()->approved()->create([
        'scholarship_id' => $scholarship->id,
        'approved_at' => now()->subDay(),
    ]);
    $earlier = ScholarshipApplication::factory()->approved()->create([
        'scholarship_id' => $scholarship->id,
        'approved_at' => now()->subDays(2),
    ]);
    $pending = ScholarshipApplication::factory()->create(['scholarship_id' => $scholarship->id]);

    (require database_path('migrations/2026_11_16_100002_backfill_scholarship_application_roll_numbers.php'))->up();

    expect($earlier->fresh()->roll_number)->toBe(1)
        ->and($later->fresh()->roll_number)->toBe(2)
        ->and($pending->fresh()->roll_number)->toBeNull();
});

it('streams the photo to super admins only', function () {
    $path = UploadedFile::fake()->image('p.jpg')->storeAs('scholarship-applications', 'photo_test.jpg', 'public');
    $application = ScholarshipApplication::factory()->create([
        'scholarship_id' => examScholarship()->id,
        'photo' => $path,
    ]);
    $url = "/api/scholarship-applications/{$application->id}/photo";

    $this->actingAs($this->admin, 'sanctum')->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertForbidden();
});

it('requires login for the photo', function () {
    $application = ScholarshipApplication::factory()->create(['scholarship_id' => examScholarship()->id]);

    $this->getJson("/api/scholarship-applications/{$application->id}/photo")->assertUnauthorized();
});

it('returns 404 when there is no photo', function () {
    $application = ScholarshipApplication::factory()->create(['scholarship_id' => examScholarship()->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/scholarship-applications/{$application->id}/photo")
        ->assertNotFound();
});
