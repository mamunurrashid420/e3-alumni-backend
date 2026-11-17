<?php

use App\Models\ConstitutionPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists visible pages as an ordered tree', function () {
    $b = ConstitutionPage::factory()->create(['slug' => 'b', 'sort_order' => 2]);
    $a = ConstitutionPage::factory()->create(['slug' => 'a', 'sort_order' => 1]);
    ConstitutionPage::factory()->childOf($a)->create(['slug' => 'a2', 'sort_order' => 2]);
    ConstitutionPage::factory()->childOf($a)->create(['slug' => 'a1', 'sort_order' => 1]);

    $this->getJson('/api/constitution-pages')->assertOk()
        ->assertJsonPath('data.0.slug', 'a')
        ->assertJsonPath('data.0.children.0.slug', 'a1')
        ->assertJsonPath('data.0.children.1.slug', 'a2')
        ->assertJsonPath('data.1.slug', 'b')
        ->assertJsonStructure(['data' => [['id', 'parent_id', 'title', 'slug', 'content', 'sort_order', 'is_hidden', 'children']]]);
});

it('hides hidden pages and the subpages of hidden pages from the public', function () {
    $hiddenParent = ConstitutionPage::factory()->hidden()->create(['slug' => 'secret']);
    ConstitutionPage::factory()->childOf($hiddenParent)->create();
    $visible = ConstitutionPage::factory()->create(['slug' => 'open']);
    ConstitutionPage::factory()->childOf($visible)->hidden()->create();

    $this->getJson('/api/constitution-pages')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'open')
        ->assertJsonCount(0, 'data.0.children');
});

it('shows hidden pages to a super admin', function () {
    ConstitutionPage::factory()->hidden()->create();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->getJson('/api/constitution-pages')->assertJsonCount(1, 'data');
});

it('creates pages and subpages at the end of their level', function () {
    $admin = User::factory()->superAdmin()->create();
    $parent = ConstitutionPage::factory()->create(['sort_order' => 1]);

    $this->actingAs($admin, 'sanctum')->postJson('/api/constitution-pages', [
        'title' => 'অনুচ্ছেদ ১', 'slug' => 'article-1', 'parent_id' => $parent->id,
        'content' => '<p onclick="x()">লেখা</p>',
    ])->assertCreated()
        ->assertJsonPath('data.parent_id', $parent->id)
        ->assertJsonPath('data.sort_order', 1)
        ->assertJsonPath('data.content', '<p>লেখা</p>')
        ->assertJsonPath('data.is_hidden', false);
});

it('rejects bad slugs', function (string $slug) {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin, 'sanctum')->postJson('/api/constitution-pages', ['title' => 'x', 'slug' => $slug])
        ->assertUnprocessable()->assertJsonValidationErrors('slug');
})->with(['অনুচ্ছেদ', 'Article-1', 'article 1', 'article-', '-a', 'a--b']);

it('requires slugs to be unique among siblings only', function () {
    $admin = User::factory()->superAdmin()->create();
    $a = ConstitutionPage::factory()->create(['slug' => 'intro']);
    $b = ConstitutionPage::factory()->create(['slug' => 'other']);
    ConstitutionPage::factory()->childOf($a)->create(['slug' => 'one']);

    $this->actingAs($admin, 'sanctum')->postJson('/api/constitution-pages', ['title' => 'x', 'slug' => 'intro'])
        ->assertJsonValidationErrors('slug');
    $this->actingAs($admin, 'sanctum')->postJson('/api/constitution-pages', ['title' => 'x', 'slug' => 'one', 'parent_id' => $a->id])
        ->assertJsonValidationErrors('slug');
    $this->actingAs($admin, 'sanctum')->postJson('/api/constitution-pages', ['title' => 'x', 'slug' => 'one', 'parent_id' => $b->id])
        ->assertCreated();
});

it('allows only two levels', function () {
    $admin = User::factory()->superAdmin()->create();
    $top = ConstitutionPage::factory()->create();
    $child = ConstitutionPage::factory()->childOf($top)->create();
    $other = ConstitutionPage::factory()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/constitution-pages', ['title' => 'x', 'slug' => 'x', 'parent_id' => $child->id])
        ->assertJsonValidationErrors('parent_id');
    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$top->id}", ['parent_id' => $other->id])
        ->assertJsonValidationErrors('parent_id');
    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$other->id}", ['parent_id' => $other->id])
        ->assertJsonValidationErrors('parent_id');
});

it('updates a page and keeps its own slug valid', function () {
    $admin = User::factory()->superAdmin()->create();
    $page = ConstitutionPage::factory()->create(['slug' => 'intro', 'sort_order' => 4]);

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['slug' => 'intro', 'title' => 'New', 'is_hidden' => true])
        ->assertOk()
        ->assertJsonPath('data.title', 'New')
        ->assertJsonPath('data.is_hidden', true)
        ->assertJsonPath('data.sort_order', 4);
});

it('moves a page to the end of its new parent', function () {
    $admin = User::factory()->superAdmin()->create();
    $parent = ConstitutionPage::factory()->create();
    ConstitutionPage::factory()->childOf($parent)->create(['sort_order' => 1]);
    ConstitutionPage::factory()->childOf($parent)->create(['sort_order' => 2]);
    $page = ConstitutionPage::factory()->create();

    $this->actingAs($admin, 'sanctum')->postJson("/api/constitution-pages/{$page->id}", ['parent_id' => $parent->id])
        ->assertOk()
        ->assertJsonPath('data.parent_id', $parent->id)
        ->assertJsonPath('data.sort_order', 3);
});

it('deletes a page with its subpages', function () {
    $admin = User::factory()->superAdmin()->create();
    $top = ConstitutionPage::factory()->create();
    ConstitutionPage::factory()->childOf($top)->count(2)->create();

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/constitution-pages/{$top->id}")->assertNoContent();
    expect(ConstitutionPage::count())->toBe(0);
});

it('forbids members from writing pages', function () {
    $member = User::factory()->create();
    $page = ConstitutionPage::factory()->create();

    $this->actingAs($member, 'sanctum')->postJson('/api/constitution-pages', ['title' => 'x', 'slug' => 'x'])->assertForbidden();
    $this->actingAs($member, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['title' => 'y'])->assertForbidden();
    $this->actingAs($member, 'sanctum')->deleteJson("/api/constitution-pages/{$page->id}")->assertForbidden();
});
