<?php

use App\Models\CommitteeTerm;
use App\Models\MemberType;
use App\Models\SelfDeclaration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->term = CommitteeTerm::factory()->create(['label' => '2026-2028']);
    $this->post = MemberType::factory()->create(['name' => 'সাধারণ সম্পাদক']);
});

function declarationFor(User $member, array $attributes = []): SelfDeclaration
{
    return SelfDeclaration::factory()->approved()->create([
        'user_id' => $member->id,
        'committee_term_id' => test()->term->id,
        'secondary_member_type_id' => test()->post->id,
        'name' => 'রহিম উদ্দিন',
        'date' => '2026-11-20',
        ...$attributes,
    ]);
}

it('gives a member the printable form of their own declaration with the signature as a data url', function () {
    $member = User::factory()->member()->create(['member_id' => 'JSSAA-0042']);
    Storage::disk('public')->putFileAs('self-declarations', UploadedFile::fake()->image('s.png', 20, 10), 'sig.png');
    $declaration = declarationFor($member, ['signature_file' => 'self-declarations/sig.png']);

    $this->actingAs($member, 'sanctum')
        ->getJson("/api/user/self-declarations/{$declaration->id}/form")
        ->assertSuccessful()
        ->assertJsonPath('data.id', $declaration->id)
        ->assertJsonPath('data.name', 'রহিম উদ্দিন')
        ->assertJsonPath('data.designation', 'সাধারণ সম্পাদক')
        ->assertJsonPath('data.member_no', 'JSSAA-0042')
        ->assertJsonPath('data.committee_term', '2026-2028')
        ->assertJsonPath('data.date', '2026-11-20')
        ->assertJsonPath('data.status', 'APPROVED')
        ->assertJson(fn ($json) => $json->where('data.signature', fn (string $s) => str_starts_with($s, 'data:image/png;base64,'))->etc());
});

it('hides another member\'s declaration form', function () {
    $owner = User::factory()->member()->create();
    $other = User::factory()->member()->create();
    $declaration = declarationFor($owner);

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/user/self-declarations/{$declaration->id}/form")
        ->assertNotFound();
});

it('gives a super admin the same form for any member\'s declaration', function () {
    $admin = User::factory()->superAdmin()->create();
    $member = User::factory()->member()->create(['member_id' => 'JSSAA-0007']);
    $declaration = declarationFor($member, ['signature_file' => 'self-declarations/missing.png']);

    $this->actingAs($admin, 'sanctum')
        ->getJson("/api/self-declarations/{$declaration->id}/form")
        ->assertSuccessful()
        ->assertJsonPath('data.member_no', 'JSSAA-0007')
        ->assertJsonPath('data.designation', 'সাধারণ সম্পাদক')
        ->assertJsonPath('data.signature', null);
});

it('keeps the admin form route away from members', function () {
    $member = User::factory()->member()->create();
    $declaration = declarationFor($member);

    $this->actingAs($member, 'sanctum')
        ->getJson("/api/self-declarations/{$declaration->id}/form")
        ->assertForbidden();
});
