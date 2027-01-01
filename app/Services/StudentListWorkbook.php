<?php

namespace App\Services;

use App\Enums\BloodGroup;
use App\Enums\TShirtSize;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The Excel files of the batch-wise student list upload: the template, the file of rows to fix, and reading a
 * filled one. Headings are the ones the list's Excel export uses.
 */
class StudentListWorkbook
{
    /** Most people in one file. */
    public const MAX_ROWS = 2000;

    /** Last sheet row that is read; formatted but empty rows may reach past the people. */
    private const LAST_ROW = 10000;

    private const SHEET = 'Students';

    private const PROBLEM = 'Problem';

    /**
     * Columns in template order: field => [heading, example, how to fill it].
     *
     * @var array<string, array{string, string, string}>
     */
    public const COLUMNS = [
        'name' => ['Name', 'Md. Abdul Karim', 'Required.'],
        'name_bangla' => ['Name (Bangla)', 'মোঃ আব্দুল করিম', ''],
        'father_name' => ["Father's Name", 'Md. Abdur Rahim', 'Helps tell apart two people with the same name and batch.'],
        'mother_name' => ["Mother's Name", 'Rahima Begum', ''],
        'ssc_year' => ['SSC Year', '2005', 'Enter the SSC year or the JSC year. The SSC year decides the batch.'],
        'jsc_year' => ['JSC Year', '', 'For people who left before SSC.'],
        'gender' => ['Gender', 'Male', 'Male, Female or Other.'],
        'mobile_number' => ['Mobile', '01711000000', 'Keep the first 0.'],
        'email' => ['Email', 'karim@example.com', ''],
        'blood_group' => ['Blood Group', 'B+', 'Choose from the list.'],
        't_shirt_size' => ['T-Shirt Size', 'XL', 'Choose from the list.'],
        'profession' => ['Profession', 'Teacher', ''],
        'designation' => ['Designation', 'Assistant Teacher', ''],
        'institute_name' => ['Institute Name', 'Jahapur Secondary School', 'Where the person works.'],
        'highest_educational_degree' => ['Highest Educational Degree', 'MA', ''],
        'present_address' => ['Present Address', 'Babuganj, Barishal', ''],
        'permanent_address' => ['Permanent Address', 'Jahapur, Babuganj, Barishal', ''],
        'is_deceased' => ['Deceased', 'No', 'Yes or No. Empty means No.'],
        'health_condition' => ['Health Condition', '', 'Only if the person is ill.'],
        'remarks' => ['Remarks', '', ''],
    ];

    /**
     * The empty template, with a second sheet that explains the columns.
     */
    public function template(): StreamedResponse
    {
        $book = $this->build([]);
        $help = $book->createSheet()->setTitle('How to fill');
        $help->fromArray(['Column', 'Example', 'How to fill it']);
        $row = 2;
        foreach (self::COLUMNS as [$heading, $example, $note]) {
            foreach ([$heading, $example, $note] as $column => $text) {
                $help->setCellValueExplicit([$column + 1, $row], $text, DataType::TYPE_STRING);
            }
            $row++;
        }
        $help->setCellValue([1, $row + 1], 'Write one person in each row of the "'.self::SHEET.'" sheet, at most '.self::MAX_ROWS.' people. Keep the headings as they are. Photos are added later with Edit.');
        $this->styleHeadings($help, 3);
        foreach (['A' => 28, 'B' => 32, 'C' => 70] as $column => $width) {
            $help->getColumnDimension($column)->setWidth($width);
        }

        return $this->download($book, 'student-list-template.xlsx');
    }

    /**
     * The rows that could not be added, as they were typed, with the reason in a last column. The fixed file can be
     * uploaded as it is.
     *
     * @param  list<array{cells: array<string, string>, errors: list<string>}>  $rows
     */
    public function problems(array $rows): StreamedResponse
    {
        return $this->download($this->build($rows), 'student-list-to-fix.xlsx');
    }

    /**
     * Read a filled file: the typed text of every non-empty row, by field and sheet row number.
     *
     * @return array{rows: array<int, array<string, string>>, ignored_columns: list<string>}
     *
     * @throws ValidationException
     */
    public function read(string $path): array
    {
        try {
            $reader = new XlsxReader;
            $info = collect($reader->listWorksheetInfo($path));
            $sheetInfo = $info->firstWhere('worksheetName', self::SHEET) ?? $info->first();
            if ((int) $sheetInfo['totalRows'] <= self::LAST_ROW) {
                $reader->setReadDataOnly(true)->setLoadSheetsOnly([$sheetInfo['worksheetName']]);
                $sheet = $reader->load($path)->getSheet(0);
            }
        } catch (Throwable $e) {
            report($e);
            $this->refuse('This file could not be read. Save it from Excel as .xlsx and try again.');
        }
        if (! isset($sheet)) {
            $this->refuse('The sheet goes down to row '.$sheetInfo['totalRows'].'. Delete the empty rows below the list and keep to '.self::MAX_ROWS.' people.');
        }

        return $this->readSheet($sheet);
    }

    /**
     * @return array{rows: array<int, array<string, string>>, ignored_columns: list<string>}
     */
    private function readSheet(Worksheet $sheet): array
    {
        $fieldByHeading = [];
        foreach (self::COLUMNS as $field => [$heading]) {
            $fieldByHeading[$this->headingKey($heading)] = $field;
        }

        $fields = [];
        $ignored = [];
        $rows = [];
        foreach ($sheet->getRowIterator() as $sheetRow) {
            $number = $sheetRow->getRowIndex();
            $cells = [];
            foreach ($sheetRow->getCellIterator() as $column => $cell) {
                $text = $this->text($cell);
                if ($number === 1) {
                    $field = $fieldByHeading[$this->headingKey($text)] ?? null;
                    if ($field !== null && ! in_array($field, $fields, true)) {
                        $fields[$column] = $field;
                    } elseif ($text !== '' && $text !== self::PROBLEM) {
                        $ignored[] = $text;
                    }
                } elseif (isset($fields[$column]) && $text !== '') {
                    $cells[$fields[$column]] = $text;
                }
            }
            if ($number === 1 && (! in_array('name', $fields, true) || ! array_intersect(['ssc_year', 'jsc_year'], $fields))) {
                $this->refuse('The first row must have the template\'s headings, with Name and SSC Year or JSC Year. Download the template and copy your list into it.');
            }
            if ($cells !== []) {
                $rows[$number] = $cells;
            }
        }

        if ($rows === []) {
            $this->refuse('There are no people in this file.');
        }
        if (count($rows) > self::MAX_ROWS) {
            $this->refuse('This file has '.count($rows).' people. Upload at most '.self::MAX_ROWS.' at a time.');
        }

        return ['rows' => $rows, 'ignored_columns' => $ignored];
    }

    /**
     * A cell as the person sees it. Formulas give their last result and are never run here.
     */
    private function text(Cell $cell): string
    {
        $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return number_format($value, 0, '', '');
        }

        return (string) preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', (string) $value);
    }

    private function headingKey(string $heading): string
    {
        return (string) preg_replace('/[^a-z]/', '', mb_strtolower($heading));
    }

    /**
     * @param  list<array{cells: array<string, string>, errors: list<string>}>  $rows
     */
    private function build(array $rows): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle(self::SHEET);
        $fields = array_keys(self::COLUMNS);
        $lastRow = self::MAX_ROWS + 1;

        foreach ($fields as $index => $field) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $heading = self::COLUMNS[$field][0];
            $sheet->setCellValue($letter.'1', $heading);
            $sheet->getColumnDimension($letter)->setWidth(max(14, mb_strlen($heading) + 4));
            $validation = $this->cellRule($field);
            if ($validation) {
                $sheet->setDataValidation("{$letter}2:{$letter}{$lastRow}", $validation);
            }
            foreach ($rows as $offset => $row) {
                $sheet->setCellValueExplicit($letter.($offset + 2), $row['cells'][$field] ?? '', DataType::TYPE_STRING);
            }
            if ($field === 'mobile_number') {
                $sheet->getStyle("{$letter}2:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
        }

        $columns = count($fields);
        if ($rows !== []) {
            $letter = Coordinate::stringFromColumnIndex(++$columns);
            $sheet->setCellValue($letter.'1', self::PROBLEM)->getColumnDimension($letter)->setWidth(60);
            foreach ($rows as $offset => $row) {
                $sheet->setCellValueExplicit($letter.($offset + 2), implode(' ', $row['errors']), DataType::TYPE_STRING);
            }
        }
        $this->styleHeadings($sheet, $columns);

        return $book;
    }

    /**
     * What Excel lets people type in a column: a dropdown, a year, or anything (null).
     */
    private function cellRule(string $field): ?DataValidation
    {
        $options = match ($field) {
            'gender' => ['Male', 'Female', 'Other'],
            'blood_group' => array_column(BloodGroup::cases(), 'value'),
            't_shirt_size' => array_column(TShirtSize::cases(), 'value'),
            'is_deceased' => ['Yes', 'No'],
            default => null,
        };
        $rule = (new DataValidation)->setAllowBlank(true)->setShowErrorMessage(true)->setErrorTitle(self::COLUMNS[$field][0]);

        return match (true) {
            $options !== null => $rule->setType(DataValidation::TYPE_LIST)->setShowDropDown(true)
                ->setFormula1('"'.implode(',', $options).'"')->setError('Choose one of: '.implode(', ', $options)),
            in_array($field, ['ssc_year', 'jsc_year'], true) => $rule->setType(DataValidation::TYPE_WHOLE)
                ->setOperator(DataValidation::OPERATOR_BETWEEN)->setFormula1('1900')->setFormula2('2100')->setError('Write the year with 4 digits, such as 2005.'),
            default => null,
        };
    }

    private function styleHeadings(Worksheet $sheet, int $columns): void
    {
        $style = $sheet->getStyle([1, 1, $columns, 1]);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F8');
        $sheet->freezePane('A2');
    }

    private function download(Spreadsheet $book, string $filename): StreamedResponse
    {
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(fn () => (new XlsxWriter($book))->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
