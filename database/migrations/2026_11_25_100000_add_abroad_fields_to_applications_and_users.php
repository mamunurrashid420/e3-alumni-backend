<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Members living abroad get email only (no SMS) and may record a foreign contact number.
     */
    public function up(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->boolean('lives_abroad')->default(false)->after('mobile_number');
            $table->string('foreign_phone', 30)->nullable()->after('lives_abroad');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('lives_abroad')->default(false)->after('phone');
            $table->string('foreign_phone', 30)->nullable()->after('lives_abroad');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropColumn(['lives_abroad', 'foreign_phone']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['lives_abroad', 'foreign_phone']);
        });
    }
};
