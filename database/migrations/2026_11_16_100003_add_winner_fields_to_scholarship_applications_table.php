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
        Schema::table('scholarship_applications', function (Blueprint $table) {
            $table->string('scholarship_grade', 100)->nullable()->after('roll_number');
            $table->unsignedInteger('certificate_serial')->nullable()->unique()->after('scholarship_grade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scholarship_applications', function (Blueprint $table) {
            $table->dropUnique(['certificate_serial']);
            $table->dropColumn(['scholarship_grade', 'certificate_serial']);
        });
    }
};
