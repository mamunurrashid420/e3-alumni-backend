<?php

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\User;
use Database\Seeders\MemberTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function runCommitteeDataMigration(): void
{
    (require database_path('migrations/2026_11_15_100004_move_existing_committees_into_first_term.php'))->up();
}

beforeEach(function () {
    $this->seed(MemberTypeSeeder::class);
    $this->post = fn (string $name) => MemberType::where('name', $name)->value('id');
});

it('moves advisors, post holders, the President and declarations into 2026–2029', function () {
    $president = User::factory()->member()->create(['member_id' => 'LT-1974-0026', 'name' => 'Major Md. Rustom Ali (Retd)']);
    $sg = User::factory()->member()->create(['member_id' => 'LT-2003-0001', 'secondary_member_type_id' => ($this->post)('Secretary General')]);
    $svp = User::factory()->member()->create(['member_id' => 'LT-2004-0004', 'secondary_member_type_id' => ($this->post)('Senior Vice President')]);
    DB::table('advisory_body_members')->insert(['name' => 'Advisor', 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('self_declarations')->insert([
        'user_id' => $sg->id, 'name' => 'x', 'secondary_member_type_id' => ($this->post)('Secretary General'),
        'date' => '2026-02-01', 'status' => 'APPROVED', 'created_at' => now(), 'updated_at' => now(),
    ]);

    runCommitteeDataMigration();

    $term = CommitteeTerm::sole();
    expect($term->label)->toBe('2026–2029')
        ->and($term->starts_on->toDateString())->toBe('2026-01-07')
        ->and($term->ends_on->toDateString())->toBe('2029-01-06')
        ->and(DB::table('advisory_body_members')->value('committee_term_id'))->toBe($term->id)
        ->and(DB::table('advisory_body_members')->value('sort_order'))->toBe(3)
        ->and(DB::table('self_declarations')->value('committee_term_id'))->toBe($term->id);

    $entries = ExecutiveCommitteeMember::ordered()->get();
    expect($entries->pluck('user_id')->all())->toBe([$president->id, $svp->id, $sg->id])
        ->and($entries->pluck('member_type_id')->all())->toBe([($this->post)('President'), ($this->post)('Senior Vice President'), ($this->post)('Secretary General')])
        ->and($entries[0]->name)->toBe('Major (Rtd.) Md. Rustom Ali')
        ->and($entries[1]->name)->toBeNull()
        ->and($entries[2]->name)->toBe('Md. Mostafijur Rahman Nanna')
        ->and($entries[0]->served_from->toDateString())->toBe('2026-01-07')
        ->and($entries[2]->served_to->toDateString())->toBe('2029-01-06')
        ->and($sg->fresh()->secondary_member_type_id)->toBe(($this->post)('Secretary General'));
});

it('does nothing on an empty database', function () {
    runCommitteeDataMigration();

    expect(CommitteeTerm::count())->toBe(0);
});

it('does nothing when a term already exists', function () {
    CommitteeTerm::factory()->create();
    DB::table('advisory_body_members')->insert(['name' => 'A', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);

    runCommitteeDataMigration();

    expect(CommitteeTerm::count())->toBe(1)
        ->and(DB::table('advisory_body_members')->value('committee_term_id'))->toBeNull();
});
