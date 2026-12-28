<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateSiteSettingsRequest;
use App\Http\Resources\Api\SiteSettingChangeResource;
use App\Models\MemberType;
use App\Models\SiteSettingChange;
use App\Services\CertificateSignatories;
use App\Services\MessageHtmlSanitizer;
use App\Services\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SiteSettingController extends Controller
{
    public function __construct(private SiteSettings $settings) {}

    /**
     * All site settings (public), with each leadership message's signature taken from today's holder of the post.
     */
    public function show(CertificateSignatories $signatories): JsonResponse
    {
        $data = $this->settings->toPublicArray();
        $today = now('Asia/Dhaka')->toDateString();

        foreach (['president' => MemberType::PRESIDENT, 'secretary_general' => MemberType::SECRETARY_GENERAL] as $role => $post) {
            $data['leadership'][$role]['signature_url'] = $signatories->signatureUrlFor(
                $post,
                $today,
                $data['leadership'][$role]['name'] ?? null,
            );
        }

        return response()->json([
            'data' => $data,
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

        // Clean the messages first (before any file is stored) and enforce the length on what is stored:
        // cleaning re-encodes some characters as entities, so it can grow past the input limit.
        $cleanHtml = [];
        foreach (SiteSettings::definitions() as $key => $definition) {
            if ($definition['kind'] !== 'html' || ! array_key_exists($key, $validated)) {
                continue;
            }

            $cleanHtml[$key] = MessageHtmlSanitizer::clean($validated[$key]);

            if ($cleanHtml[$key] !== null && mb_strlen($cleanHtml[$key]) > MessageHtmlSanitizer::MAX_LENGTH) {
                throw ValidationException::withMessages([
                    $key => 'This message is too long once its formatting is cleaned up. Please shorten it.',
                ]);
            }
        }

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

            $values[$key] = $definition['kind'] === 'html' ? $cleanHtml[$key] : $validated[$key];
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
