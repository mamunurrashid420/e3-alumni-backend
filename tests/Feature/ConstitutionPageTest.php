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
