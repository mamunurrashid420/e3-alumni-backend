<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LABEL = '2026–2029';

    private const STARTS_ON = '2026-01-07';

    private const ENDS_ON = '2029-01-06';

    private const PRESIDENT_MEMBER_ID = 'LT-1974-0026';

    private const PRESIDENT_PRINTED_NAME = 'Major (Rtd.) Md. Rustom Ali';

    private const SECRETARY_GENERAL_MEMBER_ID = 'LT-2003-0001';

    private const SECRETARY_GENERAL_PRINTED_NAME = 'Md. Mostafijur Rahman Nanna';

    /**
     * Move today's advisory body, post holders and self-declarations into the first term, 2026–2029. Runs
     * once: it does nothing if a term already exists or there is nothing to move.
     */
    public function up(): void
    {
        if (DB::table('committee_terms')->exists()) {
            return;
        }

        $hasData = DB::table('advisory_body_members')->exists()
            || DB::table('users')->whereNotNull('secondary_member_type_id')->exists()
            || DB::table('self_declarations')->exists()
            || DB::table('users')->where('member_id', self::PRESIDENT_MEMBER_ID)->exists();

        if (! $hasData) {
            return;
        }

        DB::transaction(function () {
            $now = now();
            $termId = DB::table('committee_terms')->insertGetId([
                'label' => self::LABEL,
                'starts_on' => self::STARTS_ON,
                'ends_on' => self::ENDS_ON,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('advisory_body_members')->update(['committee_term_id' => $termId]);

            $entry = fn (int $userId, int $postId, ?string $name, int $sortOrder): array => [
                'committee_term_id' => $termId,
                'user_id' => $userId,
                'member_type_id' => $postId,
                'name' => $name,
                'served_from' => self::STARTS_ON,
                'served_to' => self::ENDS_ON,
                'show_in_archive' => true,
                'sort_order' => $sortOrder,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $presidentUserId = DB::table('users')->where('member_id', self::PRESIDENT_MEMBER_ID)->value('id');
            $presidentPostId = DB::table('member_types')->where('name', 'President')->value('id');
            if ($presidentUserId !== null && $presidentPostId !== null) {
                DB::table('executive_committee_members')->insert($entry($presidentUserId, $presidentPostId, self::PRESIDENT_PRINTED_NAME, 0));
            }

            $holders = DB::table('users')
                ->whereNotNull('secondary_member_type_id')
                ->orderBy('secondary_member_type_id')
                ->orderBy('id')
                ->get(['id', 'member_id', 'secondary_member_type_id']);

            foreach ($holders->values() as $index => $holder) {
                $name = $holder->member_id === self::SECRETARY_GENERAL_MEMBER_ID ? self::SECRETARY_GENERAL_PRINTED_NAME : null;
                DB::table('executive_committee_members')->insert($entry($holder->id, $holder->secondary_member_type_id, $name, $index + 1));
            }

            DB::table('self_declarations')->update(['committee_term_id' => $termId]);
        });
    }

    /**
     * Data migration: nothing to undo (dropping the tables in the schema migrations removes the data).
     */
    public function down(): void
    {
        //
    }
};
