<?php

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\TShirtSize;
use App\Models\ExStudent;
use App\Models\MemberProfile;
use App\Models\User;
use App\Services\StudentListWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum');
});

/**
 * @param  list<list<mixed>>  $rows  the first row holds the headings
 */
function studentFile(array $rows): UploadedFile
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
    $path = tempnam(sys_get_temp_dir(), 'students');
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'students.xlsx', null, null, true);
}

function savedBook(TestResponse $response): Spreadsheet
{
    $path = tempnam(sys_get_temp_dir(), 'book');
    file_put_contents($path, $response->assertOk()->streamedContent());

    return IOFactory::load($path);
}

it('is for super admins only', function () {
    $this->actingAs(User::factory()->member()->create(), 'sanctum');
    $this->getJson('/api/batch-students/import/template')->assertForbidden();
    foreach (['', '/check', '/problems'] as $step) {
        $this->postJson("/api/batch-students/import{$step}", ['file' => studentFile([['Name', 'SSC Year'], ['A', 2005]])])->assertForbidden();
    }
    expect(ExStudent::count())->toBe(0);
});

it('gives a template with dropdowns that uploads as it is once filled', function () {
    $book = savedBook($this->get('/api/batch-students/import/template'));
    $sheet = $book->getSheetByName('Students');
    expect($sheet->rangeToArray('A1:T1')[0])->toBe(array_column(StudentListWorkbook::COLUMNS, 0))
        ->and($sheet->getDataValidation('G2')->getFormula1())->toBe('"Male,Female,Other"')
        ->and($sheet->getDataValidation('J2001')->getFormula1())->toContain('AB-')
        ->and($sheet->getStyle('H2')->getNumberFormat()->getFormatCode())->toBe('@')
        ->and($book->getSheetByName('How to fill')->getCell('A2')->getValue())->toBe('Name');

    foreach (array_values(StudentListWorkbook::COLUMNS) as $index => [, $example]) {
        $sheet->setCellValueExplicit([$index + 1, 2], $example, 's');
    }
    $path = tempnam(sys_get_temp_dir(), 'filled');
    (new Xlsx($book))->save($path);
    $file = new UploadedFile($path, 'filled.xlsx', null, null, true);

    $this->postJson('/api/batch-students/import/check', ['file' => $file])->assertOk()
        ->assertExactJson(['data' => ['total' => 1, 'ready' => 1, 'repeats' => [], 'problems' => [], 'ignored_columns' => []]]);
    expect(ExStudent::count())->toBe(0);

    $this->postJson('/api/batch-students/import', ['file' => $file])->assertCreated()->assertJsonPath('data.added', 1);
    expect(ExStudent::sole())->name_bangla->toBe('মোঃ আব্দুল করিম')->mobile_number->toBe('01711000000')->ssc_year->toBe(2005)
        ->gender->toBe(Gender::Male)->blood_group->toBe(BloodGroup::BPositive)->is_deceased->toBeFalse()->remarks->toBeNull();
});

it('understands the ways people type numbers and choices', function () {
    $file = studentFile([
        ['Name *', 'SSC  year', 'Mobile', 'Gender', 'Blood Group', 'T-Shirt Size', 'Deceased', 'Hobby'],
        ['  Karim ', '২০০৫', 1711000000, 'm', 'b+ve', '2xl', 'YES', 'Chess'],
        [null, null, null, null, null, null, null, null],
        ['Rahima', 2006, '+880 1811-000000', 'Female', 'O Positive', 'XL', null, null],
        ['=CONCATENATE("Ab","dul")', '=2000+7', null, null, null, null, null, null],
    ]);

    $this->postJson('/api/batch-students/import/check', ['file' => $file])->assertOk()
        ->assertJsonPath('data.total', 3)->assertJsonPath('data.ready', 3)->assertJsonPath('data.ignored_columns', ['Hobby']);
    $this->postJson('/api/batch-students/import', ['file' => $file])->assertCreated();

    [$karim, $rahima, $abdul] = ExStudent::orderBy('id')->get()->all();
    expect($karim)->name->toBe('Karim')->ssc_year->toBe(2005)->mobile_number->toBe('01711000000')->gender->toBe(Gender::Male)
        ->blood_group->toBe(BloodGroup::BPositive)->t_shirt_size->toBe(TShirtSize::XXL)->is_deceased->toBeTrue()
        ->and($rahima)->mobile_number->toBe('+880 1811-000000')->blood_group->toBe(BloodGroup::OPositive)
        ->and($abdul)->name->toBe('Abdul')->ssc_year->toBe(2007);
});

it('adds the good rows and hands back the wrong ones to fix', function () {
    $file = studentFile([
        ['Name', 'SSC Year', 'JSC Year', 'Gender', 'Email', 'Deceased', 'Mobile'],
        ['Good One', 2005, null, 'Male', null, null, null],
        ['Bad Year', 20005, null, null, null, null, '01711000001'],
        ['No Batch', null, null, null, null, null, null],
        [null, 2005, null, null, null, null, null],
        ['Bad Choices', 2005, null, 'Boy', 'nope', 'maybe', null],
        ['Good Two', null, 2010, null, null, 'No', null],
    ]);

    $problems = $this->postJson('/api/batch-students/import/check', ['file' => $file])->assertOk()->assertJsonPath('data.ready', 2)->json('data.problems');
    expect($problems)->toBe([
        ['row' => 3, 'name' => 'Bad Year', 'errors' => ['The SSC Year must have 4 digits, such as 2005.']],
        ['row' => 4, 'name' => 'No Batch', 'errors' => ['Enter the SSC year or the JSC year.']],
        ['row' => 5, 'name' => null, 'errors' => ['The Name is missing.']],
        ['row' => 6, 'name' => 'Bad Choices', 'errors' => [
            'The Gender must be Male, Female or Other.', 'The Email field must be a valid email address.', 'Deceased must be Yes or No.',
        ]],
    ]);

    $this->postJson('/api/batch-students/import', ['file' => $file])->assertCreated()->assertJsonPath('data.added', 2);
    expect(ExStudent::orderBy('id')->pluck('name')->all())->toBe(['Good One', 'Good Two']);

    $book = savedBook($this->post('/api/batch-students/import/problems', ['file' => $file]));
    $sheet = $book->getSheetByName('Students');
    expect(array_column($sheet->rangeToArray('A2:A6'), 0))->toBe(['Bad Year', 'No Batch', null, 'Bad Choices', null])
        ->and($sheet->getCell('A2')->getValue())->toBe('Bad Year')
        ->and($sheet->getCell('H2')->getValue())->toBe('01711000001')
        ->and($sheet->getCell('U1')->getValue())->toBe('Problem')
        ->and($sheet->getCell('U2')->getValue())->toBe('The SSC Year must have 4 digits, such as 2005.');

    $sheet->setCellValue('E2', 2005)->removeRow(3, 3);
    $path = tempnam(sys_get_temp_dir(), 'fixed');
    (new Xlsx($book))->save($path);
    $this->postJson('/api/batch-students/import/check', ['file' => new UploadedFile($path, 'fixed.xlsx', null, null, true)])->assertOk()
        ->assertJsonPath('data.ready', 1)->assertJsonPath('data.problems', [])->assertJsonPath('data.ignored_columns', []);
});

it('skips repeats unless the admin asks for the row', function () {
    $member = User::factory()->member()->create(['name' => 'Member One', 'member_id' => 'G-2005-0001', 'phone' => '01711000009']);
    MemberProfile::create(['user_id' => $member->id, 'ssc_year' => 2005, 'father_name' => 'Father One']);
    $listed = ExStudent::factory()->create(['name' => 'Md. Karim', 'ssc_year' => 2005, 'father_name' => 'Rahim', 'mobile_number' => '01711000001', 'remarks' => 'keep'])->fresh();
    $file = studentFile([
        ['Name', 'SSC Year', "Father's Name", 'Mobile'],
        ['md karim', 2005, null, null],
        ['Md. Karim', 2005, 'Someone Else', null],
        ['Md. Karim', 2006, 'Rahim', null],
        ['Member One', 2005, null, null],
        ['Other Name', 2010, null, '+8801711000009'],
        ['New Person', 2005, null, null],
        ['NEW  PERSON', 2005, null, null],
    ]);

    $this->postJson('/api/batch-students/import/check', ['file' => $file])->assertOk()->assertJsonPath('data.ready', 3)->assertJsonPath('data.repeats', [
        ['row' => 2, 'name' => 'md karim', 'reason' => 'Already on the list: same name and batch.'],
        ['row' => 5, 'name' => 'Member One', 'reason' => 'Already a member (G-2005-0001): same name and batch.'],
        ['row' => 6, 'name' => 'Other Name', 'reason' => 'Already a member (G-2005-0001): same mobile number.'],
        ['row' => 8, 'name' => 'NEW  PERSON', 'reason' => 'Same name and batch as row 7 of this file.'],
    ]);

    $this->postJson('/api/batch-students/import', ['file' => $file, 'add_anyway' => [8, 999]])->assertCreated()->assertJsonPath('data.added', 4);
    expect($listed->fresh()->getAttributes())->toBe($listed->getAttributes())
        ->and($member->fresh()->name)->toBe('Member One');

    // Sending the same file again adds nobody.
    $this->postJson('/api/batch-students/import', ['file' => $file])->assertCreated()->assertJsonPath('data.added', 0);
    expect(ExStudent::count())->toBe(5);
});

it('explains a file it cannot use', function (UploadedFile $file, string $message) {
    $this->postJson('/api/batch-students/import/check', ['file' => $file])->assertUnprocessable()->assertJsonPath('errors.file.0', $message);
})->with([
    'not Excel' => [fn () => UploadedFile::fake()->create('list.pdf', 10), 'Choose an Excel file that ends in .xlsx.'],
    'broken' => [fn () => UploadedFile::fake()->createWithContent('list.xlsx', 'not a zip'), 'This file could not be read. Save it from Excel as .xlsx and try again.'],
    'other headings' => [fn () => studentFile([['Product', 'Price'], ['Pen', 5]]), 'The first row must have the template\'s headings, with Name and SSC Year or JSC Year. Download the template and copy your list into it.'],
    'empty' => [fn () => studentFile([['Name', 'SSC Year']]), 'There are no people in this file.'],
    'too many' => [fn () => studentFile([['Name', 'SSC Year'], ...array_map(fn (int $n): array => ["Person {$n}", 2005], range(1, 2001))]), 'This file has 2001 people. Upload at most 2000 at a time.'],
]);

it('adds 2000 people from one file', function () {
    $file = studentFile([['Name', 'SSC Year'], ...array_map(fn (int $n): array => ["Person {$n}", 2005], range(1, 2000))]);

    $this->postJson('/api/batch-students/import', ['file' => $file])->assertCreated()->assertJsonPath('data.added', 2000);
    expect(ExStudent::count())->toBe(2000);
});
