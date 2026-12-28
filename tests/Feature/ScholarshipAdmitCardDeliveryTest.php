<?php

use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SmsRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    config(['services.bdbulksms.token' => 'test-token', 'app.frontend_url' => 'https://site.test/']);
    Http::preventStrayRequests();
    $this->smsReply = [['status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully']];
    Http::fake(['api.bdbulksms.net/*' => fn () => Http::response($this->smsReply)]);
    $this->admin = User::factory()->superAdmin()->create();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function cardScholarship(array $overrides = []): Scholarship
{
    return Scholarship::create(array_merge([
        'title' => 'Talent Hunt Scholarship',
        'is_active' => true,
        'has_admit_card' => true,
        'exam_title' => 'TALENT HUNT-2027',
        'exam_centre' => 'Jahapur Secondary School',
        'exam_year' => 2027,
        'exam_subjects' => ['Bangla', 'English'],
        'exam_instructions' => 'Mandatory: Bring the card.',
    ], $overrides));
}

function cardCandidate(Scholarship $scholarship): ScholarshipApplication
{
    return ScholarshipApplication::factory()->forExam()->create([
        'scholarship_id' => $scholarship->id,
        'applicant_name' => 'রহিম উদ্দিন',
        'applicant_phone' => '01711111111',
        'school_name' => 'Jahapur Secondary School',
        'class_or_grade' => 'Five',
    ]);
}

it('texts the applicant a nomination message and private link on approval', function () {
    $application = cardCandidate(cardScholarship());

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/approve")
        ->assertSuccessful()
        ->assertJsonPath('sms_status', 'SENT')
        ->assertJsonMissingPath('data.admit_card_token');

    $application->refresh();
    expect($application->admit_card_token)->toHaveLength(20)
        ->and($application->admit_card_sms_sent_at)->not->toBeNull();

    Http::assertSentCount(1);
    Http::assertSent(fn (SmsRequest $request) => $request['to'] === '01711111111'
        && str_contains($request['message'], 'You have been nominated for the scholarship exam.')
        && ! str_contains($request['message'], 'Roll No')
        && ! str_contains($request['message'], 'approved')
        && str_contains($request['message'], "https://site.test/admit-card/{$application->admit_card_token}")
        // One plain-text SMS part: no Bangla, at most 160 characters.
        && mb_check_encoding($request['message'], 'ASCII')
        && strlen($request['message']) <= 160);
});

it('sends nothing for a scholarship without an exam or for a rejection', function () {
    $plain = cardCandidate(Scholarship::create(['title' => 'Regular', 'is_active' => true]));
    $rejected = cardCandidate(cardScholarship());

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$plain->id}/approve")
        ->assertSuccessful()
        ->assertJsonPath('sms_status', 'SKIPPED');
    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$rejected->id}/reject")
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('keeps the approval when the sms fails', function () {
    config(['services.bdbulksms.token' => null]);
    $application = cardCandidate(cardScholarship());

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/approve")
        ->assertSuccessful()
        ->assertJsonPath('sms_status', 'FAILED')
        ->assertJsonPath('data.status', 'APPROVED')
        ->assertJsonPath('data.admit_card_sms_sent_at', null);
});

it('reports a failure when the provider refuses the message', function () {
    $this->smsReply = [['status' => 'FAILED', 'statusmsg' => '+8801711111111 Invalid Number']];
    $application = cardCandidate(cardScholarship());

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/approve")
        ->assertSuccessful()
        ->assertJsonPath('sms_status', 'FAILED')
        ->assertJsonPath('data.status', 'APPROVED')
        ->assertJsonPath('data.admit_card_sms_sent_at', null);
});

it('does not text a broken link when the site address is not set', function () {
    config(['app.frontend_url' => null]);
    $application = cardCandidate(cardScholarship());

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/approve")
        ->assertJsonPath('sms_status', 'FAILED');

    Http::assertNothingSent();
});

it('resends the same link', function () {
    $application = cardCandidate(cardScholarship());
    $this->actingAs($this->admin, 'sanctum')->postJson("/api/scholarship-applications/{$application->id}/approve");
    $token = $application->fresh()->admit_card_token;

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/admit-card-sms")
        ->assertSuccessful()
        ->assertJsonPath('sms_status', 'SENT');

    expect($application->fresh()->admit_card_token)->toBe($token);
    Http::assertSentCount(2);
});

it('does not send a card that is not ready', function () {
    $application = cardCandidate(cardScholarship());

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/scholarship-applications/{$application->id}/admit-card-sms")
        ->assertUnprocessable();
    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/scholarship-applications/{$application->id}/admit-card")
        ->assertUnprocessable();

    Http::assertNothingSent();
});

it('opens the card by its private link without login', function () {
    $photo = UploadedFile::fake()->image('p.png')->storeAs('scholarship-applications', 'p.png', 'public');
    $signature = UploadedFile::fake()->image('s.png')->storeAs('scholarships/convener-signatures', 's.png', 'public');
    $application = cardCandidate(cardScholarship([
        'convener_name' => 'Md. Convener',
        'convener_signature' => $signature,
    ]));
    $candidateSignature = UploadedFile::fake()->image('c.png')->storeAs('scholarship-applications', 'c.png', 'public');
    $application->update(['photo' => $photo, 'applicant_signature' => $candidateSignature]);
    ExecutiveCommitteeMember::factory()->create([
        'member_type_id' => MemberType::firstOrCreate(['name' => MemberType::PRESIDENT])->id,
        'name' => 'Md. President',
    ]);
    $this->actingAs($this->admin, 'sanctum')->postJson("/api/scholarship-applications/{$application->id}/approve");
    $this->app['auth']->forgetGuards();

    $response = $this->getJson('/api/admit-cards/'.$application->fresh()->admit_card_token)
        ->assertSuccessful()
        ->assertJsonPath('data.roll_number', 1)
        ->assertJsonPath('data.applicant_name', 'রহিম উদ্দিন')
        ->assertJsonPath('data.school_name', 'Jahapur Secondary School')
        ->assertJsonPath('data.class_or_grade', 'Five')
        ->assertJsonPath('data.scholarship_name', 'Talent Hunt Scholarship')
        ->assertJsonPath('data.exam_year', 2027)
        ->assertJsonPath('data.signatories.convener.name', 'Md. Convener')
        ->assertJsonPath('data.signatories.president.name', 'Md. President')
        ->assertJsonMissingPath('data.applicant_phone');

    expect($response->json('data.photo'))->toStartWith('data:image/png;base64,')
        ->and($response->json('data.applicant_signature'))->toStartWith('data:image/png;base64,')
        ->and($response->json('data.signatories.convener.signature'))->toStartWith('data:image/png;base64,');
});

it('leaves the candidate signature blank when it was uploaded as a pdf', function () {
    $application = cardCandidate(cardScholarship());
    Storage::disk('public')->put('scholarship-applications/c.pdf', "%PDF-1.4\n%%EOF");
    $application->update(['applicant_signature' => 'scholarship-applications/c.pdf']);
    $this->actingAs($this->admin, 'sanctum')->postJson("/api/scholarship-applications/{$application->id}/approve");

    $this->getJson("/api/scholarship-applications/{$application->id}/admit-card")
        ->assertSuccessful()
        ->assertJsonPath('data.applicant_signature', null);
});

it('gives 404 for unknown links and for cards that are no longer available', function () {
    $scholarship = cardScholarship();
    $application = cardCandidate($scholarship);
    $this->actingAs($this->admin, 'sanctum')->postJson("/api/scholarship-applications/{$application->id}/approve");
    $token = $application->fresh()->admit_card_token;

    $this->getJson('/api/admit-cards/'.str_repeat('x', 20))->assertNotFound();
    $this->getJson("/api/admit-cards/{$token}")->assertSuccessful();

    $scholarship->update(['has_admit_card' => false]);
    $this->getJson("/api/admit-cards/{$token}")->assertNotFound();
});

it('saves, replaces and removes the convener signature', function () {
    $disk = Storage::disk('public');
    $created = $this->actingAs($this->admin, 'sanctum')->post('/api/scholarships', [
        'title' => 'With convener',
        'convener_name' => 'Md. Convener',
        'convener_signature' => UploadedFile::fake()->image('s.jpg'),
    ])->assertCreated()->assertJsonPath('data.convener_name', 'Md. Convener');

    $scholarship = Scholarship::findOrFail($created->json('data.id'));
    $first = $scholarship->convener_signature;
    $disk->assertExists($first);
    expect($created->json('data.convener_signature'))->toBe($disk->url($first));

    $url = "/api/scholarships/{$scholarship->id}";
    $this->post($url, ['_method' => 'PUT', 'title' => 'Renamed'])->assertSuccessful();
    expect($scholarship->fresh()->convener_signature)->toBe($first);

    $this->post($url, ['_method' => 'PUT', 'convener_signature' => UploadedFile::fake()->image('n.jpg')])->assertSuccessful();
    $second = $scholarship->fresh()->convener_signature;
    $disk->assertMissing($first);
    $disk->assertExists($second);

    $this->post($url, ['_method' => 'PUT', 'remove_convener_signature' => '1'])->assertSuccessful();
    $disk->assertMissing($second);
    expect($scholarship->fresh()->convener_signature)->toBeNull();
});

it('deletes the convener signature with the scholarship', function () {
    $path = UploadedFile::fake()->image('s.png')->storeAs('scholarships/convener-signatures', 's.png', 'public');
    $scholarship = cardScholarship(['convener_signature' => $path]);

    $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/scholarships/{$scholarship->id}")->assertNoContent();

    Storage::disk('public')->assertMissing($path);
});

it('refuses a pdf as the convener or applicant signature', function () {
    $file = UploadedFile::fake()->create('s.pdf', 10, 'application/pdf');
    $message = 'The signature must be a JPG or PNG image.';
    $scholarship = cardScholarship();

    $this->postJson('/api/scholarship-applications', [
        'scholarship_id' => $scholarship->id,
        'applicant_signature' => $file,
    ])->assertUnprocessable()->assertJsonValidationErrors(['applicant_signature' => $message]);

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/scholarships', [
        'title' => 'Bad file',
        'convener_signature' => $file,
    ])->assertUnprocessable()->assertJsonValidationErrors(['convener_signature' => $message]);

    $this->post("/api/scholarships/{$scholarship->id}", ['_method' => 'PUT', 'convener_signature' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['convener_signature']);
});

it('accepts jpg and png applicant and convener signatures', function (string $name) {
    $scholarship = Scholarship::create(['title' => 'Regular', 'is_active' => true]);

    $this->postJson('/api/scholarship-applications', [
        'scholarship_id' => $scholarship->id,
        'applicant_name' => 'Rahim Uddin',
        'applicant_phone' => '01711111111',
        'applicant_signature' => UploadedFile::fake()->image($name),
    ])->assertCreated();

    $this->actingAs($this->admin, 'sanctum')->postJson('/api/scholarships', [
        'title' => 'With convener',
        'convener_signature' => UploadedFile::fake()->image($name),
    ])->assertCreated();
})->with(['s.jpg', 's.png']);

it('shows inactive scholarships and signature links to super admins only', function () {
    cardScholarship(['convener_signature' => 'scholarships/convener-signatures/s.png']);
    cardScholarship(['title' => 'Hidden', 'is_active' => false]);

    $this->getJson('/api/scholarships')
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.convener_signature');

    // A real bearer token, as the admin app sends: the route is public, so it must look for one.
    $this->withToken($this->admin->createToken('test')->plainTextToken)
        ->getJson('/api/scholarships')
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.convener_signature', Storage::disk('public')->url('scholarships/convener-signatures/s.png'));
});
