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
        Schema::create('data_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 120)->unique();
            $table->string('group', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('data_list_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_list_id')->constrained('data_lists')->cascadeOnDelete();
            $table->string('key', 80);
            $table->string('label');
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->string('section')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['data_list_id', 'key']);
            $table->index(['data_list_id', 'sort_order']);
        });

        Schema::create('data_list_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_list_id')->constrained('data_lists')->cascadeOnDelete();
            $table->jsonb('values');
            $table->text('search_text')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['data_list_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_list_rows');
        Schema::dropIfExists('data_list_columns');
        Schema::dropIfExists('data_lists');
    }
};
