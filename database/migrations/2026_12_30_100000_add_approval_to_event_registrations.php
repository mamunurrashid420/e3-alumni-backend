<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Existing registrations start as pending; nobody is messaged until an admin approves.
     */
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->string('status', 20)->default('PENDING')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->string('card_token', 40)->nullable()->unique();
            $table->timestamp('approval_sms_sent_at')->nullable();
            $table->timestamp('approval_email_sent_at')->nullable();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('photo_card_design')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('photo_card_design');
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'status', 'reviewed_at', 'rejected_reason', 'card_token', 'approval_sms_sent_at', 'approval_email_sent_at',
            ]);
        });
    }
};
