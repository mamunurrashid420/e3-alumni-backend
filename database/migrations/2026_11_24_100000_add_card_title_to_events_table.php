<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Short event name printed on the event card (e.g. "REUNION -2027"); the title is used when empty.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('card_title', 100)->nullable()->after('title');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('card_title');
        });
    }
};
