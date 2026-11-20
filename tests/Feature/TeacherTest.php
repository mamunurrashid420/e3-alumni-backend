<?php

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
    $this->asAdmin = fn () => $this->actingAs($this->admin, 'sanctum');
});

describe('public page', function () {
    it('splits current staff from former and deceased teachers, in sort order', function () {
        Teacher::factory()->create(['name' => 'B', 'sort_order' => 2]);
        Teacher::factory()->create(['name' => 'A', 'sort_order' => 1]);
        Teacher::factory()->create(['name' => 'Retired', 'is_current' => false, 'sort_order' => 3]);
        Teacher::factory()->create(['name' => 'Late', 'is_deceased' => true, 'sort_order' => 0]);

        $response = $this->getJson('/api/about/teachers')->assertOk();

        expect(array_column($response->json('current'), 'name'))->toBe(['A', 'B'])
            ->and(array_column($response->json('former'), 'name'))->toBe(['Late', 'Retired'])
            ->and($response->json('former.0.is_deceased'))->toBeTrue();
    });

    it('never shows private fields to the public, members or even super admins', function () {
        Teacher::factory()->create([
            'father_name' => 'F', 'mother_name' => 'M', 'present_address' => 'Addr', 'permanent_address' => 'Perm',
            'email' => 't@example.com', 'mobile_number' => '01700000000', 'health_condition' => 'Ill',
            'remarks' => 'secret', 'blood_group' => 'O+', 't_shirt_size' => 'XL', 'membership_status' => 'G-1',
            'gender' => 'MALE',
        ]);
        $allowed = ['id', 'name', 'name_bangla', 'photo', 'post', 'class_teacher_of', 'department', 'highest_educational_degree', 'is_deceased'];

        foreach ([null, User::factory()->member()->create(), $this->admin] as $viewer) {
            $request = $viewer ? $this->actingAs($viewer, 'sanctum') : $this;
            $keys = array_keys($request->getJson('/api/about/teachers')->assertOk()->json('current.0'));
            sort($keys);
            $expected = $allowed;
            sort($expected);
            expect($keys)->toBe($expected);
        }
    });
});

describe('admin list', function () {
    it('is super admin only', function () {
        $this->getJson('/api/teachers')->assertUnauthorized();
        $this->actingAs(User::factory()->member()->create(), 'sanctum')->getJson('/api/teachers')->assertForbidden();
        ($this->asAdmin)()->getJson('/api/teachers')->assertOk();
    });

    it('returns every field, filters by status and alive, and searches', function () {
        Teacher::factory()->create(['name' => 'Serving', 'name_bangla' => 'সেবক', 'department' => 'Science', 'mobile_number' => '01700000000', 'remarks' => 'note']);
        Teacher::factory()->create(['name' => 'Retired', 'is_current' => false, 'mobile_number' => '01911111111', 'department' => 'Arts']);
        Teacher::factory()->create(['name' => 'Late', 'is_deceased' => true, 'mobile_number' => '01800000000', 'department' => null]);
        $names = fn (string $query) => array_column(($this->asAdmin)()->getJson('/api/teachers'.$query)->assertOk()->json('data'), 'name');

        expect(collect(($this->asAdmin)()->getJson('/api/teachers')->json('data'))->firstWhere('name', 'Serving')['remarks'])->toBe('note')
            ->and($names('?status=current'))->toBe(['Serving'])
            ->and($names('?status=former'))->toEqualCanonicalizing(['Retired', 'Late'])
            ->and($names('?alive=deceased'))->toBe(['Late'])
            ->and($names('?alive=alive'))->toEqualCanonicalizing(['Serving', 'Retired'])
            ->and($names('?search=সেবক'))->toBe(['Serving'])
            ->and($names('?search=scien'))->toBe(['Serving'])
            ->and($names('?search=01911'))->toBe(['Retired']);
    });
});

it('treats % and _ in the teacher search as plain characters', function () {
    Teacher::factory()->create(['name' => 'A_B', 'department' => null, 'mobile_number' => null]);
    Teacher::factory()->create(['name' => 'AxB', 'department' => null, 'mobile_number' => null]);

    expect(array_column(($this->asAdmin)()->getJson('/api/teachers?search=_')->json('data'), 'name'))->toBe(['A_B']);
});

describe('admin changes', function () {
    it('adds a teacher with a photo at the end of the list', function () {
        Teacher::factory()->create(['sort_order' => 7]);

        $response = ($this->asAdmin)()->post('/api/teachers', [
            'name' => 'New Teacher',
            'post' => 'Assistant Teacher',
            'blood_group' => 'A+',
            'gender' => 'FEMALE',
            'is_current' => '1',
            'is_deceased' => '0',
            'photo' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $teacher = Teacher::findOrFail($response->json('data.id'));
        expect($teacher->sort_order)->toBe(8)
            ->and($teacher->blood_group->value)->toBe('A+')
            ->and($teacher->photo)->toStartWith('teachers/');
        Storage::disk('public')->assertExists($teacher->photo);
    });

    it('forbids members from adding teachers', function () {
        $this->actingAs(User::factory()->member()->create(), 'sanctum')
            ->postJson('/api/teachers', ['name' => 'X'])
            ->assertForbidden();
    });

    it('validates enums and email', function () {
        ($this->asAdmin)()->postJson('/api/teachers', ['name' => 'X', 'blood_group' => 'Z+', 'gender' => 'nope', 'email' => 'bad'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['blood_group', 'gender', 'email']);
    });

    it('updates a teacher, marks them deceased and replaces the photo', function () {
        Storage::disk('public')->put('teachers/old.jpg', 'img');
        $teacher = Teacher::factory()->create(['photo' => 'teachers/old.jpg']);

        ($this->asAdmin)()->post("/api/teachers/{$teacher->id}", [
            '_method' => 'PUT',
            'name' => 'Renamed',
            'is_deceased' => '1',
            'photo' => UploadedFile::fake()->image('new.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.is_deceased', true);

        $teacher->refresh();
        expect($teacher->name)->toBe('Renamed')->and($teacher->is_deceased)->toBeTrue();
        Storage::disk('public')->assertMissing('teachers/old.jpg');
        Storage::disk('public')->assertExists($teacher->photo);
    });

    it('deletes a teacher and the photo', function () {
        Storage::disk('public')->put('teachers/gone.jpg', 'img');
        $teacher = Teacher::factory()->create(['photo' => 'teachers/gone.jpg']);

        ($this->asAdmin)()->deleteJson("/api/teachers/{$teacher->id}")->assertNoContent();

        expect(Teacher::find($teacher->id))->toBeNull();
        Storage::disk('public')->assertMissing('teachers/gone.jpg');
    });

    it('reorders every teacher and rejects a stale list', function () {
        $ids = collect([1, 2, 3])->map(fn (int $order) => Teacher::factory()->create(['sort_order' => $order])->id)->all();
        $reversed = array_reverse($ids);

        ($this->asAdmin)()->postJson('/api/teachers/reorder', ['ids' => [$ids[0], $ids[1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        $response = ($this->asAdmin)()->postJson('/api/teachers/reorder', ['ids' => $reversed])->assertOk();

        expect(array_column($response->json('data'), 'id'))->toBe($reversed);
    });
});
