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
        Schema::create('executive_committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_term_id')->constrained('committee_terms')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('member_type_id')->constrained('member_types')->restrictOnDelete();
            $table->string('name')->nullable();
            $table->string('profession')->nullable();
            $table->string('institute')->nullable();
            $table->string('photo')->nullable();
            $table->date('served_from');
            $table->date('served_to');
            $table->boolean('show_in_archive')->default(true);
            $table->string('signature')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['committee_term_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('executive_committee_members');
    }
};
