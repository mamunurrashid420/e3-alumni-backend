<?php

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A member whose batch is the SSC year, or the JSC year when there is no SSC year.
 */
function memberInBatch(string $name, ?int $sscYear, ?int $jscYear = null): User
{
    $member = User::factory()->member()->create([
        'name' => $name,
        'member_id' => 'G-'.($sscYear ?? $jscYear ?? 0).'-'.fake()->unique()->numerify('####'),
    ]);
    MemberProfile::create(['user_id' => $member->id, 'ssc_year' => $sscYear, 'jsc_year' => $jscYear]);

    return $member;
}

it('filters the public members list by batch year', function () {
    memberInBatch('Batch 2012', 2012);
    memberInBatch('Batch 2005', 2005);

    $response = $this->getJson('/api/about/members?batch_year=2012');

    $response->assertSuccessful()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Batch 2012');
});

it('uses the jsc year as the batch when a member has no ssc year', function () {
    memberInBatch('Jsc only 2012', null, 2012);
    memberInBatch('Ssc 2014, jsc 2012', 2014, 2012);

    $response = $this->getJson('/api/about/members?batch_year=2012');

    $response->assertSuccessful()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Jsc only 2012');
});

it('combines the batch year filter with the name search', function () {
    memberInBatch('Karim Uddin', 2012);
    memberInBatch('Rahim Ali', 2012);
    memberInBatch('Karim Hasan', 2005);

    $response = $this->getJson('/api/about/members?batch_year=2012&search=karim');

    $response->assertSuccessful()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Karim Uddin');
});

it('searches the public members list by member id', function () {
    User::factory()->member()->create(['name' => 'Wanted', 'member_id' => 'LT-2010-0042']);
    User::factory()->member()->create(['name' => 'Other', 'member_id' => 'G-2011-0043']);

    $response = $this->getJson('/api/about/members?search=lt-2010');

    $response->assertSuccessful()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Wanted');
});

it('lists the batch years that have members, newest first, without duplicates', function () {
    memberInBatch('A', 2005);
    memberInBatch('B', 2012);
    memberInBatch('C', 2012);
    memberInBatch('D', null, 1998);

    $this->getJson('/api/about/members/batch-years')
        ->assertSuccessful()
        ->assertExactJson(['data' => [2012, 2005, 1998]]);
});

it('leaves out batch years of super admins and members without a member id', function () {
    memberInBatch('Listed', 2012);
    $admin = User::factory()->superAdmin()->create();
    MemberProfile::create(['user_id' => $admin->id, 'ssc_year' => 1990]);
    $pending = User::factory()->member()->create(['member_id' => null]);
    MemberProfile::create(['user_id' => $pending->id, 'ssc_year' => 1991]);

    $this->getJson('/api/about/members/batch-years')
        ->assertSuccessful()
        ->assertExactJson(['data' => [2012]]);
});

it('filters the admin members list by batch year', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    memberInBatch('Batch 2012', 2012);
    memberInBatch('Batch 2005', 2005);

    $this->actingAs($superAdmin, 'sanctum')
        ->getJson('/api/members?batch_year=2005')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Batch 2005');
});
