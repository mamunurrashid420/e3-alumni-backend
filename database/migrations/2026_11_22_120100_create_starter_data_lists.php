<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The eight lists from Mostafiz's workbook (client item 20), so production gets them on `migrate`. Columns follow
 * the sheets with typos fixed; "Serial" is dropped because row order is the serial. Admins can change every
 * column afterwards on the Manage lists page.
 */
return new class extends Migration
{
    private const GENDER = ['Male', 'Female', 'Other'];

    private const T_SHIRT = ['S', 'M', 'L', 'XL', 'XXL', 'XXXL', '4XL', '5XL'];

    private const BLOOD = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();
        foreach ($this->lists() as $listIndex => $list) {
            $listId = DB::table('data_lists')->insertGetId([
                'name' => $list['name'],
                'slug' => $list['slug'],
                'group' => $list['group'],
                'sort_order' => $listIndex + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $keys = [];
            foreach ($list['columns'] as $columnIndex => $column) {
                [$label, $type] = $column;
                $base = Str::limit(Str::slug($label, '_'), 60, '') ?: 'column';
                $key = $base;
                for ($n = 2; in_array($key, $keys, true); $n++) {
                    $key = $base.'_'.$n;
                }
                $keys[] = $key;

                DB::table('data_list_columns')->insert([
                    'data_list_id' => $listId,
                    'key' => $key,
                    'label' => $label,
                    'type' => $type,
                    'options' => isset($column['options']) ? json_encode($column['options'], JSON_UNESCAPED_UNICODE) : null,
                    'required' => $column['required'] ?? false,
                    'section' => $column['section'] ?? null,
                    'sort_order' => $columnIndex + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('data_lists')->whereIn('slug', array_column($this->lists(), 'slug'))->delete();
    }

    /**
     * @return list<array{name: string, slug: string, group: string, columns: list<array<int|string, mixed>>}>
     */
    private function lists(): array
    {
        $serviceProvider = [
            ['Name of Proprietor / Company Name', 'text', 'required' => true],
            ['Address', 'long_text'],
            ['General Contact Person', 'text'],
            ['Contact Number', 'phone'],
            ['City Name or Area', 'text'],
            ['Responsible Person of Committee', 'text'],
            ['Mobile Number of Responsible Person', 'phone'],
            ['Extra Information', 'long_text'],
            ['Remarks', 'long_text'],
        ];

        return [
            [
                'name' => 'Hospitals',
                'slug' => 'hospitals',
                'group' => 'Services',
                'columns' => [
                    ['Photo of Hospital', 'photo'],
                    ['Name of Hospital', 'text', 'required' => true],
                    ['Address', 'long_text'],
                    ['General Contact with Name', 'text'],
                    ['Contact Person 2 with Number', 'text'],
                    ['Contact Person 3 with Number', 'text'],
                    ['Responsible Person of Committee', 'text'],
                    ['Mobile Number of Responsible Person', 'phone'],
                    ['Extra Information', 'long_text'],
                    ['Remarks', 'long_text'],
                ],
            ],
            ['name' => 'Ambulances', 'slug' => 'ambulances', 'group' => 'Services', 'columns' => $serviceProvider],
            ['name' => 'Blood Banks', 'slug' => 'blood-banks', 'group' => 'Services', 'columns' => $serviceProvider],
            [
                'name' => 'Running Students',
                'slug' => 'running-students',
                'group' => 'School',
                'columns' => [
                    ['Photo', 'photo'],
                    ['Name', 'text', 'required' => true],
                    ['Name in Bangla', 'text'],
                    ["Father's Name", 'text'],
                    ["Mother's Name", 'text'],
                    ['Gender', 'dropdown', 'options' => self::GENDER],
                    ['Class', 'text'],
                    ['Roll', 'text'],
                    ['Department', 'text'],
                    ['SSC Batch', 'number'],
                    ['Highest Educational Degree', 'text'],
                    ['Present Address', 'long_text'],
                    ['Permanent Address', 'long_text'],
                    ['Email', 'email'],
                    ['Mobile / Phone', 'phone'],
                    ['Profession', 'text'],
                    ['Designation', 'text'],
                    ['Institute / Workplace', 'text'],
                    ['T-shirt Size', 'dropdown', 'options' => self::T_SHIRT],
                    ['Blood Group', 'dropdown', 'options' => self::BLOOD],
                    ['Membership No', 'text'],
                    ['Health Condition', 'long_text'],
                    ['Alive or Dead', 'dropdown', 'options' => ['Alive', 'Dead']],
                    ['Remarks', 'long_text'],
                ],
            ],
            [
                'name' => 'Other School Information',
                'slug' => 'other-school-information',
                'group' => 'School',
                'columns' => [
                    ['Photo of School', 'photo'],
                    ['School Name', 'text', 'required' => true],
                    ['Address', 'long_text'],
                    ['Head Teacher Name', 'text'],
                    ['Mobile Number of Head Teacher', 'phone'],
                    ['Office Contact Person', 'text'],
                    ['Office Contact Number', 'phone'],
                    ['Result of SSC (last 3 years)', 'text'],
                    ['GPA-5 of SSC (last 3 years)', 'text'],
                    ['Result of Junior Scholarship (last 3 years)', 'text'],
                    ['Other Information', 'long_text'],
                    ['Remarks', 'long_text'],
                ],
            ],
            [
                'name' => 'Logistics',
                'slug' => 'logistics',
                'group' => 'School',
                'columns' => array_map(fn (string $label): array => [$label, 'number'], [
                    'School Building', 'Class Rooms', 'Teachers Room', 'Office Rooms', 'Extra Rooms', 'Common Room',
                    'Science Lab', 'Computer Lab', 'Library', 'Teachers', 'Staff', 'Debating Club',
                    'English Language Club', 'Chairs', 'Tables', 'High Benches', 'Low Benches', 'Attached Benches',
                    'White Boards', 'Black Boards', 'Smart Boards', 'Projectors', 'Computers', 'Printers', 'IPS',
                    'Laptops', 'Almirahs', 'Field', 'Sports Instruments', 'Musical Instruments', 'Pond', 'Trees',
                ]),
            ],
            [
                'name' => 'Lab Equipment',
                'slug' => 'lab-equipment',
                'group' => 'School',
                'columns' => [
                    ['Science Lab Name', 'text', 'required' => true],
                    ...$this->section('General Lab Equipment', [
                        'Test Tube', 'Test Tube Holder', 'Beaker', 'Conical Flask', 'Measuring Cylinder',
                        'Funnel & Dropper', 'Glass Rod', 'Weighing Balance', 'Bunsen Burner / Spirit Lamp',
                        'Thermometer', 'Stop Watch',
                    ]),
                    ...$this->section('Chemistry Lab Equipment', [
                        'Burette', 'Pipette', 'Volumetric Flask', 'Distillation Apparatus', 'pH Meter', 'Litmus Paper',
                        'Heating Mantle', 'Hot Plate',
                    ]),
                    ...$this->section('Chemical Raw Materials', [
                        'Hydrochloric Acid (HCl)', 'Sulfuric Acid (H₂SO₄)', 'Sodium Hydroxide (NaOH)',
                        'Copper Sulfate (CuSO₄)', 'Sodium Chloride (NaCl)', 'Ethanol (Alcohol)', 'Phenolphthalein',
                        'Methyl Orange',
                    ], 'Other Raw Materials'),
                    ...$this->section('Physics Lab Equipment', [
                        'Voltmeter', 'Ammeter', 'Galvanometer', 'Power Supply', 'Rheostat', 'Vernier Caliper',
                        'Screw Gauge', 'Pendulum Setup', 'Optical Bench',
                    ], 'Others'),
                    ...$this->section('Biology Lab Equipment', [
                        'Microscope', 'Slide', 'Cover Slip', 'Dissection Kit', 'Petri Dish', 'Incubator',
                    ], 'Others'),
                    ...$this->section('Biology Lab Raw Materials', [
                        'Prepared Slides (plant / animal cells)', 'Specimens (frog, plant parts)',
                        'Stains (methylene blue, iodine solution)',
                    ], 'Others'),
                    ...$this->section('Safety Equipment', [
                        'Lab Coat', 'Safety Goggles', 'Gloves', 'Fire Extinguisher', 'First Aid Box',
                    ], 'Others'),
                    ...$this->section('Extra Needed', [
                        'Chemical Storage Cabinet', 'Lab Manual / Practical Book', 'Waste Disposal System',
                    ], 'Others'),
                    ['Remarks', 'long_text'],
                ],
            ],
            [
                'name' => 'Library',
                'slug' => 'library',
                'group' => 'School',
                'columns' => [
                    ['Name of Library', 'text', 'required' => true],
                    ['Contact Person', 'text'],
                    ['Mobile Number', 'phone'],
                    ...array_map(fn (string $label): array => [$label, 'number'], [
                        'Literature Books', 'Academic Books', 'Science & Technology', 'History & Geography',
                        'Business & Economics', 'Self Help & Motivation', 'Religion', 'Children & Young Adult',
                        'Arts & Culture', 'Travel', 'Health & Treatment', 'Law', 'Reference',
                    ]),
                ],
            ],
        ];
    }

    /**
     * Item-count columns under one section, optionally followed by a free-text "others" column.
     *
     * @param  list<string>  $items
     * @return list<array<int|string, mixed>>
     */
    private function section(string $section, array $items, ?string $othersLabel = null): array
    {
        $columns = array_map(fn (string $label): array => [$label, 'number', 'section' => $section], $items);
        if ($othersLabel !== null) {
            $columns[] = [$othersLabel, 'text', 'section' => $section];
        }

        return $columns;
    }
};
