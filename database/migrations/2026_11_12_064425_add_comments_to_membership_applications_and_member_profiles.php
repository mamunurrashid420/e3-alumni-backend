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
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->text('comments')->nullable()->after('blood_group');
        });

        Schema::table('member_profiles', function (Blueprint $table) {
            $table->text('comments')->nullable()->after('blood_group');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropColumn('comments');
        });

        Schema::table('member_profiles', function (Blueprint $table) {
            $table->dropColumn('comments');
        });
    }
};
