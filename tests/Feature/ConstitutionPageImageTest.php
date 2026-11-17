<?php

use App\Models\ConstitutionPage;
use App\Models\User;
use App\Services\ConstitutionImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('uploads a photo and returns its url and size', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();

    $res = $this->actingAs($admin, 'sanctum')->post('/api/constitution-pages/images',
        ['image' => UploadedFile::fake()->image('a.png', 40, 30)], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.width', 40)->assertJsonPath('data.height', 30);

    expect($res->json('data.url'))->toContain('/constitution/');
    expect(Storage::disk('public')->files('constitution'))->toHaveCount(1);
    expect(basename($res->json('data.url')))->toMatch('/^[A-Za-z0-9]{32}\.png$/');
});

it('rejects non-images and files over 5 MB', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->post('/api/constitution-pages/images',
        ['image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('image');

    $this->actingAs($admin, 'sanctum')->post('/api/constitution-pages/images',
        ['image' => UploadedFile::fake()->image('big.png')->size(6000)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('image');

    expect(Storage::disk('public')->files('constitution'))->toBeEmpty();
});

it('removes photos of deleted subpages but keeps shared ones', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();
    $disk = Storage::disk('public');
    $disk->put('constitution/only.webp', 'x');
    $disk->put('constitution/shared.webp', 'x');
    $fig = fn (string $f) => '<figure data-size="full"><img src="'.$disk->url("constitution/{$f}").'"></figure>';

    $parent = ConstitutionPage::factory()->create();
    ConstitutionPage::factory()->childOf($parent)->create(['content' => $fig('only.webp').$fig('shared.webp')]);
    ConstitutionPage::factory()->create(['content' => $fig('shared.webp')]);

    $this->actingAs($admin, 'sanctum')->deleteJson("/api/constitution-pages/{$parent->id}")->assertNoContent();

    $disk->assertMissing('constitution/only.webp');
    $disk->assertExists('constitution/shared.webp');
});

it('removes a photo taken out of a page on update', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();
    $disk = Storage::disk('public');
    $disk->put('constitution/gone.jpg', 'x');
    $page = ConstitutionPage::factory()->create([
        'content' => '<figure data-size="full"><img src="'.$disk->url('constitution/gone.jpg').'"></figure>',
    ]);

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['content' => '<p>লেখা</p>'])
        ->assertOk();

    $disk->assertMissing('constitution/gone.jpg');
});

it('keeps a fresh upload that no page uses yet when another page is saved', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();
    $res = $this->actingAs($admin, 'sanctum')->post('/api/constitution-pages/images',
        ['image' => UploadedFile::fake()->image('a.png', 40, 30)], ['Accept' => 'application/json']);
    $path = 'constitution/'.basename($res->json('data.url'));
    $other = ConstitutionPage::factory()->create();

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$other->id}", ['title' => 'নতুন'])->assertOk();

    Storage::disk('public')->assertExists($path);
});

it('sweeps unreferenced uploads older than a day', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();
    $disk = Storage::disk('public');
    $disk->put('constitution/old.png', 'x');
    $disk->put('constitution/new.png', 'x');
    touch($disk->path('constitution/old.png'), time() - 2 * 86400);
    $page = ConstitutionPage::factory()->create();

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['title' => 'নতুন'])->assertOk();

    $disk->assertMissing('constitution/old.png');
    $disk->assertExists('constitution/new.png');
});

it('keeps a stale photo that a page still uses', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();
    $disk = Storage::disk('public');
    $disk->put('constitution/used.png', 'x');
    touch($disk->path('constitution/used.png'), time() - 2 * 86400);
    ConstitutionPage::factory()->create([
        'content' => '<figure data-size="full"><img src="'.$disk->url('constitution/used.png').'"></figure>',
    ]);
    $page = ConstitutionPage::factory()->create();

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['title' => 'নতুন'])->assertOk();

    $disk->assertExists('constitution/used.png');
});

it('still saves the page when photo cleanup fails', function () {
    Storage::fake('public');
    $admin = User::factory()->superAdmin()->create();
    $page = ConstitutionPage::factory()->create();
    $store = Mockery::mock(ConstitutionImageStore::class)->makePartial();
    $store->shouldReceive('deleteStaleUnreferenced')->andThrow(new RuntimeException('disk down'));
    app()->instance(ConstitutionImageStore::class, $store);

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['title' => 'নতুন'])
        ->assertOk();

    expect($page->fresh()->title)->toBe('নতুন');
});

it('keeps a photo when its page is saved after the app url changed', function () {
    Storage::fake('public', ['url' => 'https://new.example/storage']);
    $admin = User::factory()->superAdmin()->create();
    $disk = Storage::disk('public');
    $disk->put('constitution/kept.png', 'x');
    $oldContent = '<figure data-size="full"><img src="http://old.example/storage/constitution/kept.png"></figure>';
    $page = ConstitutionPage::factory()->create(['content' => $oldContent]);

    $this->actingAs($admin, 'sanctum')->putJson("/api/constitution-pages/{$page->id}", ['content' => $oldContent])
        ->assertOk()
        ->assertJsonPath('data.content', '<figure data-size="full"><img src="https://new.example/storage/constitution/kept.png" /></figure>');

    $disk->assertExists('constitution/kept.png');
    expect($page->fresh()->content)->toContain('https://new.example/storage/constitution/kept.png');
});

it('serves photos stored under an old app url at the current one', function () {
    Storage::fake('public', ['url' => 'https://new.example/storage']);
    ConstitutionPage::factory()->create([
        'content' => '<figure data-size="full"><img src="http://old.example/storage/constitution/kept.png" /></figure>',
        'is_hidden' => false,
    ]);

    $this->getJson('/api/constitution-pages')
        ->assertOk()
        ->assertJsonPath('data.0.content', '<figure data-size="full"><img src="https://new.example/storage/constitution/kept.png" /></figure>');
});

it('fails the upload when the photo cannot be written', function () {
    failPublicDiskWrites();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'sanctum')->post('/api/constitution-pages/images',
        ['image' => UploadedFile::fake()->image('a.png', 40, 30)], ['Accept' => 'application/json'])
        ->assertServerError();

    expect(Storage::disk('public')->files('constitution'))->toBeEmpty();
});
