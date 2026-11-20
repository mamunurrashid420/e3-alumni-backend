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
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_bangla')->nullable();
            $table->string('photo')->nullable();
            $table->string('post')->nullable();
            $table->string('class_teacher_of')->nullable();
            $table->string('department')->nullable();
            $table->string('highest_educational_degree')->nullable();
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('gender', 10)->nullable();
            $table->text('present_address')->nullable();
            $table->text('permanent_address')->nullable();
            $table->string('email')->nullable();
            $table->string('mobile_number', 20)->nullable();
            $table->string('t_shirt_size', 10)->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('membership_status')->nullable();
            $table->text('health_condition')->nullable();
            $table->boolean('is_current')->default(true);
            $table->boolean('is_deceased')->default(false);
            $table->text('remarks')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_current', 'is_deceased', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};
