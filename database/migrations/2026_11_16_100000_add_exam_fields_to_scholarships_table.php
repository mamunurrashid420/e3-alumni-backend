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
        Schema::table('scholarships', function (Blueprint $table) {
            $table->boolean('has_admit_card')->default(false)->after('sort_order');
            $table->string('exam_title')->nullable()->after('has_admit_card');
            $table->string('exam_centre')->nullable()->after('exam_title');
            $table->unsignedSmallInteger('exam_year')->nullable()->after('exam_centre');
            $table->json('exam_subjects')->nullable()->after('exam_year');
            $table->text('exam_instructions')->nullable()->after('exam_subjects');
            $table->date('results_published_on')->nullable()->after('exam_instructions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scholarships', function (Blueprint $table) {
            $table->dropColumn([
                'has_admit_card',
                'exam_title',
                'exam_centre',
                'exam_year',
                'exam_subjects',
                'exam_instructions',
                'results_published_on',
            ]);
        });
    }
};
