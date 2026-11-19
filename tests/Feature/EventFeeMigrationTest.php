<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * The data migration under test, rolled back so old-style rows can be seeded.
 */
function rolledBackFeeMigration(): Migration
{
    $migration = require database_path('migrations/2026_11_19_100004_move_event_fee_into_event_fees_table.php');
    $migration->down();

    return $migration;
}

/**
 * Insert an event the way the pre-fee-list schema stored it (no fee rows).
 */
function insertOldEvent(?float $fee): int
{
    return DB::table('events')->insertGetId([
        'title' => 'Old event',
        'event_at' => now()->addMonth(),
        'registration_opens_at' => now()->subDay(),
        'registration_closes_at' => now()->addWeek(),
        'status' => 'open',
        'fee' => $fee,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * @return array<int, array{type: string, amount: string}>
 */
function feeRowsOf(int $eventId): array
{
    return DB::table('event_fees')->where('event_id', $eventId)->orderBy('sort_order')
        ->get(['type', 'amount'])
        ->map(fn (object $row): array => ['type' => $row->type, 'amount' => number_format((float) $row->amount, 2, '.', '')])
        ->all();
}

it('moves the old fee into member and guest rows', function () {
    $migration = rolledBackFeeMigration();
    $eventId = insertOldEvent(500);

    $migration->up();

    expect(feeRowsOf($eventId))->toBe([
        ['type' => 'member', 'amount' => '500.00'],
        ['type' => 'guest', 'amount' => '500.00'],
    ])->and(Schema::hasColumn('events', 'fee'))->toBeFalse();
});

it('gives events without a fee zero amounts', function () {
    $migration = rolledBackFeeMigration();
    $eventId = insertOldEvent(null);

    $migration->up();

    expect(feeRowsOf($eventId))->toBe([
        ['type' => 'member', 'amount' => '0.00'],
        ['type' => 'guest', 'amount' => '0.00'],
    ]);
});

it('backfills lines for member and guest registrations', function () {
    $migration = rolledBackFeeMigration();
    $eventId = insertOldEvent(500);
    $member = User::factory()->member()->create();
    $base = ['event_id' => $eventId, 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    $memberReg = DB::table('event_registrations')->insertGetId($base + ['user_id' => $member->id, 'participant_fee' => 500, 'guest_count' => 2, 'total_fees' => 1500]);
    $guestReg = DB::table('event_registrations')->insertGetId($base + ['user_id' => null, 'name' => 'Guest', 'participant_fee' => 500, 'guest_count' => 1, 'total_fees' => 1000]);
    $freeReg = DB::table('event_registrations')->insertGetId($base + ['user_id' => null, 'name' => 'Free', 'participant_fee' => null, 'guest_count' => 0, 'total_fees' => null]);

    $migration->up();

    $lines = fn (int $id): array => DB::table('event_registration_fees')->where('event_registration_id', $id)->orderBy('id')
        ->get(['name', 'count', 'subtotal'])
        ->map(fn (object $l): array => [$l->name, (int) $l->count, number_format((float) $l->subtotal, 2, '.', '')])
        ->all();

    expect($lines($memberReg))->toBe([['Member', 1, '500.00'], ['Guest', 2, '1000.00']])
        ->and($lines($guestReg))->toBe([['Guest', 2, '1000.00']])
        ->and($lines($freeReg))->toBe([])
        ->and((float) DB::table('event_registrations')->where('id', $memberReg)->value('total_fees'))->toBe(1500.0);
});

it('restores the fee column on rollback', function () {
    $migration = rolledBackFeeMigration();
    $eventId = insertOldEvent(500);
    $migration->up();
    DB::table('event_fees')->where('event_id', $eventId)->where('type', 'member')->update(['amount' => 700]);

    $migration->down();

    expect((float) DB::table('events')->where('id', $eventId)->value('fee'))->toBe(700.0);
});
