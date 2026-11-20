<?php

use App\Models\DataList;
use App\Models\DataListRow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
    $this->asAdmin = fn () => $this->actingAs($this->admin, 'sanctum');
    /** A fresh list with the given columns, created through the API. */
    $this->makeList = function (array $columns, string $name = 'Clinics'): DataList {
        $slug = ($this->asAdmin)()->postJson('/api/data-lists', ['name' => $name, 'group' => 'Services'])->assertCreated()->json('data.slug');
        foreach ($columns as $column) {
            ($this->asAdmin)()->postJson("/api/data-lists/{$slug}/columns", $column)->assertCreated();
        }

        return DataList::where('slug', $slug)->firstOrFail();
    };
    $this->key = fn (DataList $list, string $label): string => $list->columns()->where('label', $label)->value('key');
});

it('ships the eight starter lists from the workbook', function () {
    $lists = ($this->asAdmin)()->getJson('/api/data-lists')->assertOk()->json('data');
    $byGroup = collect($lists)->groupBy('group')->map(fn ($group) => $group->pluck('name')->sort()->values()->all());

    expect($byGroup['Services'])->toBe(['Ambulances', 'Blood Banks', 'Hospitals'])
        ->and($byGroup['School'])->toBe(['Lab Equipment', 'Library', 'Logistics', 'Other School Information', 'Running Students']);

    $lab = collect($lists)->firstWhere('slug', 'lab-equipment');
    $sections = collect($lab['columns'])->pluck('section')->filter()->unique()->values()->all();
    expect($sections)->toBe([
        'General Lab Equipment', 'Chemistry Lab Equipment', 'Chemical Raw Materials', 'Physics Lab Equipment',
        'Biology Lab Equipment', 'Biology Lab Raw Materials', 'Safety Equipment', 'Extra Needed',
    ])
        ->and(collect($lab['columns'])->pluck('key')->duplicates()->all())->toBe([])
        ->and(collect($lists)->firstWhere('slug', 'hospitals')['columns'][0])->toMatchArray(['label' => 'Photo of Hospital', 'type' => 'photo'])
        ->and(collect(collect($lists)->firstWhere('slug', 'running-students')['columns'])->firstWhere('label', 'Blood Group')['options'])->toContain('AB-');
});

it('is for super admins only', function () {
    $this->getJson('/api/data-lists')->assertUnauthorized();
    $this->actingAs(User::factory()->member()->create(), 'sanctum')->getJson('/api/data-lists')->assertForbidden();
    $this->actingAs(User::factory()->member()->create(), 'sanctum')->getJson('/api/data-lists/hospitals/rows')->assertForbidden();
});

describe('lists', function () {
    it('creates lists with unique slugs and keeps the slug on rename', function () {
        $first = ($this->asAdmin)()->postJson('/api/data-lists', ['name' => 'Hospitals', 'group' => 'Health'])->assertCreated();
        expect($first->json('data.slug'))->toBe('hospitals-2');

        ($this->asAdmin)()->putJson('/api/data-lists/hospitals-2', ['name' => 'Private Clinics', 'group' => 'Health'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'hospitals-2')
            ->assertJsonPath('data.name', 'Private Clinics');
    });

    it('deletes a list with its rows and photo files', function () {
        $list = ($this->makeList)([['label' => 'Name', 'type' => 'text'], ['label' => 'Photo', 'type' => 'photo']]);
        ($this->asAdmin)()->post("/api/data-lists/{$list->slug}/rows", [
            'values' => [($this->key)($list, 'Name') => 'A', ($this->key)($list, 'Photo') => UploadedFile::fake()->image('p.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $photo = DataListRow::where('data_list_id', $list->id)->first()->values[($this->key)($list, 'Photo')];
        Storage::disk('public')->assertExists($photo);

        ($this->asAdmin)()->deleteJson("/api/data-lists/{$list->slug}")->assertNoContent();

        expect(DataList::find($list->id))->toBeNull()->and(DataListRow::count())->toBe(0);
        Storage::disk('public')->assertMissing($photo);
    });
});

describe('columns', function () {
    it('needs dropdown choices only for dropdowns', function () {
        $list = ($this->makeList)([]);

        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns", ['label' => 'Size', 'type' => 'dropdown'])
            ->assertUnprocessable()->assertJsonValidationErrors('options');
        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns", ['label' => 'Name', 'type' => 'text', 'options' => ['a']])
            ->assertUnprocessable()->assertJsonValidationErrors('options');
        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns", ['label' => 'Size', 'type' => 'dropdown', 'options' => ['S', 'S']])
            ->assertUnprocessable()->assertJsonValidationErrors('options.0');
        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns", ['label' => 'Size', 'type' => 'dropdown', 'options' => [' S ', 'M']])
            ->assertCreated()->assertJsonPath('data.columns.0.options', ['S', 'M']);
    });

    it('rejects a repeated label in the same section but allows it in another section', function () {
        $list = ($this->makeList)([['label' => 'Others', 'type' => 'text', 'section' => 'Physics']]);

        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns", ['label' => 'others', 'type' => 'text', 'section' => 'physics'])
            ->assertUnprocessable()->assertJsonValidationErrors('label');
        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns", ['label' => 'Others', 'type' => 'text', 'section' => 'Biology'])
            ->assertCreated();
    });

    it('renames a column without touching stored values and never changes its type', function () {
        $list = ($this->makeList)([['label' => 'Name', 'type' => 'text']]);
        $column = $list->columns()->first();
        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/rows", ['values' => [$column->key => 'Stored']])->assertCreated();

        ($this->asAdmin)()->putJson("/api/data-lists/{$list->slug}/columns/{$column->id}", ['label' => 'Full name', 'type' => 'number'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        ($this->asAdmin)()->putJson("/api/data-lists/{$list->slug}/columns/{$column->id}", ['label' => 'Full name', 'required' => true])
            ->assertOk()->assertJsonPath('data.columns.0.label', 'Full name')->assertJsonPath('data.columns.0.type', 'text');

        expect(($this->asAdmin)()->getJson("/api/data-lists/{$list->slug}/rows")->json("data.0.values.{$column->key}"))->toBe('Stored');
    });

    it('deletes a column with its values, photo files and search text', function () {
        $list = ($this->makeList)([['label' => 'Name', 'type' => 'text'], ['label' => 'Area', 'type' => 'text'], ['label' => 'Photo', 'type' => 'photo']]);
        [$name, $area, $photo] = [($this->key)($list, 'Name'), ($this->key)($list, 'Area'), ($this->key)($list, 'Photo')];
        ($this->asAdmin)()->post("/api/data-lists/{$list->slug}/rows", [
            'values' => [$name => 'Rahim', $area => 'Babuganj', $photo => UploadedFile::fake()->image('p.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $file = DataListRow::first()->values[$photo];

        ($this->asAdmin)()->deleteJson("/api/data-lists/{$list->slug}/columns/".$list->columns()->where('key', $area)->value('id'))->assertOk();
        ($this->asAdmin)()->deleteJson("/api/data-lists/{$list->slug}/columns/".$list->columns()->where('key', $photo)->value('id'))->assertOk();

        $row = DataListRow::first();
        expect($row->values)->toBe([$name => 'Rahim'])
            ->and($row->search_text)->toBe('rahim');
        Storage::disk('public')->assertMissing($file);
    });

    it('reorders columns from the full id list and rejects a stale list', function () {
        $list = ($this->makeList)([['label' => 'A', 'type' => 'text'], ['label' => 'B', 'type' => 'text']]);
        $ids = $list->columns()->pluck('id')->all();

        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns/reorder", ['ids' => [$ids[0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        ($this->asAdmin)()->postJson("/api/data-lists/{$list->slug}/columns/reorder", ['ids' => array_reverse($ids)])
            ->assertOk()->assertJsonPath('data.columns.0.label', 'B');
    });

    it('does not reach a column through another list', function () {
        $list = ($this->makeList)([['label' => 'A', 'type' => 'text']]);
        $other = ($this->makeList)([], 'Other');

        ($this->asAdmin)()->putJson("/api/data-lists/{$other->slug}/columns/".$list->columns()->value('id'), ['label' => 'X'])->assertNotFound();
    });
});

describe('rows', function () {
    beforeEach(function () {
        $this->list = ($this->makeList)([
            ['label' => 'Name', 'type' => 'text', 'required' => true],
            ['label' => 'Beds', 'type' => 'number'],
            ['label' => 'Email', 'type' => 'email'],
            ['label' => 'Opened', 'type' => 'date'],
            ['label' => 'Kind', 'type' => 'dropdown', 'options' => ['Public', 'Private']],
            ['label' => 'Photo', 'type' => 'photo', 'required' => true],
        ]);
        $this->k = fn (string $label): string => ($this->key)($this->list, $label);
        $this->rowsUrl = "/api/data-lists/{$this->list->slug}/rows";
    });

    it('validates each value by its column type and names the column in the message', function () {
        $response = ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [
            ($this->k)('Beds') => 'many', ($this->k)('Email') => 'nope', ($this->k)('Opened') => '21/11/2026', ($this->k)('Kind') => 'Other',
        ]])->assertUnprocessable();

        $errors = $response->json('errors');
        foreach (['Name', 'Beds', 'Email', 'Opened', 'Kind', 'Photo'] as $label) {
            expect($errors)->toHaveKey('values.'.($this->k)($label));
        }
        expect($errors['values.'.($this->k)('Name')][0])->toContain('Name');
    });

    it('stores typed values and a photo, keeps the photo on update and replaces or removes it on request', function () {
        $created = ($this->asAdmin)()->post($this->rowsUrl, ['values' => [
            ($this->k)('Name') => ' City Hospital ', ($this->k)('Beds') => '120', ($this->k)('Kind') => 'Public',
            ($this->k)('Opened') => '2001-05-01', ($this->k)('Photo') => UploadedFile::fake()->image('a.jpg'),
        ]], ['Accept' => 'application/json'])->assertCreated();
        $id = $created->json('data.id');
        $row = DataListRow::findOrFail($id);
        $first = $row->values[($this->k)('Photo')];
        expect($row->values[($this->k)('Name')])->toBe('City Hospital')
            ->and($row->values[($this->k)('Beds')])->toBe(120)
            ->and($created->json('data.values.'.($this->k)('Photo')))->toEndWith($first);

        ($this->asAdmin)()->post("{$this->rowsUrl}/{$id}", ['_method' => 'PUT', 'values' => [($this->k)('Name') => 'Renamed']], ['Accept' => 'application/json'])
            ->assertOk();
        expect(DataListRow::find($id)->values)->toMatchArray([
            ($this->k)('Name') => 'Renamed', ($this->k)('Beds') => 120, ($this->k)('Kind') => 'Public', ($this->k)('Photo') => $first,
        ]);

        ($this->asAdmin)()->post("{$this->rowsUrl}/{$id}", ['_method' => 'PUT', 'values' => [
            ($this->k)('Name') => 'Renamed', ($this->k)('Photo') => UploadedFile::fake()->image('b.jpg'),
        ]], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($first);
        $second = DataListRow::find($id)->values[($this->k)('Photo')];

        ($this->asAdmin)()->putJson("{$this->rowsUrl}/{$id}", ['values' => [($this->k)('Name') => 'Renamed'], 'remove_photos' => [($this->k)('Photo')]])
            ->assertUnprocessable()->assertJsonValidationErrors('values.'.($this->k)('Photo'));
        Storage::disk('public')->assertExists($second);
    });

    it('searches every non-photo value, case-insensitively', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        foreach ([['Rahim Clinic', 'Public'], ['Karim Hospital', 'Private']] as [$name, $kind]) {
            ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => $name, ($this->k)('Kind') => $kind]])->assertCreated();
        }
        $names = fn (string $search) => collect(($this->asAdmin)()->getJson("{$this->rowsUrl}?search={$search}")->json('data'))
            ->pluck('values.'.($this->k)('Name'))->all();

        expect($names('RAHIM'))->toBe(['Rahim Clinic'])
            ->and($names('privat'))->toBe(['Karim Hospital']);
    });

    it('adds rows at the end, moves them and deletes them with their photo', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        $ids = collect(['A', 'B', 'C'])->map(fn (string $name) => ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => $name]])->json('data.id'))->all();
        $order = fn () => collect(($this->asAdmin)()->getJson($this->rowsUrl)->json('data'))->pluck('values.'.($this->k)('Name'))->all();

        ($this->asAdmin)()->postJson("{$this->rowsUrl}/{$ids[2]}/move", ['direction' => 'up'])->assertNoContent();
        expect($order())->toBe(['A', 'C', 'B']);
        ($this->asAdmin)()->postJson("{$this->rowsUrl}/{$ids[0]}/move", ['direction' => 'up'])->assertNoContent();
        expect($order())->toBe(['A', 'C', 'B']);

        ($this->asAdmin)()->deleteJson("{$this->rowsUrl}/{$ids[1]}")->assertNoContent();
        expect($order())->toBe(['A', 'C']);
    });

    it('keeps a stored dropdown value that is no longer a choice when the row is saved again', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        $id = ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => 'A', ($this->k)('Kind') => 'Public']])->json('data.id');
        $this->list->columns()->where('key', ($this->k)('Kind'))->update(['options' => ['Private', 'Charity']]);

        ($this->asAdmin)()->putJson("{$this->rowsUrl}/{$id}", ['values' => [($this->k)('Name') => 'B', ($this->k)('Kind') => 'Public']])->assertOk();
        ($this->asAdmin)()->putJson("{$this->rowsUrl}/{$id}", ['values' => [($this->k)('Name') => 'B', ($this->k)('Kind') => 'Gone']])
            ->assertUnprocessable()->assertJsonValidationErrors('values.'.($this->k)('Kind'));
    });

    it('keeps values of columns the form did not send', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        $id = ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => 'A', ($this->k)('Beds') => 5]])->json('data.id');

        ($this->asAdmin)()->putJson("{$this->rowsUrl}/{$id}", ['values' => [($this->k)('Name') => 'B', ($this->k)('Email') => '']])->assertOk();

        expect(DataListRow::find($id)->values)->toMatchArray([($this->k)('Name') => 'B', ($this->k)('Beds') => 5])
            ->and(DataListRow::find($id)->values)->toHaveCount(2);
    });

    it('treats % and _ in the search as plain characters', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        foreach (['Ward_7', 'Ward 8'] as $name) {
            ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => $name]])->assertCreated();
        }

        expect(($this->asAdmin)()->getJson("{$this->rowsUrl}?search=_")->json('data'))->toHaveCount(1);
    });

    it('serves the last page when asked for a page past the end', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        foreach (['A', 'B', 'C'] as $name) {
            ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => $name]])->assertCreated();
        }

        $page = ($this->asAdmin)()->getJson("{$this->rowsUrl}?per_page=2&page=5")->assertOk();
        expect($page->json('meta.current_page'))->toBe(2)->and($page->json('data'))->toHaveCount(1);
    });

    it('does not reach a row through another list', function () {
        $this->list->columns()->where('key', ($this->k)('Photo'))->update(['required' => false]);
        $id = ($this->asAdmin)()->postJson($this->rowsUrl, ['values' => [($this->k)('Name') => 'A']])->json('data.id');

        ($this->asAdmin)()->deleteJson("/api/data-lists/hospitals/rows/{$id}")->assertNotFound();
    });
});
