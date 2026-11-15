<?php

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\User;
use App\Services\CertificateSignatories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->president = MemberType::factory()->create(['name' => 'President']);
    $this->sg = MemberType::factory()->create(['name' => 'Secretary General']);
    $this->t1 = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $this->t2 = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
});

it('returns the President and Secretary General in office on the member issued-on date', function () {
    ExecutiveCommitteeMember::factory()->for($this->t1, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Old President']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Major (Rtd.) Md. Rustom Ali']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->sg->id, 'name' => 'Md. Mostafijur Rahman Nanna']);
    $member = User::factory()->member()->create(['created_at' => '2026-03-01 10:00:00']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')->assertOk()
        ->assertJsonPath('date', '2026-03-01')
        ->assertJsonPath('president.name', 'Major (Rtd.) Md. Rustom Ali')
        ->assertJsonPath('secretary_general.name', 'Md. Mostafijur Rahman Nanna')
        ->assertJsonPath('president.signature', null);
});

it('uses the Dhaka date of created_at', function () {
    ExecutiveCommitteeMember::factory()->for($this->t1, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Old']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'New']);
    $member = User::factory()->member()->create(['created_at' => '2026-01-06 20:00:00']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')
        ->assertJsonPath('date', '2026-01-07')->assertJsonPath('president.name', 'New');
});

it('picks the replacement for dates after a mid-term change, whatever the archive switch says', function () {
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'First', 'served_to' => '2027-03-31', 'show_in_archive' => false]);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Second', 'served_from' => '2027-04-01']);
    $service = app(CertificateSignatories::class);

    expect($service->holderOn('President', '2027-03-31')->name)->toBe('First')
        ->and($service->holderOn('President', '2027-04-01')->name)->toBe('Second');
});

it('takes the first listed holder when two hold the post on the date', function () {
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'B', 'sort_order' => 2]);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'A', 'sort_order' => 1]);

    expect(app(CertificateSignatories::class)->holderOn('President', '2027-01-01')->name)->toBe('A');
});

it('falls back to the nearest holder, and to nobody when the post was never held', function () {
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Only']);
    $service = app(CertificateSignatories::class);

    expect($service->holderOn('President', '2020-05-05')->name)->toBe('Only')
        ->and($service->holderOn('Secretary General', '2027-01-01'))->toBeNull();
});

it('picks the nearer of two terms for a date in a gap, and the earlier on a tie', function () {
    ExecutiveCommitteeMember::factory()->for($this->t1, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'Before', 'served_to' => '2025-12-31']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'name' => 'After', 'served_from' => '2026-01-08']);
    $service = app(CertificateSignatories::class);

    expect($service->holderOn('President', '2026-01-02')->name)->toBe('Before')
        ->and($service->holderOn('President', '2026-01-06')->name)->toBe('After')
        ->and($service->holderOn('President', '2026-01-04')->name)->toBe('Before');
});

it('returns a signature as a data url', function () {
    $path = UploadedFile::fake()->image('s.png')->store('about-us/executive-committee/signatures', 'public');
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->create(['member_type_id' => $this->president->id, 'signature' => $path]);
    $member = User::factory()->member()->create(['created_at' => '2027-01-01 10:00:00']);

    $sig = $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')->json('president.signature');

    expect($sig)->toStartWith('data:image/png;base64,')
        ->and(base64_decode(substr($sig, strlen('data:image/png;base64,'))))->toBe(Storage::disk('public')->get($path));
});

it('keeps a deleted President name on the certificate', function () {
    $president = User::factory()->member()->create(['name' => 'Gone President']);
    ExecutiveCommitteeMember::factory()->for($this->t2, 'term')->linkedTo($president)->create(['member_type_id' => $this->president->id]);
    $president->delete();
    $member = User::factory()->member()->create(['created_at' => '2027-01-01 10:00:00']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user/certificate-signatories')->assertJsonPath('president.name', 'Gone President');
});

it('requires sign-in', function () {
    $this->getJson('/api/user/certificate-signatories')->assertUnauthorized();
});
