<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->string('father_name')->nullable()->after('name');
            $table->string('gender')->nullable()->after('father_name');
            $table->string('occupation')->nullable()->after('ssc_jsc');
            $table->string('team_name')->nullable()->after('occupation');
            $table->unsignedInteger('team_member_count')->nullable()->after('team_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropColumn(['father_name', 'gender', 'occupation', 'team_name', 'team_member_count']);
        });
    }
};
