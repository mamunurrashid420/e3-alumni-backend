<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nullable so existing rows can be moved into the first term by a later data migration; code requires it on new rows.
     */
    public function up(): void
    {
        Schema::table('advisory_body_members', function (Blueprint $table) {
            $table->foreignId('committee_term_id')->nullable()->after('id')->constrained('committee_terms')->cascadeOnDelete();
        });

        Schema::table('self_declarations', function (Blueprint $table) {
            $table->foreignId('committee_term_id')->nullable()->after('user_id')->constrained('committee_terms')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('self_declarations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('committee_term_id');
        });

        Schema::table('advisory_body_members', function (Blueprint $table) {
            $table->dropConstrainedForeignId('committee_term_id');
        });
    }
};
