<?php

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberProfile;
use App\Models\MemberType;
use App\Models\User;
use Database\Seeders\MemberTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-06-15');
});

it('picks the term containing today as current and open', function () {
    CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $now = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    expect(CommitteeTerm::current()->id)->toBe($now->id)
        ->and(CommitteeTerm::openForDeclarations()->id)->toBe($now->id);
});

it('falls back to the latest started term in a gap but is not open for declarations', function () {
    $last = CommitteeTerm::factory()->create(['starts_on' => '2024-01-01', 'ends_on' => '2027-01-01']);
    CommitteeTerm::factory()->create(['starts_on' => '2027-09-01', 'ends_on' => '2030-08-31']);

    expect(CommitteeTerm::current()->id)->toBe($last->id)
        ->and(CommitteeTerm::openForDeclarations())->toBeNull();
});

it('has no current term when none has started', function () {
    CommitteeTerm::factory()->create(['starts_on' => '2028-01-01', 'ends_on' => '2030-12-31']);

    expect(CommitteeTerm::current())->toBeNull();
});

it('finds overlapping terms inclusively and can ignore one', function () {
    $t = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);

    expect(CommitteeTerm::overlapping('2029-01-06', '2032-01-05')?->id)->toBe($t->id)
        ->and(CommitteeTerm::overlapping('2029-01-07', '2032-01-06'))->toBeNull()
        ->and(CommitteeTerm::overlapping('2026-01-07', '2029-01-06', $t->id))->toBeNull();
});

it('reads display fields from the account unless typed values are filled', function () {
    $user = User::factory()->member()->create(['name' => 'Account Name']);
    MemberProfile::create(['user_id' => $user->id, 'profession' => 'Engineer', 'institute_name' => 'BUET']);
    $entry = ExecutiveCommitteeMember::factory()->linkedTo($user)->create();

    expect($entry->displayName())->toBe('Account Name')
        ->and($entry->displayProfession())->toBe('Engineer')
        ->and($entry->displayInstitute())->toBe('BUET');

    $entry->update(['name' => 'Major (Rtd.) Printed']);
    expect($entry->fresh()->displayName())->toBe('Major (Rtd.) Printed');
});

it('hides replaced entries from the archive only when the switch is off', function () {
    $term = CommitteeTerm::factory()->create(['starts_on' => '2023-01-01', 'ends_on' => '2025-12-31']);
    $full = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['show_in_archive' => false]);
    ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2024-06-30', 'show_in_archive' => false]);
    $shown = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2024-06-30', 'show_in_archive' => true]);

    expect(ExecutiveCommitteeMember::shownInArchive()->pluck('id')->all())
        ->toEqualCanonicalizing([$full->id, $shown->id]);
});

it('filters entries serving on a date and orders them', function () {
    $term = CommitteeTerm::factory()->create(['starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $b = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['sort_order' => 2]);
    $a = ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['sort_order' => 1]);
    ExecutiveCommitteeMember::factory()->for($term, 'term')->create(['served_to' => '2027-01-01']);

    expect(ExecutiveCommitteeMember::servingOn('2027-06-15')->ordered()->pluck('id')->all())->toBe([$a->id, $b->id])
        ->and(ExecutiveCommitteeMember::nextSortOrder($term->id))->toBe(3);
});

it('renames Co-Treasurer and adds Executive Member', function () {
    $this->seed(MemberTypeSeeder::class);

    expect(MemberType::where('name', 'Associate Treasurer')->exists())->toBeTrue()
        ->and(MemberType::where('name', 'Co-Treasurer')->exists())->toBeFalse()
        ->and(MemberType::where('name', 'Executive Member')->exists())->toBeTrue();
});

it('knows which posts sign certificates', function () {
    expect(MemberType::factory()->make(['name' => 'President'])->isSignatoryPost())->toBeTrue()
        ->and(MemberType::factory()->make(['name' => 'Secretary General'])->isSignatoryPost())->toBeTrue()
        ->and(MemberType::factory()->make(['name' => 'Treasurer'])->isSignatoryPost())->toBeFalse();
});
