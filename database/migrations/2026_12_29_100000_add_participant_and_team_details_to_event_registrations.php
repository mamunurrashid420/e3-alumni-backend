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
        Schema::table('events', function (Blueprint $table) {
            $table->string('team_label', 30)->nullable()->after('kind');
        });

        Schema::table('event_fees', function (Blueprint $table) {
            $table->boolean('needs_batch')->default(false)->after('amount');
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->string('participant_type', 100)->nullable()->after('user_id');
            $table->string('photo')->nullable();
            $table->string('institute_name')->nullable();
            $table->string('team_photo')->nullable();
            $table->string('institute_photo')->nullable();
        });

        Schema::create('event_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_registration_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 50);
            $table->string('father_name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_team_members');

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropColumn(['participant_type', 'photo', 'institute_name', 'team_photo', 'institute_photo']);
        });

        Schema::table('event_fees', function (Blueprint $table) {
            $table->dropColumn('needs_batch');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('team_label');
        });
    }
};
