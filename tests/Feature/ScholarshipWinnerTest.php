<?php

use App\Enums\ScholarshipApplicationStatus;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
});

function winnerScholarship(array $overrides = []): Scholarship
{
    return Scholarship::create(array_merge([
        'title' => 'Special Scholarship 2026',
        'is_active' => true,
        'has_admit_card' => true,
        'exam_title' => 'SPECIAL SCHOLARSHIP EXAMINATION-2026',
        'exam_centre' => 'Jahapur Secondary School',
        'exam_year' => 2026,
        'exam_subjects' => ['Bangla'],
        'exam_instructions' => 'Mandatory: Bring the card.',
        'results_published_on' => now()->subDay()->format('Y-m-d'),
    ], $overrides));
}

function approvedCandidate(Scholarship $scholarship, array $overrides = []): ScholarshipApplication
{
    $application = ScholarshipApplication::factory()->forExam()->create(array_merge([
        'scholarship_id' => $scholarship->id,
    ], $overrides));

    DB::transaction(function () use ($application): void {
        $application->update([
            'status' => ScholarshipApplicationStatus::Approved,
            'approved_at' => now(),
        ]);
        $application->assignNextRollNumber();
    });

    return $application->fresh();
}

function markWinner(ScholarshipApplication $application, string $grade): TestResponse
{
    return test()->actingAs(test()->admin, 'sanctum')
        ->putJson("/api/scholarship-applications/{$application->id}/winner", ['scholarship_grade' => $grade]);
}

it('marks an approved exam application as winner and assigns a certificate serial', function () {
    $scholarship = winnerScholarship();
    $first = approvedCandidate($scholarship);
    $second = approvedCandidate($scholarship);

    markWinner($first, 'Talent Pool')
        ->assertSuccessful()
        ->assertJsonPath('data.scholarship_grade', 'Talent Pool')
        ->assertJsonPath('data.certificate_serial', 1);
    markWinner($second, 'General')->assertJsonPath('data.certificate_serial', 2);
});

it('changes the grade without a new serial', function () {
    $application = approvedCandidate(winnerScholarship());

    markWinner($application, 'General');
    markWinner($application, 'Talent Pool')
        ->assertJsonPath('data.scholarship_grade', 'Talent Pool')
        ->assertJsonPath('data.certificate_serial', 1);
});

it('keeps the certificate serial when re-marked', function () {
    $application = approvedCandidate(winnerScholarship());
    markWinner($application, 'Talent Pool');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/scholarship-applications/{$application->id}/winner")
        ->assertSuccessful()
        ->assertJsonPath('data.scholarship_grade', null)
        ->assertJsonPath('data.certificate_serial', 1);

    markWinner($application, 'General')->assertJsonPath('data.certificate_serial', 1);
});

it('refuses to mark pending, rejected or non-exam applications', function () {
    $scholarship = winnerScholarship();
    $pending = ScholarshipApplication::factory()->create(['scholarship_id' => $scholarship->id]);
    $rejected = ScholarshipApplication::factory()->rejected()->create(['scholarship_id' => $scholarship->id]);
    $nonExam = approvedCandidate(Scholarship::create(['title' => 'Regular', 'is_active' => true]));

    foreach ([$pending, $rejected, $nonExam] as $application) {
        markWinner($application, 'General')->assertUnprocessable();
        expect($application->fresh()->scholarship_grade)->toBeNull();
    }
});

it('requires a grade', function () {
    markWinner(approvedCandidate(winnerScholarship()), '')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['scholarship_grade']);
});

it('lists distinct grades for suggestions', function () {
    $scholarship = winnerScholarship();
    markWinner(approvedCandidate($scholarship), 'Talent Pool');
    markWinner(approvedCandidate($scholarship), 'General');
    markWinner(approvedCandidate($scholarship), 'Talent Pool');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/scholarship-grades')
        ->assertSuccessful()
        ->assertExactJson(['data' => ['General', 'Talent Pool']]);
});

it('lists public holders grouped by year, newest first', function () {
    $older = winnerScholarship(['title' => 'Talent Hunt 2025', 'exam_year' => 2025]);
    $newer = winnerScholarship(['title' => 'Special 2026', 'exam_year' => 2026]);
    $oldWinner = approvedCandidate($older, ['applicant_name' => 'Old Winner', 'school_name' => 'Jahapur', 'class_or_grade' => 'Five']);
    $newWinner = approvedCandidate($newer, ['applicant_name' => 'New Winner', 'school_name' => 'Babuganj', 'class_or_grade' => 'Seven']);
    approvedCandidate($newer, ['applicant_name' => 'Not A Winner']);
    markWinner($oldWinner, 'General');
    markWinner($newWinner, 'Talent Pool');

    $this->getJson('/api/scholarship-holders')
        ->assertSuccessful()
        ->assertExactJson(['data' => [
            ['year' => 2026, 'holders' => [[
                'name' => 'New Winner',
                'school_name' => 'Babuganj',
                'class_or_grade' => 'Seven',
                'scholarship_title' => 'Special 2026',
                'scholarship_grade' => 'Talent Pool',
            ]]],
            ['year' => 2025, 'holders' => [[
                'name' => 'Old Winner',
                'school_name' => 'Jahapur',
                'class_or_grade' => 'Five',
                'scholarship_title' => 'Talent Hunt 2025',
                'scholarship_grade' => 'General',
            ]]],
        ]]);
});

it('orders holders within a year by scholarship title, then grade, then roll number', function () {
    $b = winnerScholarship(['title' => 'B Scholarship']);
    $a = winnerScholarship(['title' => 'A Scholarship']);
    markWinner(approvedCandidate($b, ['applicant_name' => 'B1']), 'General');
    markWinner(approvedCandidate($a, ['applicant_name' => 'A-Talent']), 'Talent Pool');
    markWinner(approvedCandidate($a, ['applicant_name' => 'A-General-2']), 'General');
    markWinner(approvedCandidate($a, ['applicant_name' => 'A-General-3']), 'General');

    expect(collect($this->getJson('/api/scholarship-holders')->json('data.0.holders'))->pluck('name')->all())
        ->toBe(['A-General-2', 'A-General-3', 'A-Talent', 'B1']);
});

it('hides holders until results are published', function () {
    $unpublished = winnerScholarship(['results_published_on' => null]);
    $future = winnerScholarship(['results_published_on' => now()->addDay()->format('Y-m-d')]);
    markWinner(approvedCandidate($unpublished), 'General');
    markWinner(approvedCandidate($future), 'General');

    $this->getJson('/api/scholarship-holders')->assertExactJson(['data' => []]);
});

it('shows holders when results are published today', function () {
    markWinner(approvedCandidate(winnerScholarship(['results_published_on' => now()->format('Y-m-d')])), 'General');

    $this->getJson('/api/scholarship-holders')->assertJsonCount(1, 'data');
});

it('includes holders of inactive scholarships', function () {
    $scholarship = winnerScholarship();
    markWinner(approvedCandidate($scholarship), 'General');
    $scholarship->update(['is_active' => false]);

    $this->getJson('/api/scholarship-holders')->assertJsonCount(1, 'data.0.holders');
});

it('gives the certificate signatures of the office holders on the results date', function () {
    Storage::fake('public');
    $sign = fn (string $file): string => UploadedFile::fake()->image($file)->storeAs('signatures', $file, 'public');
    $holder = fn (string $post, string $name, string $from, string $to, ?string $signature) => ExecutiveCommitteeMember::factory()->create([
        'member_type_id' => MemberType::firstOrCreate(['name' => $post])->id,
        'name' => $name,
        'served_from' => $from,
        'served_to' => $to,
        'signature' => $signature,
    ]);
    $holder(MemberType::PRESIDENT, 'Old President', '2026-01-01', '2026-06-30', $sign('old.png'));
    $holder(MemberType::PRESIDENT, 'New President', '2026-07-01', '2029-06-30', null);
    $holder(MemberType::SECRETARY_GENERAL, 'The Secretary', '2026-01-01', '2029-06-30', $sign('sg.png'));
    $application = approvedCandidate(winnerScholarship([
        'results_published_on' => '2026-06-15',
        'convener_name' => 'The Convener',
        'convener_signature' => $sign('convener.png'),
    ]));
    markWinner($application, 'Talent Pool');
    $url = "/api/scholarship-applications/{$application->id}/certificate-signatories";

    $response = $this->getJson($url)
        ->assertSuccessful()
        ->assertJsonPath('data.convener.name', 'The Convener')
        ->assertJsonPath('data.secretary_general.name', 'The Secretary')
        ->assertJsonPath('data.president.name', 'Old President');
    foreach (['convener', 'secretary_general', 'president'] as $post) {
        expect($response->json("data.{$post}.signature"))->toStartWith('data:image/png;base64,');
    }

    $application->scholarship->update(['results_published_on' => '2026-07-15']);
    $this->getJson($url)
        ->assertJsonPath('data.president.name', 'New President')
        ->assertJsonPath('data.president.signature', null);
});

it('gives certificate signatures to super admins and for winners only', function () {
    $application = approvedCandidate(winnerScholarship());
    $url = "/api/scholarship-applications/{$application->id}/certificate-signatories";

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertForbidden();
    $this->actingAs($this->admin, 'sanctum')->getJson($url)->assertUnprocessable();
});

it('protects winner routes', function () {
    $application = approvedCandidate(winnerScholarship());
    $member = User::factory()->create();

    $this->actingAs($member, 'sanctum')
        ->putJson("/api/scholarship-applications/{$application->id}/winner", ['scholarship_grade' => 'General'])
        ->assertForbidden();
    $this->actingAs($member, 'sanctum')
        ->deleteJson("/api/scholarship-applications/{$application->id}/winner")
        ->assertForbidden();
    $this->actingAs($member, 'sanctum')->getJson('/api/scholarship-grades')->assertForbidden();
});

it('requires login for winner routes', function () {
    $application = approvedCandidate(winnerScholarship());

    $this->putJson("/api/scholarship-applications/{$application->id}/winner", ['scholarship_grade' => 'General'])
        ->assertUnauthorized();
    $this->getJson('/api/scholarship-grades')->assertUnauthorized();
});

it('refuses to delete a scholarship that has approved applications', function () {
    $scholarship = winnerScholarship();
    $application = approvedCandidate($scholarship);
    markWinner($application, 'Talent Pool');

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/scholarships/{$scholarship->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This scholarship has approved applications, so it cannot be deleted. Make it inactive instead.');

    expect($scholarship->fresh())->not->toBeNull()
        ->and($application->fresh()->certificate_serial)->toBe(1);
});

it('still deletes a scholarship with only pending or rejected applications', function () {
    $scholarship = winnerScholarship();
    ScholarshipApplication::factory()->create(['scholarship_id' => $scholarship->id]);
    ScholarshipApplication::factory()->rejected()->create(['scholarship_id' => $scholarship->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/scholarships/{$scholarship->id}")
        ->assertNoContent();
});
