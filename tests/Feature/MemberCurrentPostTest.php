<?php

use App\Exports\MembersExport;
use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberProfile;
use App\Models\MemberType;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-06-15');
    $this->term = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
});

it('returns the member current posts on /api/user', function () {
    $member = User::factory()->member()->create();
    $post = MemberType::factory()->create(['name' => 'Treasurer']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $post->id]);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['served_to' => '2027-01-01']);

    $this->actingAs($member, 'sanctum')->getJson('/api/user')->assertJsonPath('current_posts', ['Treasurer']);
});

it('ignores posts from earlier terms', function () {
    $member = User::factory()->member()->create();
    $old = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    ExecutiveCommitteeMember::factory()->for($old, 'term')->linkedTo($member)->create();

    $this->actingAs($member, 'sanctum')->getJson('/api/user')->assertJsonPath('current_posts', []);
});

it('returns current posts on the admin members list and detail', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-2000-0001']);
    $post = MemberType::factory()->create(['name' => 'Sports Secretary']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $post->id]);
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/members')->assertJsonPath('data.0.current_posts', ['Sports Secretary']);
    $this->actingAs($admin, 'sanctum')->getJson("/api/members/{$member->id}")->assertJsonPath('data.current_posts', ['Sports Secretary']);
});

it('shows the current post in the members export', function () {
    $member = User::factory()->member()->create(['member_id' => 'G-2000-0001']);
    $post = MemberType::factory()->create(['name' => 'Sports Secretary']);
    ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['member_type_id' => $post->id]);

    $export = new MembersExport(User::query()->where('role', UserRole::Member)->with(['currentCommitteeEntries', 'memberProfile']));
    $row = array_combine($export->headings(), $export->map($member->load(['currentCommitteeEntries', 'memberProfile'])));

    expect($row)->toHaveKey('Current Post')->not->toHaveKey('Secondary Type')
        ->and($row['Current Post'])->toBe('Sports Secretary');
});

it('keeps the entry name when the linked account is deleted', function () {
    $member = User::factory()->member()->create(['name' => 'Major Md. Rustom Ali (Retd)']);
    MemberProfile::create(['user_id' => $member->id, 'profession' => 'Army', 'institute_name' => 'BA']);
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create();

    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')->deleteJson("/api/members/{$member->id}")->assertOk();

    $entry->refresh();
    expect($entry->user_id)->toBeNull()
        ->and($entry->displayName())->toBe('Major Md. Rustom Ali (Retd)')
        ->and($entry->profession)->toBe('Army')
        ->and($entry->institute)->toBe('BA');
});

it('keeps a printed-name override when the account is deleted', function () {
    $member = User::factory()->member()->create(['name' => 'Account']);
    $entry = ExecutiveCommitteeMember::factory()->for($this->term, 'term')->linkedTo($member)->create(['name' => 'Printed']);

    $member->delete();

    expect($entry->fresh()->name)->toBe('Printed');
});
