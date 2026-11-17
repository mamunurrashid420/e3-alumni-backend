<?php

use App\Models\ConstitutionPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makeImportFixture(bool $withImage = true): string
{
    $dir = storage_path('framework/testing/constitution-import-'.Str::random(6));
    File::ensureDirectoryExists($dir);

    if ($withImage) {
        $image = imagecreatetruecolor(4, 4);
        imagepng($image, $dir.'/scan.png');
    }

    $json = [
        'pages' => [
            [
                'title' => 'ভূমিকা', 'slug' => 'introduction', 'content' => '',
                'children' => [[
                    'title' => 'বাণী ১', 'slug' => 'message-1',
                    'content' => '<p>প্রথম লাইন<br>দ্বিতীয় লাইন</p><p data-align="right">সভাপতি</p>',
                    'children' => [],
                ]],
            ],
            [
                'title' => 'ধারাসমূহ', 'slug' => 'articles', 'content' => '',
                'children' => [[
                    'title' => 'ধারা ১', 'slug' => 'article-1',
                    'content' => '<p data-hanging="true">১) প্রথম ধারা</p><table><thead><tr><th>নাম</th></tr></thead><tbody><tr><td>ক</td></tr></tbody></table><figure data-size="full"><img src="scan.png" alt="স্ক্যান" width="4" height="4"><figcaption>স্ক্যান</figcaption></figure>',
                    'children' => [],
                ]],
            ],
        ],
    ];
    File::put($dir.'/constitution.json', json_encode($json, JSON_UNESCAPED_UNICODE));

    return $dir;
}

afterEach(function () {
    foreach (File::directories(storage_path('framework/testing')) as $dir) {
        if (str_contains(basename($dir), 'constitution-import-')) {
            File::deleteDirectory($dir);
        }
    }
});

it('imports groups and pages in order with their formatting', function () {
    Storage::fake('public');
    $dir = makeImportFixture();

    $this->artisan('constitution:import', ['path' => $dir])->expectsOutput('Imported 4 pages.')->assertSuccessful();

    $groups = ConstitutionPage::query()->whereNull('parent_id')->orderBy('sort_order')->get();
    expect($groups->pluck('slug')->all())->toBe(['introduction', 'articles']);
    expect($groups->pluck('sort_order')->all())->toBe([1, 2]);
    $message = ConstitutionPage::where('slug', 'message-1')->first();
    expect($message->content)->toContain('প্রথম লাইন<br />দ্বিতীয় লাইন')->toContain('data-align="right"');
    expect($message->is_hidden)->toBeFalse();
    $article = ConstitutionPage::where('slug', 'article-1')->first();
    expect($article->content)->toContain('data-hanging="true"')->toContain('<table>');
    expect(Storage::disk('public')->files('constitution'))->toHaveCount(1);
    expect($article->content)->toContain(Storage::disk('public')->url(Storage::disk('public')->files('constitution')[0]));
});

it('refuses to run when pages exist', function () {
    Storage::fake('public');
    $dir = makeImportFixture();
    ConstitutionPage::factory()->create();

    $this->artisan('constitution:import', ['path' => $dir])
        ->expectsOutput('Constitution pages already exist; import only runs on an empty table.')
        ->assertFailed();

    expect(ConstitutionPage::count())->toBe(1);
    expect(Storage::disk('public')->files('constitution'))->toBeEmpty();
});

it('rolls back when an image is missing', function () {
    Storage::fake('public');
    $dir = makeImportFixture(withImage: false);

    $this->artisan('constitution:import', ['path' => $dir])->expectsOutput('Missing image: scan.png')->assertFailed();

    expect(ConstitutionPage::count())->toBe(0);
    expect(Storage::disk('public')->files('constitution'))->toBeEmpty();
});

it('rolls back when a photo cannot be written', function () {
    failPublicDiskWrites();
    $dir = makeImportFixture();

    $this->artisan('constitution:import', ['path' => $dir])->assertFailed();

    expect(ConstitutionPage::count())->toBe(0);
    expect(Storage::disk('public')->files('constitution'))->toBeEmpty();
});
