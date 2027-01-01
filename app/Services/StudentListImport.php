<?php

namespace App\Services;

use App\Http\Requests\Api\StoreExStudentRequest;
use App\Models\ExStudent;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Uploading ex-students from Excel. Every row is ready, has mistakes, or repeats someone; repeats are added only when
 * the admin asks for that row. Nothing already on the list is ever changed.
 */
class StudentListImport
{
    private const BANGLA_DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public function __construct(private StudentListWorkbook $workbook, private BatchStudentList $list) {}

    /**
     * Sort the file's rows without saving anything.
     *
     * @return array{
     *     total: int,
     *     ready: array<int, array<string, mixed>>,
     *     repeats: list<array{row: int, name: string, reason: string, data: array<string, mixed>}>,
     *     problems: list<array{row: int, name: string|null, errors: list<string>, cells: array<string, string>}>,
     *     ignored_columns: list<string>,
     * }
     *
     * @throws ValidationException
     */
    public function check(string $path): array
    {
        ['rows' => $rows, 'ignored_columns' => $ignored] = $this->workbook->read($path);
        $people = $memberByMobile = [];
        foreach ($this->list->rows() as $person) {
            $isMember = $person['source'] !== BatchStudentList::SOURCE_EX_STUDENT;
            $known = $isMember ? "Already a member ({$person['member_id']})" : 'Already on the list';
            $people[$this->key($person['name'], $person['batch_year'])][] = $this->identity($person) + ['reason' => "{$known}: same name and batch."];
            $mobile = BatchStudentList::normaliseMobile($person['mobile_number']);
            if ($isMember && $mobile !== null) {
                $memberByMobile[$mobile] = "{$known}: same mobile number.";
            }
        }

        $ready = $repeats = $problems = [];
        foreach ($rows as $number => $cells) {
            $data = $this->clean($cells);
            $errors = $this->errors($data);
            if ($errors !== []) {
                $problems[] = ['row' => $number, 'name' => $cells['name'] ?? null, 'errors' => $errors, 'cells' => $cells];

                continue;
            }

            $identity = $this->identity($data);
            $key = $this->key($data['name'], (int) ($data['ssc_year'] ?? $data['jsc_year']));
            $reason = Arr::first($people[$key] ?? [], fn (array $person): bool => $this->samePerson($person, $identity))['reason']
                ?? $memberByMobile[$identity['mobile'] ?? ''] ?? null;
            if ($reason !== null) {
                $repeats[] = ['row' => $number, 'name' => $data['name'], 'reason' => $reason, 'data' => $data];

                continue;
            }

            $ready[$number] = $data;
            $people[$key][] = $identity + ['reason' => "Same name and batch as row {$number} of this file."];
        }

        return ['total' => count($rows), 'ready' => $ready, 'repeats' => $repeats, 'problems' => $problems, 'ignored_columns' => $ignored];
    }

    /**
     * Check the file again and add its ready rows, plus the repeats whose row numbers are given: all or none.
     *
     * @param  list<int>  $addAnyway
     * @return int how many people were added
     *
     * @throws ValidationException
     */
    public function add(string $path, array $addAnyway): int
    {
        // One upload at a time, so sending the same file twice at once cannot add everyone twice.
        return Cache::lock('student-list-import', 120)->block(30, function () use ($path, $addAnyway): int {
            $report = $this->check($path);
            $people = $report['ready'];
            foreach ($report['repeats'] as $repeat) {
                if (in_array($repeat['row'], $addAnyway, true)) {
                    $people[$repeat['row']] = $repeat['data'];
                }
            }
            ksort($people);
            DB::transaction(fn () => array_walk($people, fn (array $data) => ExStudent::create($data)));

            return count($people);
        });
    }

    /**
     * The typed text as the Add ex-student form would send it. Common spellings of the fixed values are understood;
     * anything else is left for the rules to refuse.
     *
     * @param  array<string, string>  $cells
     * @return array<string, mixed>
     */
    private function clean(array $cells): array
    {
        foreach (array_intersect_key($cells, array_flip(['ssc_year', 'jsc_year', 'mobile_number'])) as $field => $value) {
            $cells[$field] = strtr($value, self::BANGLA_DIGITS);
        }
        // Excel drops the first 0 of a number that was not typed as text.
        if (preg_match('/^1\d{9}$/', $cells['mobile_number'] ?? '')) {
            $cells['mobile_number'] = '0'.$cells['mobile_number'];
        }
        if (isset($cells['gender'])) {
            $gender = mb_strtoupper($cells['gender']);
            $cells['gender'] = ['M' => 'MALE', 'F' => 'FEMALE'][$gender] ?? $gender;
        }
        if (isset($cells['t_shirt_size'])) {
            $size = (string) preg_replace('/[\s-]+/', '', mb_strtoupper($cells['t_shirt_size']));
            $cells['t_shirt_size'] = ['2XL' => 'XXL', '3XL' => 'XXXL', 'XXXXL' => '4XL', 'XXXXXL' => '5XL'][$size] ?? $size;
        }
        if (isset($cells['blood_group'])) {
            $group = str_replace(['POSITIVE', 'NEGATIVE', '−', '–'], ['+', '-', '-', '-'], mb_strtoupper($cells['blood_group']));
            $cells['blood_group'] = (string) preg_replace('/[\s()]+|VE\b/', '', $group);
        }
        $deceased = mb_strtolower($cells['is_deceased'] ?? 'no');

        return ['is_deceased' => match ($deceased) {
            'yes', 'y', 'true', '1' => true,
            'no', 'n', 'false', '0' => false,
            default => $deceased,
        }] + $cells;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function errors(array $data): array
    {
        $request = new StoreExStudentRequest;
        $year = 'The :attribute must have 4 digits, such as 2005.';
        $validator = Validator::make($data, Arr::except($request->rules(), 'photo'), $request->messages() + [
            'ssc_year.integer' => $year, 'ssc_year.between' => $year, 'jsc_year.integer' => $year, 'jsc_year.between' => $year,
            'name.required' => 'The Name is missing.',
            'gender' => 'The Gender must be Male, Female or Other.',
            'blood_group' => 'The Blood Group is not one of the choices.',
            't_shirt_size' => 'The T-Shirt Size is not one of the choices.',
            'is_deceased.boolean' => 'Deceased must be Yes or No.',
        ], array_map(fn (array $column): string => $column[0], StudentListWorkbook::COLUMNS));
        $errors = $validator->errors()->all();

        // A broken Excel formula shows its error code in the cell.
        foreach ($data as $field => $value) {
            if (is_string($value) && preg_match('~^#(N/A|REF!|VALUE!|NAME\?|DIV/0!|NUM!|NULL!)$~', $value)) {
                $errors[] = 'The '.StudentListWorkbook::COLUMNS[$field][0].' cell has an Excel error.';
            }
        }

        return array_values(array_unique($errors));
    }

    private function key(string $name, ?int $batch): string
    {
        return BatchStudentList::normaliseName($name).'|'.$batch;
    }

    /**
     * What tells apart two people with the same name and batch.
     *
     * @param  array<string, mixed>  $person
     * @return array{father: string, mobile: string|null}
     */
    private function identity(array $person): array
    {
        return [
            'father' => BatchStudentList::normaliseName($person['father_name'] ?? null),
            'mobile' => BatchStudentList::normaliseMobile($person['mobile_number'] ?? null),
        ];
    }

    /**
     * @param  array{father: string, mobile: string|null}  $a
     * @param  array{father: string, mobile: string|null}  $b
     */
    private function samePerson(array $a, array $b): bool
    {
        $fathersDiffer = $a['father'] !== '' && $b['father'] !== '' && $a['father'] !== $b['father'];
        $mobilesDiffer = $a['mobile'] !== null && $b['mobile'] !== null && $a['mobile'] !== $b['mobile'];

        return ! $fathersDiffer && ! $mobilesDiffer;
    }
}
