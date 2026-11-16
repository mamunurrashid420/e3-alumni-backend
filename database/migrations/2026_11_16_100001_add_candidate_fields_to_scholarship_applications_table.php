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
            $table->string('eiin')->nullable()->after('school_name');
            $table->string('father_name')->nullable()->after('parent_or_guardian_name');
            $table->string('mother_name')->nullable()->after('father_name');
            $table->date('date_of_birth')->nullable()->after('mother_name');
            $table->string('gender')->nullable()->after('date_of_birth');
            $table->string('photo')->nullable()->after('gender');
            $table->unsignedInteger('roll_number')->nullable()->unique()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scholarship_applications', function (Blueprint $table) {
            $table->dropUnique(['roll_number']);
            $table->dropColumn(['eiin', 'father_name', 'mother_name', 'date_of_birth', 'gender', 'photo', 'roll_number']);
        });
    }
};
