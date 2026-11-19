<?php

use App\Enums\EventFeeType;
use App\Enums\EventKind;
use App\Models\Event;
use App\Models\EventFee;
use App\Models\EventRegistration;
use App\Models\EventRegistrationFee;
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
