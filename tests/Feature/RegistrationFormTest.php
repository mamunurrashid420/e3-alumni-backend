<?php

use App\Models\MemberProfile;
use App\Models\MembershipApplication;
use App\Models\User;
use App\PrimaryMemberType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

it('returns the printable form of an application with photo and signature as data urls', function () {
    $admin = User::factory()->superAdmin()->create();
    Storage::disk('public')->putFileAs('membership-applications', UploadedFile::fake()->image('p.jpg', 20, 20), 'photo.jpg');
    $application = MembershipApplication::factory()->pending()->create([
        'full_name' => 'Rahim Uddin',
        'name_bangla' => 'রহিম উদ্দিন',
        'photo' => 'membership-applications/photo.jpg',
        'signature' => 'membership-applications/missing.png',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}/registration-form")
        ->assertSuccessful()
        ->assertJsonPath('data.full_name', 'Rahim Uddin')
        ->assertJsonPath('data.name_bangla', 'রহিম উদ্দিন')
        ->assertJsonPath('data.status', 'PENDING')
        ->assertJsonPath('data.membership_no', null)
        ->assertJsonPath('data.signature', null)
        ->assertJson(fn ($json) => $json->where('data.photo', fn (string $photo) => str_starts_with($photo, 'data:image/jpeg;base64,'))->etc());
});

it('fills the member id once the application is approved', function () {
    $admin = User::factory()->superAdmin()->create();
    $application = MembershipApplication::factory()->approved()->create(['email' => 'm@example.com']);
    User::factory()->member()->create(['email' => 'm@example.com', 'member_id' => 'G-2010-0001']);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}/registration-form")
        ->assertSuccessful()
        ->assertJsonPath('data.membership_no', 'G-2010-0001');
});

it('builds a member form from the profile, with fees from the approved application', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = User::factory()->member()->create([
        'name' => 'Karim Ahmed',
        'email' => 'karim@example.com',
        'phone' => '01799999999',
        'member_id' => 'L-2005-0007',
        'primary_member_type' => PrimaryMemberType::Lifetime,
    ]);
    MemberProfile::create([
        'user_id' => $member->id,
        'father_name' => 'Updated Father',
        'present_address' => 'New address',
        'ssc_year' => 2005,
    ]);
    MembershipApplication::factory()->approved()->create([
        'email' => 'karim@example.com',
        'father_name' => 'Old Father',
        'present_address' => 'Old address',
        'total_paid_amount' => 10000,
        'payment_years' => '1',
        'designation' => 'Engineer',
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/members/{$member->id}/registration-form")
        ->assertSuccessful()
        ->assertJsonPath('data.membership_no', 'L-2005-0007')
        ->assertJsonPath('data.membership_type', 'LIFETIME')
        ->assertJsonPath('data.full_name', 'Karim Ahmed')
        ->assertJsonPath('data.mobile_number', '01799999999')
        ->assertJsonPath('data.father_name', 'Updated Father')
        ->assertJsonPath('data.present_address', 'New address')
        ->assertJsonPath('data.designation', 'Engineer')
        ->assertJsonPath('data.total_paid_amount', '10000.00')
        ->assertJsonPath('data.status', 'APPROVED');
});

it('builds a member form when the member has no application or profile', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = User::factory()->member()->create(['name' => 'No Paper', 'email' => null, 'phone' => null, 'member_id' => 'G-1999-0001']);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/members/{$member->id}/registration-form")
        ->assertSuccessful()
        ->assertJsonPath('data.full_name', 'No Paper')
        ->assertJsonPath('data.total_paid_amount', null)
        ->assertJsonPath('data.photo', null);
});

it('does not return a form for a super admin account', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/members/{$admin->id}/registration-form")
        ->assertNotFound();
});

it('keeps registration forms admin only', function () {
    $member = User::factory()->member()->create();
    $application = MembershipApplication::factory()->create();

    $this->actingAs($member, 'sanctum')
        ->getJson("/api/membership-applications/{$application->id}/registration-form")
        ->assertForbidden();
    $this->actingAs($member, 'sanctum')
        ->getJson("/api/members/{$member->id}/registration-form")
        ->assertForbidden();
});

it('lets a member download their own form', function () {
    $member = User::factory()->member()->create(['name' => 'Own Form', 'member_id' => 'G-2001-0003']);
    User::factory()->member()->create(['name' => 'Someone Else']);

    $this->actingAs($member, 'sanctum')
        ->getJson('/api/user/registration-form')
        ->assertSuccessful()
        ->assertJsonPath('data.full_name', 'Own Form')
        ->assertJsonPath('data.membership_no', 'G-2001-0003');
});

it('needs a login for the own form', function () {
    $this->getJson('/api/user/registration-form')->assertUnauthorized();
});

it('has no own form for a super admin', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/user/registration-form')
        ->assertNotFound();
});
