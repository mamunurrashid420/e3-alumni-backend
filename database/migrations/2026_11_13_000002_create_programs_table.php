<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('title', 60);
            $table->string('description', 200);
            $table->string('icon', 30);
            $table->string('photo')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $programs = [
            ['Academic Coaching', 'graduation-cap', 'Free coaching sessions that help current students prepare for their board exams.'],
            ['Model Tests', 'a-plus', 'Regular model tests so students can check their progress before the SSC exam.'],
            ['Special Care', 'heart', 'Extra guidance and support for students who need more help with their studies.'],
            ['Training & Courses', 'book-open', 'Workshops and short courses on practical skills, run by alumni volunteers.'],
            ['Relevant Contacts', 'phone', 'Useful contacts for students and alumni, from teachers to alumni mentors.'],
        ];

        DB::table('programs')->insert(array_map(fn (array $program, int $index): array => [
            'title' => $program[0],
            'icon' => $program[1],
            'description' => $program[2],
            'photo' => null,
            'is_visible' => true,
            'sort_order' => $index + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $programs, array_keys($programs)));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
