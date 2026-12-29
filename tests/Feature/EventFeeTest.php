<?php

use App\Enums\EventFeeType;
use App\Enums\EventKind;
use App\Models\Event;
use App\Models\EventFee;
use App\Models\EventRegistration;
use App\Models\EventRegistrationFee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// --- Fee rows and kinds (model level) ---

it('creates member and guest fee rows for a new event', function () {
    $event = Event::factory()->create();

    $fees = $event->fresh()->fees;

    expect($fees)->toHaveCount(2)
        ->and($fees->pluck('type')->all())->toBe([EventFeeType::Member, EventFeeType::Guest])
        ->and($fees->pluck('name')->all())->toBe(['Member', 'Guest'])
        ->and($fees->pluck('amount')->all())->toBe(['0.00', '0.00'])
        ->and($fees->pluck('sort_order')->all())->toBe([0, 1]);
});

it('groups event kinds into gathering and competition forms', function () {
    expect(EventKind::Sports->isCompetition())->toBeTrue()
        ->and(EventKind::Picnic->isCompetition())->toBeFalse()
        ->and(EventKind::GetTogether->label())->toBe('Get-together');
});

it('builds fee rows with the factory state', function () {
    $event = Event::factory()->withFees(500, 1000, ['Ex-student' => 800])->create();

    $fees = $event->fresh()->fees;

    expect($fees->pluck('amount')->all())->toBe(['500.00', '1000.00', '800.00'])
        ->and($fees[2]->type)->toBe(EventFeeType::Extra)
        ->and($fees[2]->name)->toBe('Ex-student');
});

it('deletes fee rows and registration lines with the event', function () {
    $event = Event::factory()->create();
    $registration = EventRegistration::create(['event_id' => $event->id, 'name' => 'A', 'registered_at' => now()]);
    $registration->feeLines()->create([
        'event_fee_id' => $event->fees->first()->id,
        'name' => 'Member',
        'amount' => 0,
        'count' => 1,
        'subtotal' => 0,
    ]);

    $event->delete();

    expect(EventFee::count())->toBe(0)
        ->and(EventRegistrationFee::count())->toBe(0);
});

// --- Admin: kind and fee list on create/update ---

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function eventPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Picnic 2027',
        'event_at' => now()->addDays(10)->toIso8601String(),
        'registration_opens_at' => now()->subDay()->toIso8601String(),
        'registration_closes_at' => now()->addDays(5)->toIso8601String(),
        'status' => 'open',
        'kind' => 'picnic',
        'fees' => [
            ['type' => 'member', 'amount' => 500],
            ['type' => 'guest', 'amount' => 1000],
        ],
    ], $overrides);
}

it('stores an event with kind and fee list', function () {
    $admin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/events', eventPayload([
        'fees' => [
            ['type' => 'member', 'amount' => 500],
            ['type' => 'guest', 'amount' => 1000],
            ['type' => 'extra', 'name' => 'Ex-student', 'amount' => 800, 'needs_batch' => '1'],
            ['type' => 'extra', 'name' => 'Teacher', 'amount' => 0, 'needs_batch' => '0'],
        ],
        'team_label' => 'House',
    ]));

    $response->assertCreated()
        ->assertJsonPath('data.kind', 'picnic')
        ->assertJsonPath('data.kind_label', 'Picnic')
        ->assertJsonPath('data.is_competition', false)
        ->assertJsonCount(4, 'data.fees')
        ->assertJsonPath('data.fees.0.name', 'Member')
        ->assertJsonPath('data.fees.0.amount', 500)
        ->assertJsonPath('data.fees.2.name', 'Ex-student')
        ->assertJsonPath('data.fees.2.needs_batch', true)
        ->assertJsonPath('data.fees.3.needs_batch', false)
        ->assertJsonPath('data.team_label', 'House')
        ->assertJsonPath('data.fees.3.amount', 0);
});

it('requires kind and fees when storing an event', function () {
    $admin = User::factory()->superAdmin()->create();

    $payload = eventPayload();
    unset($payload['kind'], $payload['fees']);

    $this->actingAs($admin, 'sanctum')->postJson('/api/events', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kind', 'fees']);
});

it('requires exactly one member and one guest fee', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/events', eventPayload([
        'fees' => [
            ['type' => 'member', 'amount' => 500],
            ['type' => 'extra', 'name' => 'Ex-student', 'amount' => 800],
        ],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['fees']);
});

it('rejects duplicate extra fee names', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/events', eventPayload([
        'fees' => [
            ['type' => 'member', 'amount' => 500],
            ['type' => 'guest', 'amount' => 1000],
            ['type' => 'extra', 'name' => 'Ex-student', 'amount' => 800],
            ['type' => 'extra', 'name' => ' ex-student ', 'amount' => 700],
        ],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['fees']);
});

it('updates, reorders and deletes extra fee rows', function () {
    $admin = User::factory()->superAdmin()->create();
    $event = Event::factory()->withFees(500, 1000, ['A' => 10, 'B' => 20])->create();
    $b = $event->fresh()->fees->firstWhere('name', 'B');

    $this->actingAs($admin, 'sanctum')->postJson("/api/events/{$event->id}", [
        '_method' => 'PUT',
        'fees' => [
            ['type' => 'member', 'amount' => 600],
            ['type' => 'guest', 'amount' => 1100],
            ['id' => $b->id, 'type' => 'extra', 'name' => 'B', 'amount' => 25],
            ['type' => 'extra', 'name' => 'C', 'amount' => 5],
        ],
    ])->assertSuccessful();

    $fees = $event->fresh()->fees;
    expect($fees->pluck('name')->all())->toBe(['Member', 'Guest', 'B', 'C'])
        ->and($fees->firstWhere('name', 'B')->id)->toBe($b->id)
        ->and($fees->firstWhere('name', 'B')->amount)->toBe('25.00')
        ->and($fees->firstWhere('name', 'B')->sort_order)->toBe(2)
        ->and($fees->firstWhere('name', 'C')->sort_order)->toBe(3)
        ->and($fees->firstWhere('name', 'Member')->amount)->toBe('600.00');
});

it('keeps the fee list when an update sends no fees', function () {
    $admin = User::factory()->superAdmin()->create();
    $event = Event::factory()->withFees(500, 1000, ['A' => 10])->create();

    $this->actingAs($admin, 'sanctum')->postJson("/api/events/{$event->id}", [
        '_method' => 'PUT',
        'status' => 'closed',
    ])->assertSuccessful();

    expect($event->fresh()->fees->pluck('amount')->all())->toBe(['500.00', '1000.00', '10.00']);
});

it('rejects a fee id from another event', function () {
    $admin = User::factory()->superAdmin()->create();
    $event = Event::factory()->create();
    $other = Event::factory()->withFees(500, 1000, ['Other' => 1])->create();
    $foreign = $other->fresh()->fees->firstWhere('name', 'Other');

    $this->actingAs($admin, 'sanctum')->postJson("/api/events/{$event->id}", [
        '_method' => 'PUT',
        'fees' => [
            ['type' => 'member', 'amount' => 500],
            ['type' => 'guest', 'amount' => 1000],
            ['id' => $foreign->id, 'type' => 'extra', 'name' => 'Other', 'amount' => 1],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['fees.2.id']);

    expect($foreign->fresh()->event_id)->toBe($other->id);
});

it('shows kind and fees on the public event list', function () {
    Event::factory()->open()->withFees(500, 1000)->create(['kind' => EventKind::Sports]);

    $this->getJson('/api/events')
        ->assertSuccessful()
        ->assertJsonPath('data.0.kind', 'sports')
        ->assertJsonPath('data.0.is_competition', true)
        ->assertJsonPath('data.0.fees.0.type', 'member')
        ->assertJsonPath('data.0.fees.1.amount', 1000);
});
