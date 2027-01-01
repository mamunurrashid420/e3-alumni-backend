<?php

use App\Models\MemberProfile;
use App\Models\User;
use App\PrimaryMemberType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    config(['app.frontend_url' => 'https://jssalumni.org/']);
    $this->admin = User::factory()->superAdmin()->create();
    $this->member = User::factory()->member()->create([
        'name' => 'Karim Uddin', 'member_id' => 'G-2005-0001', 'phone' => '01711000001', 'email' => 'karim@example.com',
        'primary_member_type' => PrimaryMemberType::General, 'membership_expires_at' => now()->addYear(),
    ]);
    MemberProfile::create([
        'user_id' => $this->member->id, 'ssc_year' => 2005, 'blood_group' => 'B+', 'present_address' => 'Secret Road',
        'photo' => UploadedFile::fake()->image('me.jpg')->store('member-profiles', 'public'),
    ]);
});

it('gives members their own card, with the same QR every time', function () {
    $this->getJson('/api/user/id-card')->assertUnauthorized();
    $this->actingAs($this->member, 'sanctum');

    $card = $this->getJson('/api/user/id-card')->assertOk()->json('data');
    expect($card)->toMatchArray([
        'status' => 'VALID', 'name' => 'Karim Uddin', 'member_id' => 'G-2005-0001', 'membership_type' => 'GENERAL',
        'batch_year' => 2005, 'blood_group' => 'B+', 'president' => ['name' => null, 'signature' => null],
    ])->and($card['verify_url'])->toMatch('~^https://jssalumni\.org/m/[A-Za-z0-9]{12}$~')
        ->and($card['photo'])->toStartWith('data:image/');
    expect($this->getJson('/api/user/id-card')->json('data.verify_url'))->toBe($card['verify_url']);

    $this->getJson("/api/members/{$this->member->id}/id-card")->assertForbidden();
    $this->postJson("/api/members/{$this->member->id}/id-card/new-code")->assertForbidden();
    $this->actingAs($this->admin, 'sanctum')->getJson('/api/user/id-card')->assertNotFound();
});

it('shows a partner only what is needed to check the card', function () {
    $response = $this->getJson('/api/member-cards/'.$this->member->ensureCardToken())->assertOk();

    expect(array_keys($response->json('data')))->toBe(['status', 'name', 'member_id', 'membership_type', 'batch_year', 'photo', 'valid_until'])
        ->and($response->getContent())->not->toContain('01711000001')->not->toContain('karim@example.com')->not->toContain('Secret Road');
    $this->getJson('/api/member-cards/G-2005-0001')->assertNotFound();
});

it('tells valid, expired and disabled members apart', function (array $changes, string $status, bool $hasDate) {
    $this->member->update($changes);

    $data = $this->getJson('/api/member-cards/'.$this->member->ensureCardToken())->assertOk()->json('data');

    expect($data['status'])->toBe($status)->and($data['valid_until'] !== null)->toBe($hasDate);
})->with([
    'current' => [[], 'VALID', true],
    'expired' => [fn () => ['membership_expires_at' => now()->subDay()], 'EXPIRED', true],
    'lifetime' => [fn () => ['primary_member_type' => PrimaryMemberType::Lifetime, 'membership_expires_at' => null], 'VALID', false],
    'disabled' => [fn () => ['disabled_at' => now()], 'DISABLED', true],
    'disabled lifetime' => [fn () => ['primary_member_type' => PrimaryMemberType::Lifetime, 'membership_expires_at' => null, 'disabled_at' => now()], 'DISABLED', false],
]);

it('stops the old card when the admin issues a new code', function () {
    $old = $this->member->ensureCardToken();
    $this->actingAs($this->admin, 'sanctum');
    $this->getJson("/api/members/{$this->member->id}/id-card")->assertOk()->assertJsonPath('data.verify_url', "https://jssalumni.org/m/{$old}");

    $url = $this->postJson("/api/members/{$this->member->id}/id-card/new-code")->assertOk()->json('data.verify_url');

    expect($url)->not->toEndWith($old);
    $this->getJson("/api/member-cards/{$old}")->assertNotFound();
    $this->getJson('/api/member-cards/'.basename($url))->assertOk();
});

it('has no card for admins or people without a member ID, and never lists the code', function () {
    $noId = User::factory()->member()->create(['member_id' => null]);
    $this->member->ensureCardToken();
    $this->actingAs($this->admin, 'sanctum');

    $this->getJson("/api/members/{$this->admin->id}/id-card")->assertNotFound();
    $this->postJson("/api/members/{$noId->id}/id-card/new-code")->assertNotFound();
    expect($this->getJson("/api/members/{$this->member->id}")->assertOk()->getContent())->not->toContain('card_token');
});

it('says what is wrong when the site address is not set', function () {
    config(['app.frontend_url' => null]);

    $this->actingAs($this->member, 'sanctum')->getJson('/api/user/id-card')->assertUnprocessable()
        ->assertJsonPath('message', 'The site address (FRONTEND_URL) is not set on the server, so the QR cannot be made.');
});
