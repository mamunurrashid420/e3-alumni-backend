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
        Schema::create('ex_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('name_bangla')->nullable();
            $table->string('photo')->nullable();
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('gender', 10)->nullable();
            $table->unsignedSmallInteger('ssc_year')->nullable();
            $table->unsignedSmallInteger('jsc_year')->nullable();
            $table->string('highest_educational_degree')->nullable();
            $table->text('present_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('email')->nullable();
            $table->string('mobile_number', 20)->nullable();
            $table->string('profession')->nullable();
            $table->string('designation')->nullable();
            $table->string('institute_name')->nullable();
            $table->string('t_shirt_size', 10)->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->text('health_condition')->nullable();
            $table->boolean('is_deceased')->default(false);
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('ssc_year');
            $table->index('jsc_year');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ex_students');
    }
};
