<?php

namespace App\Console\Commands;

use App\Models\ConstitutionPage;
use App\Services\ConstitutionHtmlSanitizer;
use App\Services\ConstitutionImageStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportConstitutionPages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'constitution:import {path : Folder containing constitution.json and the images it refers to}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'One-time import of the constitution pages from an exported JSON file into an empty constitution_pages table.';

    /**
     * Photos copied so far, removed again if the import fails.
     *
     * @var list<string>
     */
    private array $copied = [];

    /**
     * Execute the console command.
     */
    public function handle(ConstitutionImageStore $images): int
    {
        if (ConstitutionPage::query()->exists()) {
            $this->line('Constitution pages already exist; import only runs on an empty table.');

            return self::FAILURE;
        }

        $path = rtrim((string) $this->argument('path'), '/\\');
        $file = $path.DIRECTORY_SEPARATOR.'constitution.json';
        if (! is_file($file)) {
            $this->line("File not found: {$file}");

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data) || ! is_array($data['pages'] ?? null)) {
            $this->line('Invalid constitution.json: expected a "pages" array.');

            return self::FAILURE;
        }

        $count = 0;

        try {
            DB::transaction(function () use ($data, $path, $images, &$count): void {
                foreach (array_values($data['pages']) as $index => $page) {
                    $count += $this->insertPage($page, null, $index + 1, $path, $images);
                }
            });
        } catch (\Throwable $e) {
            foreach ($this->copied as $copied) {
                Storage::disk('public')->delete($copied);
            }
            $this->copied = [];
            $this->line($e->getMessage());

            return self::FAILURE;
        }

        $this->line("Imported {$count} pages.");

        return self::SUCCESS;
    }

    /**
     * Insert a page and its children; returns how many pages were created.
     *
     * @param  array<string, mixed>  $page
     */
    private function insertPage(array $page, ?int $parentId, int $position, string $path, ConstitutionImageStore $images): int
    {
        $content = $this->copyImages((string) ($page['content'] ?? ''), $path, $images);

        $model = ConstitutionPage::query()->create([
            'parent_id' => $parentId,
            'title' => $page['title'],
            'slug' => $page['slug'],
            'content' => ConstitutionHtmlSanitizer::clean($content) ?? '',
            'sort_order' => $position,
            'is_hidden' => false,
        ]);

        $count = 1;
        foreach (array_values($page['children'] ?? []) as $index => $child) {
            $count += $this->insertPage($child, $model->id, $index + 1, $path, $images);
        }

        return $count;
    }

    /**
     * Copy bare-filename images to the public disk and point their src at the copy.
     */
    private function copyImages(string $html, string $path, ConstitutionImageStore $images): string
    {
        return preg_replace_callback('/(<img\b[^>]*?\ssrc=")([^"]*)(")/i', function (array $match) use ($path, $images): string {
            $name = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($name === '' || str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, ':')) {
                return $match[0];
            }

            $source = $path.DIRECTORY_SEPARATOR.$name;
            if (! is_file($source)) {
                throw new \RuntimeException("Missing image: {$name}");
            }

            $stored = $images->storeFromPath($source);
            $this->copied[] = $stored;

            return $match[1].Storage::disk('public')->url($stored).$match[3];
        }, $html) ?? $html;
    }
}
