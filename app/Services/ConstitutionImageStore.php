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

        [$width, $height] = getimagesize($file->getRealPath()) ?: [0, 0];

        return [
            'url' => Storage::disk('public')->url($path),
            'width' => (int) $width,
            'height' => (int) $height,
        ];
    }

    /**
     * Delete photos no page content refers to; returns how many were removed.
     */
    public function deleteUnreferenced(): int
    {
        $disk = Storage::disk('public');
        $content = ConstitutionPage::query()->pluck('content')->implode("\n");
        $deleted = 0;

        foreach ($disk->files(self::DIRECTORY) as $path) {
            if (! str_contains($content, $path)) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }
}
