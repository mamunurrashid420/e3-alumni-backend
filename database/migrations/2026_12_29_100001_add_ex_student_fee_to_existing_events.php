<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Non-members now choose a participant type from the admin's fee rows instead of paying as guests, so
 * every existing event gets an Ex-student row at its Guest price, straight after Guest. Events that
 * already have one keep it. Uses the query builder only, so model hooks never run here.
 */
return new class extends Migration
{
    private const EX_STUDENT = "LOWER(REGEXP_REPLACE(name, '[^A-Za-z]', '', 'g')) IN ('exstudent', 'exstudents')";

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        DB::table('event_fees')->where('type', 'extra')->whereRaw(self::EX_STUDENT)->update(['needs_batch' => true]);

        DB::table('event_fees')->where('type', 'guest')->orderBy('id')->each(function (object $guest) use ($now): void {
            $extras = DB::table('event_fees')->where('event_id', $guest->event_id)->where('type', 'extra');
            if ((clone $extras)->whereRaw(self::EX_STUDENT)->exists()) {
                return;
            }

            $extras->increment('sort_order');
            DB::table('event_fees')->insert([
                'event_id' => $guest->event_id,
                'type' => 'extra',
                'name' => 'Ex-student',
                'amount' => $guest->amount,
                'needs_batch' => true,
                'sort_order' => $guest->sort_order + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    /**
     * The rows stay: registrations may already use them.
     */
    public function down(): void {}
};
