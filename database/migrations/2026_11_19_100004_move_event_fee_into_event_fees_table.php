<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the single `events.fee` into each event's Member and Guest fee rows, backfills fee lines
 * for existing registrations from what they stored, then drops `events.fee`.
 * Uses the query builder only, so model hooks never run here.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        DB::table('events')->orderBy('id')->each(function (object $event) use ($now): void {
            if (DB::table('event_fees')->where('event_id', $event->id)->exists()) {
                return;
            }

            $amount = $event->fee ?? 0;
            DB::table('event_fees')->insert([
                ['event_id' => $event->id, 'type' => 'member', 'name' => 'Member', 'amount' => $amount, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now],
                ['event_id' => $event->id, 'type' => 'guest', 'name' => 'Guest', 'amount' => $amount, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ]);
        });

        DB::table('event_registrations')
            ->whereNotNull('participant_fee')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('event_registration_fees')
                    ->whereColumn('event_registration_fees.event_registration_id', 'event_registrations.id');
            })
            ->orderBy('id')
            ->each(function (object $registration) use ($now): void {
                $feeIds = DB::table('event_fees')->where('event_id', $registration->event_id)->pluck('id', 'type');
                $guests = (int) $registration->guest_count;
                $counts = $registration->user_id !== null
                    ? ['member' => 1, 'guest' => $guests]
                    : ['guest' => 1 + $guests];
                $poisha = (int) round((float) $registration->participant_fee * 100);

                foreach ($counts as $type => $count) {
                    if ($count < 1) {
                        continue;
                    }

                    DB::table('event_registration_fees')->insert([
                        'event_registration_id' => $registration->id,
                        'event_fee_id' => $feeIds[$type] ?? null,
                        'name' => ucfirst($type),
                        'amount' => number_format($poisha / 100, 2, '.', ''),
                        'count' => $count,
                        'subtotal' => number_format($poisha * $count / 100, 2, '.', ''),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('fee');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->decimal('fee', 10, 2)->nullable()->after('cover_photo');
        });

        DB::table('event_fees')->where('type', 'member')->orderBy('id')->each(function (object $fee): void {
            DB::table('events')->where('id', $fee->event_id)->update(['fee' => $fee->amount]);
        });
    }
};
