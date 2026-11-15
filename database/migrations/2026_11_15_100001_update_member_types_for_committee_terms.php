<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Match the post list to the client's sheet: rename Co-Treasurer and add Executive Member.
     */
    public function up(): void
    {
        DB::table('member_types')->where('name', 'Co-Treasurer')->update(['name' => 'Associate Treasurer', 'updated_at' => now()]);

        if (! DB::table('member_types')->where('name', 'Executive Member')->exists()) {
            DB::table('member_types')->insert(['name' => 'Executive Member', 'description' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('member_types')->where('name', 'Associate Treasurer')->update(['name' => 'Co-Treasurer', 'updated_at' => now()]);

        $id = DB::table('member_types')->where('name', 'Executive Member')->value('id');
        if ($id === null) {
            return;
        }

        $inUse = DB::table('users')->where('secondary_member_type_id', $id)->exists()
            || DB::table('self_declarations')->where('secondary_member_type_id', $id)->exists()
            || (Schema::hasTable('executive_committee_members') && DB::table('executive_committee_members')->where('member_type_id', $id)->exists());

        if (! $inUse) {
            DB::table('member_types')->where('id', $id)->delete();
        }
    }
};
