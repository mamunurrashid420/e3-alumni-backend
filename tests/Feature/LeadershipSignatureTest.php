<?php

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\SiteSetting;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    Carbon::setTestNow('2027-06-01 12:00:00');
    $this->president = MemberType::factory()->create(['name' => 'President']);
    $this->sg = MemberType::factory()->create(['name' => 'Secretary General']);
    $this->term = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function signedHolder(MemberType $post, CommitteeTerm $term, string $name): string
{
    $path = UploadedFile::fake()->image('sig.png')->store('about-us/executive-committee/signatures', 'public');
    ExecutiveCommitteeMember::factory()->for($term, 'term')->create([
        'member_type_id' => $post->id,
        'name' => $name,
        'signature' => $path,
    ]);

    return $path;
}

it('adds the signature of the current office holder to each leadership message', function () {
    $presidentPath = signedHolder($this->president, $this->term, 'Major (Rtd.) Md. Rustom Ali');
    $sgPath = signedHolder($this->sg, $this->term, 'Md. Mostafijur Rahman Nanna');

    $this->getJson('/api/site-settings')->assertOk()
        ->assertJsonPath('data.leadership.president.signature_url', Storage::disk('public')->url($presidentPath))
        ->assertJsonPath('data.leadership.secretary_general.signature_url', Storage::disk('public')->url($sgPath));
});

it('matches the name ignoring case and extra spaces', function () {
    $path = signedHolder($this->president, $this->term, 'major (rtd.)  Md. Rustom Ali ');

    $this->getJson('/api/site-settings')
        ->assertJsonPath('data.leadership.president.signature_url', Storage::disk('public')->url($path));
});

it('shows no signature when the office holder is not the person named on the message', function () {
    signedHolder($this->president, $this->term, 'Someone Else');
    SiteSetting::query()->create(['key' => 'leadership.secretary_general.name', 'value' => 'Another Name']);
    app(SiteSettings::class)->forgetCache();
    signedHolder($this->sg, $this->term, 'Md. Mostafijur Rahman Nanna');

    $this->getJson('/api/site-settings')
        ->assertJsonPath('data.leadership.president.signature_url', null)
        ->assertJsonPath('data.leadership.secretary_general.signature_url', null);
});

it('shows no signature when none is uploaded or the post was never held', function () {
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->create([
        'member_type_id' => $this->president->id,
        'name' => 'Major (Rtd.) Md. Rustom Ali',
    ]);

    $this->getJson('/api/site-settings')
        ->assertJsonPath('data.leadership.president.signature_url', null)
        ->assertJsonPath('data.leadership.secretary_general.signature_url', null);
});
