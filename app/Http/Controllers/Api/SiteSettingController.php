<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateSiteSettingsRequest;
use App\Http\Resources\Api\SiteSettingChangeResource;
use App\Models\SiteSettingChange;
use App\Services\MessageHtmlSanitizer;
use App\Services\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SiteSettingController extends Controller
{
    public function __construct(private SiteSettings $settings) {}

    /**
     * All site settings (public).
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->settings->toPublicArray(),
        ]);
    }

    /**
     * Update the sent settings (super admin only). Unsent keys are left as they are.
     */
    public function update(UpdateSiteSettingsRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $validated = Arr::dot($request->validated());
        $values = [];
        $storedFiles = [];
        $replacedFiles = [];

        foreach (SiteSettings::definitions() as $key => $definition) {
            if ($definition['kind'] === 'image') {
                $currentPath = $this->settings->get($key);

                if ($request->hasFile($key)) {
                    $file = $request->file($key);
                    $filename = str_replace('.', '_', $key).'_'.Str::random(20).'.'.$file->getClientOriginalExtension();
                    $values[$key] = $file->storeAs('site-settings', $filename, 'public');
                    $storedFiles[] = $values[$key];
                } elseif ($request->boolean(UpdateSiteSettingsRequest::removeFlagKey($key))) {
                    $values[$key] = null;
                } else {
                    continue;
                }

                if ($currentPath) {
                    $replacedFiles[] = $currentPath;
                }

                continue;
            }

            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $values[$key] = $definition['kind'] === 'html'
                ? MessageHtmlSanitizer::clean($validated[$key])
                : $validated[$key];
        }

        try {
            $changed = $this->settings->update($values, $request->user());
        } catch (Throwable $e) {
            Storage::disk('public')->delete($storedFiles);

            throw $e;
        }

        Storage::disk('public')->delete($replacedFiles);

        return response()->json([
            'data' => $this->settings->toPublicArray(),
            'changed' => $changed,
        ]);
    }

    /**
     * Recent setting changes, newest first, optionally limited to keys starting with `prefix` (super admin only).
     */
    public function changes(Request $request): AnonymousResourceCollection
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = SiteSettingChange::query()->with('user:id,name')->orderByDesc('id');

        if ($request->filled('prefix')) {
            $prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $request->input('prefix'));
            $query->where('key', 'like', $prefix.'%');
        }

        return SiteSettingChangeResource::collection($query->paginate(20));
    }
}
