<?php

use App\Enums\SubCommittee;
use App\Models\CommitteeTerm;
use App\Models\SubCommitteeMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-06-01');
    $this->past = CommitteeTerm::factory()->create(['label' => '2023–2026', 'starts_on' => '2023-01-07', 'ends_on' => '2026-01-06']);
    $this->current = CommitteeTerm::factory()->create(['label' => '2026–2029', 'starts_on' => '2026-01-07', 'ends_on' => '2029-01-06']);
    $this->upcoming = CommitteeTerm::factory()->create(['label' => '2029–2032', 'starts_on' => '2029-01-07', 'ends_on' => '2032-01-06']);
    $this->row = fn (array $attributes = []) => SubCommitteeMember::factory()->create(array_merge([
        'committee_term_id' => $this->current->id,
        'committee' => SubCommittee::Sports,
    ], $attributes));
});

it('lists the current term of one committee in sort order', function () {
    ($this->row)(['name' => 'B', 'sort_order' => 2]);
    ($this->row)(['name' => 'A', 'sort_order' => 1]);
    ($this->row)(['name' => 'W', 'committee' => SubCommittee::Women]);
    ($this->row)(['name' => 'Old', 'committee_term_id' => $this->past->id]);

    $response = $this->getJson('/api/sub-committees?committee=sports')->assertOk();

    expect($response->json('term.id'))->toBe($this->current->id)
        ->and(array_column($response->json('data'), 'name'))->toBe(['A', 'B']);
});

it('lists a past term by id and hides upcoming terms from the public', function () {
    ($this->row)(['name' => 'Old', 'committee_term_id' => $this->past->id]);

    $this->getJson("/api/sub-committees?committee=sports&term={$this->past->id}")
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Old');
    $this->getJson("/api/sub-committees?committee=sports&term={$this->upcoming->id}")->assertNotFound();
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson("/api/sub-committees?committee=sports&term={$this->upcoming->id}")
        ->assertOk();
});

it('hides remarks from the public and members but shows them to super admins', function () {
    ($this->row)(['remarks' => 'internal']);

    $this->getJson('/api/sub-committees?committee=sports')->assertOk()->assertJsonMissingPath('data.0.remarks');
    $this->actingAs(User::factory()->member()->create(), 'sanctum')
        ->getJson('/api/sub-committees?committee=sports')
        ->assertOk()
        ->assertJsonMissingPath('data.0.remarks');
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson('/api/sub-committees?committee=sports')
        ->assertOk()
        ->assertJsonPath('data.0.remarks', 'internal');
});

it('rejects a missing or unknown committee', function () {
    $this->getJson('/api/sub-committees')->assertUnprocessable()->assertJsonValidationErrors('committee');
    $this->getJson('/api/sub-committees?committee=nope')->assertUnprocessable()->assertJsonValidationErrors('committee');
});

it('searches name, mobile, village and designation', function () {
    ($this->row)(['name' => 'Rahim', 'village' => 'Jahapur', 'designation' => null, 'mobile_number' => '01711']);
    ($this->row)(['name' => 'Karim', 'village' => 'Babuganj', 'designation' => 'Convener', 'mobile_number' => '01922']);

    expect(array_column($this->getJson('/api/sub-committees?committee=sports&search=JAHA')->json('data'), 'name'))->toBe(['Rahim'])
        ->and(array_column($this->getJson('/api/sub-committees?committee=sports&search=conv')->json('data'), 'name'))->toBe(['Karim'])
        ->and(array_column($this->getJson('/api/sub-committees?committee=sports&search=0192')->json('data'), 'name'))->toBe(['Karim']);
});

it('returns no term when none has started', function () {
    CommitteeTerm::query()->delete();

    $this->getJson('/api/sub-committees?committee=sports')
        ->assertOk()
        ->assertJsonPath('term', null)
        ->assertJsonCount(0, 'data');
});

describe('admin changes', function () {
    beforeEach(function () {
        Storage::fake('public');
        $this->admin = User::factory()->superAdmin()->create();
        $this->asAdmin = fn () => $this->actingAs($this->admin, 'sanctum');
    });

    it('lets a super admin add a member with a photo at the end of the list', function () {
        ($this->row)(['sort_order' => 4]);
        ($this->row)(['sort_order' => 9, 'committee' => SubCommittee::Women]);

        $response = ($this->asAdmin)()->post('/api/sub-committees', [
            'committee_term_id' => $this->current->id,
            'committee' => 'sports',
            'name' => 'New Convener',
            'designation' => 'Convener',
            'ssc_batch' => 2005,
            'remarks' => 'note',
            'photo' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $member = SubCommitteeMember::findOrFail($response->json('data.id'));
        expect($member->sort_order)->toBe(5)
            ->and($member->ssc_batch)->toBe(2005)
            ->and($member->photo)->toStartWith('committees/sub-committees/')
            ->and($response->json('data.remarks'))->toBe('note');
        Storage::disk('public')->assertExists($member->photo);
    });

    it('forbids members from changing sub-committees', function () {
        $this->actingAs(User::factory()->member()->create(), 'sanctum')
            ->postJson('/api/sub-committees', ['committee_term_id' => $this->current->id, 'committee' => 'sports', 'name' => 'X'])
            ->assertForbidden();
    });

    it('validates the ssc batch range and the committee', function () {
        ($this->asAdmin)()->postJson('/api/sub-committees', [
            'committee_term_id' => $this->current->id, 'committee' => 'sports', 'name' => 'X', 'ssc_batch' => 1899,
        ])->assertUnprocessable()->assertJsonValidationErrors('ssc_batch');
        ($this->asAdmin)()->postJson('/api/sub-committees', [
            'committee_term_id' => $this->current->id, 'committee' => 'nope', 'name' => 'X',
        ])->assertUnprocessable()->assertJsonValidationErrors('committee');
    });

    it('updates a member, replaces the photo and never moves the row', function () {
        Storage::disk('public')->put('committees/sub-committees/old.jpg', 'img');
        $member = ($this->row)(['photo' => 'committees/sub-committees/old.jpg']);

        ($this->asAdmin)()->post("/api/sub-committees/{$member->id}", [
            '_method' => 'PUT',
            'name' => 'Renamed',
            'committee' => 'women',
            'committee_term_id' => $this->past->id,
            'photo' => UploadedFile::fake()->image('new.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.name', 'Renamed');

        $member->refresh();
        expect($member->committee)->toBe(SubCommittee::Sports)
            ->and($member->committee_term_id)->toBe($this->current->id)
            ->and($member->photo)->not->toBe('committees/sub-committees/old.jpg');
        Storage::disk('public')->assertMissing('committees/sub-committees/old.jpg');
        Storage::disk('public')->assertExists($member->photo);
    });

    it('deletes a member and its photo', function () {
        Storage::disk('public')->put('committees/sub-committees/gone.jpg', 'img');
        $member = ($this->row)(['photo' => 'committees/sub-committees/gone.jpg']);

        ($this->asAdmin)()->deleteJson("/api/sub-committees/{$member->id}")->assertNoContent();

        expect(SubCommitteeMember::find($member->id))->toBeNull();
        Storage::disk('public')->assertMissing('committees/sub-committees/gone.jpg');
    });

    it('reorders one committee of one term', function () {
        $ids = collect([1, 2, 3])->map(fn (int $order) => ($this->row)(['sort_order' => $order])->id)->all();
        $reversed = array_reverse($ids);

        $response = ($this->asAdmin)()->postJson('/api/sub-committees/reorder', [
            'committee_term_id' => $this->current->id, 'committee' => 'sports', 'ids' => $reversed,
        ])->assertOk();

        expect(array_column($response->json('data'), 'id'))->toBe($reversed)
            ->and(SubCommitteeMember::query()->orderBy('sort_order')->pluck('id')->all())->toBe($reversed);
    });

    it('rejects a stale or foreign reorder list', function () {
        $a = ($this->row)(['sort_order' => 1]);
        $b = ($this->row)(['sort_order' => 2]);
        $women = ($this->row)(['committee' => SubCommittee::Women, 'sort_order' => 1]);
        $payload = fn (array $ids) => ['committee_term_id' => $this->current->id, 'committee' => 'sports', 'ids' => $ids];

        ($this->asAdmin)()->postJson('/api/sub-committees/reorder', $payload([$b->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        ($this->asAdmin)()->postJson('/api/sub-committees/reorder', $payload([$b->id, $women->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('ids');

        expect($a->fresh()->sort_order)->toBe(1)->and($b->fresh()->sort_order)->toBe(2);
    });
});
