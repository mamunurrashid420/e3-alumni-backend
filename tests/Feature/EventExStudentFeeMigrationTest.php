<?php

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('adds an ex-student row at the guest price after guest, once', function () {
    $plain = Event::factory()->withFees(500, 1000)->create();
    $withExtras = Event::factory()->withFees(500, 700, ['Spouse' => 300, 'Child' => 0])->create();
    $already = Event::factory()->withFees(500, 1000, ['Ex Students' => 650])->create();
    $migration = require database_path('migrations/2026_12_29_100001_add_ex_student_fee_to_existing_events.php');

    $migration->up();
    $migration->up();

    $rows = fn (Event $event): array => $event->fresh()->fees->map(fn ($f): array => [$f->name, $f->amount, $f->needs_batch])->all();
    expect($rows($plain))->toBe([['Member', '500.00', false], ['Guest', '1000.00', false], ['Ex-student', '1000.00', true]])
        ->and($rows($withExtras))->toBe([
            ['Member', '500.00', false], ['Guest', '700.00', false], ['Ex-student', '700.00', true],
            ['Spouse', '300.00', false], ['Child', '0.00', false],
        ])
        ->and($rows($already))->toBe([['Member', '500.00', false], ['Guest', '1000.00', false], ['Ex Students', '650.00', true]]);
});
