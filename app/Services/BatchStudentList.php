<?php

namespace App\Services;

use App\Models\ExStudent;
use App\Models\MemberProfile;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * The batch-wise student list: every approved member (live profile data) plus every ex-student typed in by an
 * admin. An ex-student linked to a member shows the member's live details with its own health, deceased and
 * remarks, and the member is not listed a second time. Batch = SSC year, otherwise JSC year.
 *
 * The association has hundreds of members, not millions, so the two sources are merged, filtered and sorted in
 * PHP; one code path then serves the page, the batch picker and the Excel export.
 */
class BatchStudentList
{
    public const SOURCE_MEMBER = 'member';

    public const SOURCE_EX_STUDENT = 'ex_student';

    public const SOURCE_LINKED = 'linked';

    /**
     * Rows matching the filters, newest batch first (rows without a batch last), then by name.
     *
     * @param  array{batch?: int|string|null, source?: string|null, condition?: string|null, search?: string|null}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(array $filters = []): Collection
    {
        $rows = $this->allRows();

        $batch = isset($filters['batch']) && $filters['batch'] !== '' ? (int) $filters['batch'] : null;
        $source = $filters['source'] ?? null;
        $condition = $filters['condition'] ?? null;
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $rows
            ->when($batch !== null, fn (Collection $c) => $c->where('batch_year', $batch))
            ->when($source !== null, fn (Collection $c) => $c->where('source', $source))
            ->when($condition !== null, fn (Collection $c) => $c->filter(fn (array $row): bool => $this->matchesCondition($row, $condition)))
            ->when($search !== '', fn (Collection $c) => $c->filter(fn (array $row): bool => $this->matchesSearch($row, $search)))
            ->sort(function (array $a, array $b): int {
                if ($a['batch_year'] !== $b['batch_year']) {
                    return ($b['batch_year'] ?? -1) <=> ($a['batch_year'] ?? -1);
                }

                return strcasecmp($a['name'], $b['name']);
            })
            ->values();
    }

    /**
     * Batch years that have at least one row, newest first.
     *
     * @return list<int>
     */
    public function batchYears(): array
    {
        return $this->allRows()
            ->pluck('batch_year')
            ->filter(fn (?int $year): bool => $year !== null)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function allRows(): Collection
    {
        $members = User::query()
            ->where('role', UserRole::Member)
            ->whereNotNull('member_id')
            ->with('memberProfile')
            ->get();
        $exStudents = ExStudent::query()->with('user.memberProfile')->get();
        $linkedUserIds = $exStudents->pluck('user_id')->filter()->all();
        $matcher = $this->possibleMatchFinder($members, $linkedUserIds);

        $memberRows = $members
            ->reject(fn (User $user): bool => in_array($user->id, $linkedUserIds, true))
            ->map(fn (User $user): array => $this->memberRow($user));

        $exStudentRows = $exStudents->map(function (ExStudent $exStudent) use ($matcher): array {
            if ($exStudent->user) {
                return $this->linkedRow($exStudent, $exStudent->user);
            }

            return $this->exStudentRow($exStudent, $matcher($exStudent));
        });

        return $memberRows->concat($exStudentRows)->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function memberRow(User $user): array
    {
        return [
            'key' => 'm-'.$user->id,
            'source' => self::SOURCE_MEMBER,
            'ex_student_id' => null,
            ...$this->memberDetails($user),
            'health_condition' => null,
            'is_deceased' => false,
            'remarks' => null,
            'possible_match' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linkedRow(ExStudent $exStudent, User $user): array
    {
        return [
            'key' => 'e-'.$exStudent->id,
            'source' => self::SOURCE_LINKED,
            'ex_student_id' => $exStudent->id,
            ...$this->memberDetails($user),
            'health_condition' => $exStudent->health_condition,
            'is_deceased' => $exStudent->is_deceased,
            'remarks' => $exStudent->remarks,
            'possible_match' => null,
        ];
    }

    /**
     * @param  array{user_id: int, member_id: string, name: string, reason: string}|null  $possibleMatch
     * @return array<string, mixed>
     */
    private function exStudentRow(ExStudent $exStudent, ?array $possibleMatch): array
    {
        return [
            'key' => 'e-'.$exStudent->id,
            'source' => self::SOURCE_EX_STUDENT,
            'ex_student_id' => $exStudent->id,
            'user_id' => null,
            'member_id' => null,
            'is_disabled' => false,
            'batch_year' => $exStudent->batchYear(),
            'name' => $exStudent->name,
            'name_bangla' => $exStudent->name_bangla,
            'photo' => $exStudent->photo ? Storage::disk('public')->url($exStudent->photo) : null,
            'father_name' => $exStudent->father_name,
            'mother_name' => $exStudent->mother_name,
            'gender' => $exStudent->gender?->value,
            'ssc_year' => $exStudent->ssc_year,
            'jsc_year' => $exStudent->jsc_year,
            'highest_educational_degree' => $exStudent->highest_educational_degree,
            'present_address' => $exStudent->present_address,
            'permanent_address' => $exStudent->permanent_address,
            'email' => $exStudent->email,
            'mobile_number' => $exStudent->mobile_number,
            'profession' => $exStudent->profession,
            'designation' => $exStudent->designation,
            'institute_name' => $exStudent->institute_name,
            't_shirt_size' => $exStudent->t_shirt_size?->value,
            'blood_group' => $exStudent->blood_group?->value,
            'health_condition' => $exStudent->health_condition,
            'is_deceased' => $exStudent->is_deceased,
            'remarks' => $exStudent->remarks,
            'possible_match' => $possibleMatch,
        ];
    }

    /**
     * A member's live details, shared by member rows and linked ex-student rows.
     *
     * @return array<string, mixed>
     */
    private function memberDetails(User $user): array
    {
        /** @var MemberProfile|null $profile */
        $profile = $user->memberProfile;
        $sscYear = $profile?->ssc_year !== null ? (int) $profile->ssc_year : null;
        $jscYear = $profile?->jsc_year !== null ? (int) $profile->jsc_year : null;

        return [
            'user_id' => $user->id,
            'member_id' => $user->member_id,
            'is_disabled' => $user->disabled_at !== null,
            'batch_year' => $sscYear ?? $jscYear,
            'name' => $user->name,
            'name_bangla' => $profile?->name_bangla,
            'photo' => $profile?->photo ? Storage::disk('public')->url($profile->photo) : null,
            'father_name' => $profile?->father_name,
            'mother_name' => $profile?->mother_name,
            'gender' => $profile?->gender,
            'ssc_year' => $sscYear,
            'jsc_year' => $jscYear,
            'highest_educational_degree' => $profile?->highest_educational_degree,
            'present_address' => $profile?->present_address,
            'permanent_address' => $profile?->permanent_address,
            'email' => $user->email,
            'mobile_number' => $user->phone,
            'profession' => $profile?->profession,
            'designation' => $profile?->designation,
            'institute_name' => $profile?->institute_name,
            't_shirt_size' => $profile?->t_shirt_size,
            'blood_group' => $profile?->blood_group,
        ];
    }

    /**
     * Builds the "possible match" lookup for unlinked ex-students: a not-yet-linked member in the same batch with
     * the same normalised name, otherwise any not-yet-linked member with the same mobile number. Nothing is linked
     * automatically; the admin confirms.
     *
     * @param  Collection<int, User>  $members
     * @param  list<int>  $linkedUserIds
     * @return \Closure(ExStudent): (array{user_id: int, member_id: string, name: string, reason: string}|null)
     */
    private function possibleMatchFinder(Collection $members, array $linkedUserIds): \Closure
    {
        $byNameAndBatch = [];
        $byMobile = [];
        foreach ($members as $member) {
            if (in_array($member->id, $linkedUserIds, true)) {
                continue;
            }
            $profile = $member->memberProfile;
            $batch = $profile?->ssc_year ?? $profile?->jsc_year;
            $name = self::normaliseName($member->name);
            if ($batch !== null && $name !== '') {
                $byNameAndBatch[$name.'|'.(int) $batch] ??= $member;
            }
            $mobile = self::normaliseMobile($member->phone);
            if ($mobile !== null) {
                $byMobile[$mobile] ??= $member;
            }
        }

        return function (ExStudent $exStudent) use ($byNameAndBatch, $byMobile): ?array {
            $batch = $exStudent->batchYear();
            $nameKey = self::normaliseName($exStudent->name).'|'.$batch;
            if ($batch !== null && isset($byNameAndBatch[$nameKey])) {
                return self::matchInfo($byNameAndBatch[$nameKey], 'same name and batch');
            }
            $mobile = self::normaliseMobile($exStudent->mobile_number);
            if ($mobile !== null && isset($byMobile[$mobile])) {
                return self::matchInfo($byMobile[$mobile], 'same mobile number');
            }

            return null;
        };
    }

    /**
     * @return array{user_id: int, member_id: string, name: string, reason: string}
     */
    private static function matchInfo(User $member, string $reason): array
    {
        return ['user_id' => $member->id, 'member_id' => (string) $member->member_id, 'name' => $member->name, 'reason' => $reason];
    }

    /**
     * Lower case, punctuation removed, spaces collapsed: "Md. Abdul  Karim" and "md abdul karim" match.
     */
    public static function normaliseName(?string $name): string
    {
        $name = mb_strtolower((string) $name);
        $name = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    /**
     * The last ten digits of a phone number, so "+8801711000000" and "01711000000" match; null when too short.
     */
    public static function normaliseMobile(?string $mobile): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $mobile);

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }

    /**
     * alive: not deceased; deceased: ex-student rows marked deceased; ill: ex-student rows with a health note who
     * are not deceased. Member rows carry no health data, so they only ever match "alive".
     *
     * @param  array<string, mixed>  $row
     */
    private function matchesCondition(array $row, string $condition): bool
    {
        return match ($condition) {
            'alive' => ! $row['is_deceased'],
            'deceased' => $row['is_deceased'],
            'ill' => ! $row['is_deceased'] && trim((string) $row['health_condition']) !== '',
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function matchesSearch(array $row, string $search): bool
    {
        foreach (['name', 'name_bangla', 'mobile_number', 'member_id'] as $field) {
            if ($row[$field] !== null && str_contains(mb_strtolower((string) $row[$field]), $search)) {
                return true;
            }
        }

        return false;
    }
}
