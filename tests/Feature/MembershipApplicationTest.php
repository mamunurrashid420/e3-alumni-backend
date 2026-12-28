<?php

use App\Enums\MembershipApplicationStatus;
use App\Mail\MembershipApprovedMail;
use App\Models\MemberProfile;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\MembershipApprovedSms;
use App\PrimaryMemberType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

it('can submit a membership application', function () {
    $data = validApplicationPayload([
        'full_name' => 'John Doe',
        'jsc_year' => 2010,
        'ssc_year' => 2012,
    ]);

    $response = $this->postJson('/api/membership-applications', $data);

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'id',
                'membership_type',
                'full_name',
                'status',
            ],
        ]);

    $this->assertDatabaseHas('membership_applications', [
        'full_name' => 'John Doe',
        'status' => MembershipApplicationStatus::Pending->value,
        'yearly_fee' => 500.0,
        'total_paid_amount' => 500.0,
    ]);
});

it('validates required fields when submitting application', function () {
    $response = $this->postJson('/api/membership-applications', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors([
            'membership_type',
            'full_name',
            'name_bangla',
            'father_name',
            'gender',
            'present_address',
            'permanent_address',
            'mobile_number',
            'profession',
            't_shirt_size',
            'blood_group',
            'payment_years',
        ]);
});

it('calculates yearly fee and total paid amount from membership type and payment years', function () {
    $data = validApplicationPayload([
        'full_name' => 'John Doe',
        'payment_years' => '2',
        'entry_fee' => 100,
    ]);

    $response = $this->postJson('/api/membership-applications', $data);

    $response->assertSuccessful();

    $this->assertDatabaseHas('membership_applications', [
        'full_name' => 'John Doe',
        'yearly_fee' => 500.0,
        'entry_fee' => 100.0,
        'total_paid_amount' => 1000.0, // 500 * 2; the entry fee is stored but not added to the total
    ]);
});

it('calculates fees correctly for LIFETIME membership', function () {
    $data = validApplicationPayload([
        'membership_type' => 'LIFETIME',
        'full_name' => 'Jane Doe',
        'gender' => 'FEMALE',
    ]);

    $response = $this->postJson('/api/membership-applications', $data);

    $response->assertSuccessful();

    $this->assertDatabaseHas('membership_applications', [
        'full_name' => 'Jane Doe',
        'yearly_fee' => 10000.0,
        'total_paid_amount' => 10000.0,
    ]);
});

it('calculates fees correctly for ASSOCIATE membership with 3 payment years', function () {
    $data = validApplicationPayload([
        'membership_type' => 'ASSOCIATE',
        'full_name' => 'Bob Smith',
        'payment_years' => '3',
        'entry_fee' => 50,
    ]);

    $response = $this->postJson('/api/membership-applications', $data);

    $response->assertSuccessful();

    $this->assertDatabaseHas('membership_applications', [
        'full_name' => 'Bob Smith',
        'yearly_fee' => 300.0,
        'entry_fee' => 50.0,
        'total_paid_amount' => 900.0, // 300 * 3; the entry fee is stored but not added to the total
    ]);
});

it('can upload studentship proof file', function () {
    Storage::fake('public');

    $file = UploadedFile::fake()->create('proof.pdf', 1000);

    $data = validApplicationPayload([
        'studentship_proof_file' => $file,
    ]);

    $response = $this->postJson('/api/membership-applications', $data);

    $response->assertSuccessful();

    $application = MembershipApplication::first();
    expect($application->studentship_proof_file)->not->toBeNull();
    Storage::disk('public')->assertExists($application->studentship_proof_file);
});

it('requires super admin to list applications', function () {
    $user = User::factory()->member()->create();

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/membership-applications');

    $response->assertForbidden();
});

it('allows super admin to list applications', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    MembershipApplication::factory()->count(3)->create();

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/membership-applications');

    $response->assertSuccessful()
        ->assertJsonCount(3, 'data');
});

it('allows super admin to view single application', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create();

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}");

    $response->assertSuccessful()
        ->assertJsonPath('data.id', $application->id);
});

it('allows super admin to approve application and create user', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create([
        'email' => 'test@example.com',
        'membership_type' => PrimaryMemberType::General,
        'ssc_year' => 2020,
    ]);

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve");

    $response->assertSuccessful()
        ->assertJsonStructure([
            'message',
            'application',
            'user' => ['id', 'name', 'email', 'member_id'],
        ]);

    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'member_id' => 'G-2020-0001',
    ]);

    $application->refresh();
    expect($application->status)->toBe(MembershipApplicationStatus::Approved);
    expect($application->approved_by)->toBe($superAdmin->id);

    Mail::assertSent(MembershipApprovedMail::class, function ($mail) {
        return $mail->user->email === 'test@example.com';
    });
});

it('copies application photo and signature to member-profiles path on approve', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();

    // Simulate application file uploads (same paths the store() controller would create)
    $photoPath = 'membership-applications/photo_'.strtolower(Str::random(20)).'.jpg';
    $signaturePath = 'membership-applications/signature_'.strtolower(Str::random(20)).'.png';
    Storage::disk('public')->put($photoPath, 'fake photo content');
    Storage::disk('public')->put($signaturePath, 'fake signature content');

    $application = MembershipApplication::factory()->create([
        'email' => 'photo-test@example.com',
        'membership_type' => PrimaryMemberType::General,
        'ssc_year' => 2020,
        'photo' => $photoPath,
        'signature' => $signaturePath,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertSuccessful();

    $user = User::where('email', 'photo-test@example.com')->first();
    expect($user)->not->toBeNull();

    $profile = MemberProfile::where('user_id', $user->id)->first();
    expect($profile)->not->toBeNull();
    expect($profile->photo)->not->toBeNull()
        ->and($profile->photo)->toStartWith(MemberProfile::STORAGE_DIR.'/'.$user->id.'/');
    expect($profile->signature)->not->toBeNull()
        ->and($profile->signature)->toStartWith(MemberProfile::STORAGE_DIR.'/'.$user->id.'/');

    expect(Storage::disk('public')->exists($profile->photo))->toBeTrue();
    expect(Storage::disk('public')->exists($profile->signature))->toBeTrue();
});

it('generates unique member IDs correctly', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();

    // Create first application
    $application1 = MembershipApplication::factory()->create([
        'email' => 'test1@example.com',
        'membership_type' => PrimaryMemberType::General,
        'ssc_year' => 2020,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application1->id}/approve")
        ->assertSuccessful();

    // Create second application with same type and year
    $application2 = MembershipApplication::factory()->create([
        'email' => 'test2@example.com',
        'membership_type' => PrimaryMemberType::General,
        'ssc_year' => 2020,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application2->id}/approve")
        ->assertSuccessful();

    $user1 = User::where('email', 'test1@example.com')->first();
    $user2 = User::where('email', 'test2@example.com')->first();

    expect($user1->member_id)->toBe('G-2020-0001');
    expect($user2->member_id)->toBe('G-2020-0002');
});

it('uses SSC year for member ID when available, otherwise JSC year', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();

    // Application with both SSC and JSC
    $application1 = MembershipApplication::factory()->create([
        'email' => 'test1@example.com',
        'membership_type' => PrimaryMemberType::General,
        'ssc_year' => 2020,
        'jsc_year' => 2018,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application1->id}/approve")
        ->assertSuccessful();

    $user1 = User::where('email', 'test1@example.com')->first();
    expect($user1->member_id)->toStartWith('G-2020-'); // Uses SSC year

    // Application with only JSC
    $application2 = MembershipApplication::factory()->create([
        'email' => 'test2@example.com',
        'membership_type' => PrimaryMemberType::Lifetime,
        'ssc_year' => null,
        'jsc_year' => 2018,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application2->id}/approve")
        ->assertSuccessful();

    $user2 = User::where('email', 'test2@example.com')->first();
    expect($user2->member_id)->toStartWith('LT-2018-'); // Uses JSC year
});

it('uses shared sequence for member IDs across all types and years', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();

    // Create first member - General type, year 2000
    $application1 = MembershipApplication::factory()->create([
        'email' => 'test1@example.com',
        'membership_type' => PrimaryMemberType::General,
        'ssc_year' => 2000,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application1->id}/approve")
        ->assertSuccessful();

    $user1 = User::where('email', 'test1@example.com')->first();
    expect($user1->member_id)->toBe('G-2000-0001');

    // Create second member - Lifetime type, different year 2020
    $application2 = MembershipApplication::factory()->create([
        'email' => 'test2@example.com',
        'membership_type' => PrimaryMemberType::Lifetime,
        'ssc_year' => 2020,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application2->id}/approve")
        ->assertSuccessful();

    $user2 = User::where('email', 'test2@example.com')->first();
    expect($user2->member_id)->toBe('LT-2020-0002'); // Should be 0002, not 0001

    // Create third member - Associate type, yet another year
    $application3 = MembershipApplication::factory()->create([
        'email' => 'test3@example.com',
        'membership_type' => PrimaryMemberType::Associate,
        'ssc_year' => 2015,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application3->id}/approve")
        ->assertSuccessful();

    $user3 = User::where('email', 'test3@example.com')->first();
    expect($user3->member_id)->toBe('A-2015-0003'); // Should be 0003, continuing the sequence
});

it('generates correct member ID prefixes for different membership types', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();

    $types = [
        [PrimaryMemberType::General, 'G'],
        [PrimaryMemberType::Lifetime, 'LT'],
        [PrimaryMemberType::Associate, 'A'],
    ];

    foreach ($types as $index => [$type, $prefix]) {
        $application = MembershipApplication::factory()->create([
            'email' => "test{$prefix}@example.com",
            'membership_type' => $type,
            'ssc_year' => 2020,
        ]);

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/membership-applications/{$application->id}/approve")
            ->assertSuccessful();

        $user = User::where('email', "test{$prefix}@example.com")->first();
        expect($user->member_id)->toStartWith("{$prefix}-2020-");

        // Verify sequential numbering (0001, 0002, 0003)
        $expectedNumber = str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
        expect($user->member_id)->toEndWith($expectedNumber);
    }
});

it('approves an application without email and sends credentials by sms only', function () {
    Mail::fake();
    Notification::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create([
        'email' => null,
        'mobile_number' => '01711111111',
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertSuccessful()
        ->assertJsonPath('user.email', null)
        ->assertJsonPath('user.phone', '01711111111');

    $user = User::where('phone', '01711111111')->firstOrFail();
    Mail::assertNothingSent();
    Notification::assertSentTo($user, MembershipApprovedSms::class);
});

it('cannot approve an application that has neither SSC nor JSC year', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create([
        'ssc_year' => null,
        'jsc_year' => null,
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Application must have an SSC or JSC year to generate a member ID.');

    expect($application->fresh()->status)->toBe(MembershipApplicationStatus::Pending);
    expect(User::where('role', 'member')->count())->toBe(0);
});

it('cannot approve already approved application', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->approved()->create([
        'email' => 'test@example.com',
    ]);

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve");

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'Application is not pending approval.');
});

it('allows super admin to reject application', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create();

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/reject");

    $response->assertSuccessful();

    $application->refresh();
    expect($application->status)->toBe(MembershipApplicationStatus::Rejected);
    expect($application->approved_by)->toBe($superAdmin->id);
});

it('allows super admin to update application', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create();

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", [
            'full_name' => 'Updated Name',
        ]);

    $response->assertSuccessful();

    $application->refresh();
    expect($application->full_name)->toBe('Updated Name');
});

it('can filter applications by status', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    MembershipApplication::factory()->pending()->count(2)->create();
    MembershipApplication::factory()->approved()->count(3)->create();

    $response = $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/membership-applications?status=PENDING');

    $response->assertSuccessful()
        ->assertJsonCount(2, 'data');
});

it('returns application counts per status for the dashboard', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    MembershipApplication::factory()->count(20)->approved()->create();
    MembershipApplication::factory()->count(3)->rejected()->create();
    MembershipApplication::factory()->count(2)->pending()->create();

    $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/membership-applications/summary')
        ->assertSuccessful()
        ->assertExactJson([
            'total' => 25,
            'pending' => 2,
            'approved' => 20,
            'rejected' => 3,
            'years' => [now('Asia/Dhaka')->year],
        ]);
});

it('counts applications in the year they were decided, or applied when still pending', function () {
    $this->travelTo('2027-06-01 12:00:00');
    $superAdmin = User::factory()->superAdmin()->create();
    MembershipApplication::factory()->approved()->create(['created_at' => '2025-12-20 10:00:00', 'approved_at' => '2026-01-05 10:00:00']);
    MembershipApplication::factory()->rejected()->create(['created_at' => '2025-11-01 10:00:00', 'approved_at' => '2025-11-03 10:00:00']);
    MembershipApplication::factory()->pending()->create(['created_at' => '2025-10-01 10:00:00']);
    // 1 January 2026, 01:00 in Dhaka.
    MembershipApplication::factory()->pending()->create(['created_at' => '2025-12-31 19:00:00']);

    $this->actingAs($superAdmin, 'sanctum');

    $this->getJson('/api/membership-applications/summary?year=2025')
        ->assertSuccessful()
        ->assertExactJson(['total' => 2, 'pending' => 1, 'approved' => 0, 'rejected' => 1, 'years' => [2027, 2026, 2025]]);
    $this->getJson('/api/membership-applications/summary?year=2026')
        ->assertExactJson(['total' => 2, 'pending' => 1, 'approved' => 1, 'rejected' => 0, 'years' => [2027, 2026, 2025]]);
    $this->getJson('/api/membership-applications/summary')
        ->assertJsonPath('total', 4);
});

it('rejects an invalid summary year', function (string $url) {
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson($url.'?year=abc')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('year');
})->with(['/api/membership-applications/summary', '/api/payments/summary']);

it('returns zero counts when there are no applications', function () {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/membership-applications/summary')
        ->assertSuccessful()
        ->assertExactJson(['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'years' => [now('Asia/Dhaka')->year]]);
});

it('forbids members from the application summary', function () {
    $member = User::factory()->member()->create();

    $this->actingAs($member, 'sanctum')
        ->getJson('/api/membership-applications/summary')
        ->assertForbidden();
});

/**
 * @return array<string, mixed>
 */
function validApplicationPayload(array $overrides = []): array
{
    return array_merge([
        'membership_type' => 'GENERAL',
        'full_name' => 'Test Applicant',
        'name_bangla' => 'টেস্ট',
        'father_name' => 'Father Name',
        'gender' => 'MALE',
        'ssc_year' => 2012,
        'present_address' => '123 Main St',
        'permanent_address' => '456 Oak Ave',
        'mobile_number' => '01711111111',
        'profession' => 'Engineer',
        't_shirt_size' => 'L',
        'blood_group' => 'O+',
        'payment_years' => '1',
        'payment_method' => 'BKASH',
        'photo' => UploadedFile::fake()->image('photo.jpg'),
        'signature' => UploadedFile::fake()->image('signature.png'),
    ], $overrides);
}

it('accepts 4XL and 5XL t-shirt sizes on the membership application', function (string $size) {
    $this->post('/api/membership-applications', validApplicationPayload(['t_shirt_size' => $size]), ['Accept' => 'application/json'])
        ->assertSuccessful();

    expect(MembershipApplication::first()->t_shirt_size->value)->toBe($size);
})->with(['4XL', '5XL']);

it('rejects an unknown t-shirt size on the membership application', function () {
    $this->post('/api/membership-applications', validApplicationPayload(['t_shirt_size' => '6XL']), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('t_shirt_size');
});

it('stores optional comments on the membership application', function () {
    $this->post('/api/membership-applications', validApplicationPayload([
        'comments' => 'I passed SSC from the morning shift.',
    ]), ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.comments', 'I passed SSC from the morning shift.');
});

it('copies application comments to the member profile on approval', function () {
    Mail::fake();
    Notification::fake();
    $superAdmin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->pending()->create([
        'comments' => 'Lives abroad, call after 8pm.',
    ]);

    $this->actingAs($superAdmin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertSuccessful();

    expect(MemberProfile::first()->comments)->toBe('Lives abroad, call after 8pm.');
});

it('accepts batch years up to 2040 on the membership form', function () {
    Storage::fake('public');

    $this->post('/api/membership-applications', validApplicationPayload(['ssc_year' => 2040, 'jsc_year' => 1969]), ['Accept' => 'application/json'])
        ->assertSuccessful();
});

it('rejects batch years outside 1969 to 2040 on the membership form', function (string $field, int $year) {
    Storage::fake('public');

    $this->post('/api/membership-applications', validApplicationPayload([$field => $year]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'ssc too early' => ['ssc_year', 1968],
    'ssc too late' => ['ssc_year', 2041],
    'jsc too late' => ['jsc_year', 2041],
]);

it('lets an admin keep a wide year range when editing an application', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", ['ssc_year' => 2050])
        ->assertSuccessful();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", ['ssc_year' => 1899])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ssc_year']);
});

it('refuses to edit an approved application', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->approved()->create(['full_name' => 'Original Name']);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", ['full_name' => 'Changed'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This application is approved. Edit the member instead.');

    expect($application->refresh()->full_name)->toBe('Original Name');
});

it('lets an admin edit a rejected application', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->rejected()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", ['full_name' => 'Fixed Name'])
        ->assertSuccessful();

    expect($application->refresh()->full_name)->toBe('Fixed Name');
});

it('replaces application files on edit and deletes the old ones', function () {
    $admin = User::factory()->superAdmin()->create();
    $oldPhoto = 'membership-applications/photo_old.jpg';
    $oldSignature = 'membership-applications/signature_old.png';
    Storage::disk('public')->put($oldPhoto, 'old');
    Storage::disk('public')->put($oldSignature, 'old');
    $application = MembershipApplication::factory()->create([
        'photo' => $oldPhoto,
        'signature' => $oldSignature,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->post("/api/membership-applications/{$application->id}", [
            '_method' => 'PUT',
            'full_name' => 'With New Files',
            'photo' => UploadedFile::fake()->image('new.jpg'),
            'signature' => UploadedFile::fake()->image('sig.png'),
            'receipt_file' => UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.full_name', 'With New Files');

    $application->refresh();
    expect($application->photo)->not->toBe($oldPhoto)
        ->and($application->signature)->not->toBe($oldSignature)
        ->and($application->receipt_file)->toEndWith('.pdf');
    Storage::disk('public')->assertExists([$application->photo, $application->signature, $application->receipt_file]);
    Storage::disk('public')->assertMissing([$oldPhoto, $oldSignature]);
});

it('links an approved application to the member account it created', function () {
    Mail::fake();
    Notification::fake();
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create(['ssc_year' => 2020]);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/membership-applications/{$application->id}/approve")
        ->assertSuccessful();

    $member = User::where('phone', $application->mobile_number)->firstOrFail();

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.member_user_id', $member->id);
});

it('does not link a pending application to a member', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.member_user_id', null);
});

it('recalculates the total when only the payment years change', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->create([
        'membership_type' => PrimaryMemberType::General,
        'payment_years' => '1',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/membership-applications/{$application->id}", ['payment_years' => '3'])
        ->assertSuccessful()
        ->assertJsonPath('data.total_paid_amount', '1500.00');
});

it('accepts an application without a signature or studentship proof', function () {
    $data = validApplicationPayload();
    unset($data['signature'], $data['studentship_proof_file']);

    $this->post('/api/membership-applications', $data, ['Accept' => 'application/json'])
        ->assertCreated();

    $application = MembershipApplication::latest('id')->first();
    expect($application->signature)->toBeNull()
        ->and($application->studentship_proof_file)->toBeNull();
});

it('still requires a photo on the membership application', function () {
    $data = validApplicationPayload();
    unset($data['photo']);

    $this->post('/api/membership-applications', $data, ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photo']);
});
