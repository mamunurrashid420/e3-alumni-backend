<?php

use App\Enums\ScholarshipApplicationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Give already approved scholarship applications a roll number, oldest approval first.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $next = (int) DB::table('scholarship_applications')->max('roll_number') + 1;

            DB::table('scholarship_applications')
                ->where('status', ScholarshipApplicationStatus::Approved->value)
                ->whereNull('roll_number')
                ->orderBy('approved_at')
                ->orderBy('id')
                ->pluck('id')
                ->each(function (int $id) use (&$next): void {
                    DB::table('scholarship_applications')->where('id', $id)->update(['roll_number' => $next++]);
                });
        });
    }

    /**
     * Roll numbers are kept on rollback; the column itself is dropped by the earlier migration.
     */
    public function down(): void
    {
        //
    }
};
