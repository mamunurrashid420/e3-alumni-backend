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
        Schema::create('sub_committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_term_id')->constrained('committee_terms')->cascadeOnDelete();
            $table->string('committee', 50);
            $table->string('name');
            $table->string('photo')->nullable();
            $table->unsignedSmallInteger('ssc_batch')->nullable();
            $table->string('village')->nullable();
            $table->string('designation')->nullable();
            $table->string('mobile_number', 20)->nullable();
            $table->text('duties')->nullable();
            $table->string('occupation')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['committee_term_id', 'committee', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sub_committee_members');
    }
};
