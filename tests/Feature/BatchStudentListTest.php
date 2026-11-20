<?php

use App\Models\ExStudent;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
    $this->asAdmin = fn () => $this->actingAs($this->admin, 'sanctum');
    $this->member = function (string $name, ?int $ssc, ?int $jsc = null, array $attributes = []): User {
        static $next = 1;
        $user = User::factory()->member()->create(array_merge([
            'name' => $name,
            'member_id' => sprintf('G-%d-%04d', $ssc ?? $jsc ?? 2000, $next++),
            'phone' => sprintf('0171%07d', $next),
        ], $attributes));
        MemberProfile::create(['user_id' => $user->id, 'ssc_year' => $ssc, 'jsc_year' => $jsc, 'father_name' => "{$name} Sr"]);

        return $user;
    };
    $this->rows = fn (string $query = '') => ($this->asAdmin)()->getJson('/api/batch-students'.$query)->assertOk()->json('data');
});

it('is for super admins only', function () {
    $this->getJson('/api/batch-students')->assertUnauthorized();
    $this->actingAs(User::factory()->member()->create(), 'sanctum')->getJson('/api/batch-students')->assertForbidden();
    $this->actingAs(User::factory()->member()->create(), 'sanctum')->postJson('/api/ex-students', ['name' => 'X', 'ssc_year' => 2000])->assertForbidden();
});

it('lists approved members and ex-students together, newest batch first, using SSC else JSC year', function () {
    ($this->member)('Zara Member', 2005);
    ($this->member)('Jsc Only Member', null, 2008);
    User::factory()->member()->create(['name' => 'Not Approved', 'member_id' => null]);
    ExStudent::factory()->create(['name' => 'Abe Ex', 'ssc_year' => 2005]);
    ExStudent::factory()->create(['name' => 'Jsc Ex', 'ssc_year' => null, 'jsc_year' => 2010]);

    $rows = ($this->rows)();

    expect(array_map(fn ($r) => [$r['name'], $r['batch_year'], $r['source']], $rows))->toBe([
        ['Jsc Ex', 2010, 'ex_student'],
        ['Jsc Only Member', 2008, 'member'],
        ['Abe Ex', 2005, 'ex_student'],
        ['Zara Member', 2005, 'member'],
    ])
        ->and($rows[3]['father_name'])->toBe('Zara Member Sr')
        ->and($rows[3]['health_condition'])->toBeNull();
});

it('filters by batch, source, condition and search, and pages the result', function () {
    $karim = ($this->member)('Karim', 2005, null, ['member_id' => 'G-2005-0099']);
    ExStudent::factory()->create(['name' => 'Late One', 'ssc_year' => 2005, 'is_deceased' => true, 'mobile_number' => null]);
    ExStudent::factory()->create(['name' => 'Ill One', 'name_bangla' => 'অসুস্থ', 'ssc_year' => 2006, 'health_condition' => 'Kidney', 'mobile_number' => '01999888777']);
    ExStudent::factory()->create(['name' => 'Linked One', 'ssc_year' => 1990, 'mobile_number' => null, 'user_id' => ($this->member)('Linked Member', 2007)->id]);
    $names = fn (string $query) => array_column(($this->rows)($query), 'name');

    expect($names('?batch=2005'))->toEqualCanonicalizing(['Karim', 'Late One'])
        ->and($names('?source=member'))->toBe(['Karim'])
        ->and($names('?source=ex_student'))->toEqualCanonicalizing(['Late One', 'Ill One'])
        ->and($names('?source=linked'))->toBe(['Linked Member'])
        ->and($names('?condition=deceased'))->toBe(['Late One'])
        ->and($names('?condition=ill'))->toBe(['Ill One'])
        ->and($names('?condition=alive'))->toEqualCanonicalizing(['Karim', 'Ill One', 'Linked Member'])
        ->and($names('?search=অসুস্থ'))->toBe(['Ill One'])
        ->and($names('?search=99888'))->toBe(['Ill One'])
        ->and($names('?search=g-2005-0099'))->toBe(['Karim']);

    $page = ($this->asAdmin)()->getJson('/api/batch-students?per_page=2&page=2')->assertOk();
    expect($page->json('meta'))->toMatchArray(['current_page' => 2, 'last_page' => 2, 'total' => 4, 'from' => 3, 'to' => 4])
        ->and($page->json('data'))->toHaveCount(2);
});

it('lists batch years that have anyone in them', function () {
    ($this->member)('A', 2005);
    ExStudent::factory()->create(['ssc_year' => null, 'jsc_year' => 2011]);
    ExStudent::factory()->create(['ssc_year' => 2005]);

    ($this->asAdmin)()->getJson('/api/batch-students/batch-years')->assertOk()->assertExactJson(['data' => [2011, 2005]]);
});

it('shows a linked row with live member details and its own health notes, without listing the member twice', function () {
    $member = ($this->member)('Live Name', 2004);
    ExStudent::factory()->create([
        'name' => 'Typed Name', 'ssc_year' => 1999, 'user_id' => $member->id,
        'health_condition' => 'Heart', 'remarks' => 'Visited', 'is_deceased' => false,
    ]);

    $rows = ($this->rows)();

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray([
            'source' => 'linked', 'name' => 'Live Name', 'batch_year' => 2004, 'member_id' => $member->member_id,
            'health_condition' => 'Heart', 'remarks' => 'Visited',
        ]);
});

it('suggests a possible match by name and batch or by mobile, never a member already linked', function () {
    $karim = ($this->member)('Md. Abdul Karim', 2005);
    $phoneMatch = ($this->member)('Someone Else', 2001, null, ['phone' => '+8801712345678']);
    $taken = ($this->member)('Taken Person', 2003);
    ExStudent::factory()->create(['name' => 'Taken Person Linked', 'ssc_year' => 2003, 'user_id' => $taken->id]);
    ExStudent::factory()->create(['name' => 'md abdul  karim', 'ssc_year' => 2005, 'mobile_number' => null]);
    ExStudent::factory()->create(['name' => 'Different Name', 'ssc_year' => 1990, 'mobile_number' => '01712-345678']);
    ExStudent::factory()->create(['name' => 'Taken Person', 'ssc_year' => 2003, 'mobile_number' => null]);
    ExStudent::factory()->create(['name' => 'Md Abdul Karim', 'ssc_year' => 2006, 'mobile_number' => null]);

    $byName = collect(($this->rows)('?source=ex_student'))->keyBy('name');

    expect($byName['md abdul  karim']['possible_match'])->toMatchArray(['member_id' => $karim->member_id, 'reason' => 'same name and batch'])
        ->and($byName['Different Name']['possible_match'])->toMatchArray(['member_id' => $phoneMatch->member_id, 'reason' => 'same mobile number'])
        ->and($byName['Taken Person']['possible_match'])->toBeNull()
        ->and($byName['Md Abdul Karim']['possible_match'])->toBeNull();
});

describe('ex-student rows', function () {
    it('needs a name and the SSC or JSC year', function () {
        ($this->asAdmin)()->postJson('/api/ex-students', ['name' => 'X'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ssc_year', 'jsc_year']);
        ($this->asAdmin)()->postJson('/api/ex-students', ['name' => 'X', 'jsc_year' => 2001])->assertCreated();
        ($this->asAdmin)()->postJson('/api/ex-students', ['name' => 'X', 'ssc_year' => 1800, 'blood_group' => 'Q'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ssc_year', 'blood_group']);
    });

    it('adds, updates with a new photo, and deletes a row with its photo', function () {
        $response = ($this->asAdmin)()->post('/api/ex-students', [
            'name' => 'New Ex', 'ssc_year' => 2001, 'is_deceased' => '1', 'photo' => UploadedFile::fake()->image('a.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $exStudent = ExStudent::findOrFail($response->json('data.id'));
        $firstPhoto = $exStudent->photo;
        expect($exStudent->is_deceased)->toBeTrue()->and($firstPhoto)->toStartWith('ex-students/');

        ($this->asAdmin)()->post("/api/ex-students/{$exStudent->id}", [
            '_method' => 'PUT', 'name' => 'Renamed', 'ssc_year' => 2002, 'photo' => UploadedFile::fake()->image('b.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.name', 'Renamed');
        Storage::disk('public')->assertMissing($firstPhoto);
        $secondPhoto = $exStudent->fresh()->photo;
        Storage::disk('public')->assertExists($secondPhoto);

        ($this->asAdmin)()->deleteJson("/api/ex-students/{$exStudent->id}")->assertNoContent();
        expect(ExStudent::find($exStudent->id))->toBeNull();
        Storage::disk('public')->assertMissing($secondPhoto);
    });

    it('ignores a member link sent through the add or edit form', function () {
        $member = ($this->member)('Member', 2005);

        $id = ($this->asAdmin)()->postJson('/api/ex-students', ['name' => 'X', 'ssc_year' => 2005, 'user_id' => $member->id])
            ->assertCreated()->json('data.id');
        ($this->asAdmin)()->putJson("/api/ex-students/{$id}", ['name' => 'X', 'ssc_year' => 2005, 'user_id' => $member->id])->assertOk();

        expect(ExStudent::findOrFail($id)->user_id)->toBeNull();
    });

    it('links by member ID, rejects unknown or taken members, and unlinks', function () {
        $member = ($this->member)('Member', 2005, null, ['member_id' => 'G-2005-0042']);
        $first = ExStudent::factory()->create(['ssc_year' => 2005]);
        $second = ExStudent::factory()->create(['ssc_year' => 2005]);

        ($this->asAdmin)()->postJson("/api/ex-students/{$first->id}/link", ['member_id' => 'NOPE'])
            ->assertUnprocessable()->assertJsonValidationErrors('member_id');
        ($this->asAdmin)()->postJson("/api/ex-students/{$first->id}/link", ['member_id' => ' g-2005-0042 '])
            ->assertOk()->assertJsonPath('data.linked_member.member_id', 'G-2005-0042');
        ($this->asAdmin)()->postJson("/api/ex-students/{$second->id}/link", ['member_id' => 'G-2005-0042'])
            ->assertUnprocessable()->assertJsonValidationErrors('member_id');
        ($this->asAdmin)()->postJson("/api/ex-students/{$first->id}/link", ['member_id' => 'G-2005-0042'])->assertOk();

        ($this->asAdmin)()->deleteJson("/api/ex-students/{$first->id}/link")->assertOk()->assertJsonPath('data.user_id', null);
        expect(collect(($this->rows)())->pluck('source')->sort()->values()->all())->toBe(['ex_student', 'ex_student', 'member']);
    });

    it('never changes the member account when a linked row is marked deceased or deleted', function () {
        $member = ($this->member)('Living Member', 2005);
        $before = $member->fresh()->only(['name', 'disabled_at', 'membership_expires_at', 'phone', 'email']);
        $exStudent = ExStudent::factory()->create(['ssc_year' => 2005, 'user_id' => $member->id]);

        ($this->asAdmin)()->putJson("/api/ex-students/{$exStudent->id}", ['name' => 'X', 'ssc_year' => 2005, 'is_deceased' => true])->assertOk();

        expect($member->fresh()->only(array_keys($before)))->toBe($before);
        $this->getJson('/api/about/members')->assertOk()->assertJsonFragment(['name' => 'Living Member']);

        ($this->asAdmin)()->deleteJson("/api/ex-students/{$exStudent->id}")->assertNoContent();
        expect(User::find($member->id))->not->toBeNull()
            ->and(array_column(($this->rows)(), 'source'))->toBe(['member']);
    });

    it('becomes unlinked when the member account is deleted', function () {
        $member = ($this->member)('Leaving', 2005);
        $exStudent = ExStudent::factory()->create(['name' => 'Typed', 'ssc_year' => 2005, 'user_id' => $member->id]);

        $member->delete();

        expect($exStudent->fresh()->user_id)->toBeNull()
            ->and(array_column(($this->rows)(), 'name'))->toBe(['Typed']);
    });
});
