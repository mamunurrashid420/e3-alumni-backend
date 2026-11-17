<?php

namespace App\Services;

use App\Models\ConstitutionPage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ConstitutionImageStore
{
    private const DIRECTORY = 'constitution';

    /**
     * Save an uploaded photo under a random name the sanitizer accepts.
     *
     * @return array{url: string, width: int, height: int}
     *
     * @throws \RuntimeException when the disk does not write the file (the public disk reports failures instead of throwing).
     */
    public function store(UploadedFile $file): array
    {
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $path = Storage::disk('public')->putFileAs(
            self::DIRECTORY,
            $file,
            Str::random(32).'.'.$extension,
        );

        if ($path === false) {
            throw new \RuntimeException('Could not save the photo.');
        }

        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];

        return [
            'url' => Storage::disk('public')->url($path),
            'width' => (int) $width,
            'height' => (int) $height,
        ];
    }

    /**
     * Copy a local image file onto the public disk under a random name the sanitizer accepts.
     *
     * @return string The disk path, e.g. `constitution/<name>.png`.
     *
     * @throws \RuntimeException when the disk does not write the file.
     */
    public function storeFromPath(string $absolutePath): string
    {
        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $path = self::DIRECTORY.'/'.Str::random(32).'.'.$extension;

        $stream = fopen($absolutePath, 'rb');
        try {
            if (! Storage::disk('public')->put($path, $stream)) {
                throw new \RuntimeException("Could not save the photo: {$path}");
            }
        } finally {
            fclose($stream);
        }

        return $path;
    }

    /**
     * The `constitution/<name>` paths of photos used in a content string.
     *
     * @return list<string>
     */
    public function pathsIn(?string $html): array
    {
        preg_match_all('#constitution/[A-Za-z0-9]+\.(?:jpe?g|png|webp)#', (string) $html, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * Delete the given photos unless some page still refers to them; returns how many were removed.
     *
     * @param  list<string>  $paths
     */
    public function deleteIfUnreferenced(array $paths): int
    {
        $disk = Storage::disk('public');
        $content = ConstitutionPage::query()->pluck('content')->implode('
');
        $deleted = 0;

        foreach (array_unique($paths) as $path) {
            if (! str_contains($content, $path) && $disk->exists($path)) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Delete unreferenced photos untouched for longer than the threshold (abandoned uploads).
     */
    public function deleteStaleUnreferenced(int $olderThanSeconds = 86400): int
    {
        $disk = Storage::disk('public');
        $cutoff = time() - $olderThanSeconds;
        $stale = array_filter(
            $disk->files(self::DIRECTORY),
            function (string $path) use ($disk, $cutoff): bool {
                try {
                    return $disk->lastModified($path) < $cutoff;
                } catch (\Throwable) {
                    return false;
                }
            },
        );

        return $this->deleteIfUnreferenced(array_values($stale));
    }
}
