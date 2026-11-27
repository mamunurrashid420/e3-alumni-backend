<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReorderProgramsRequest;
use App\Http\Requests\Api\StoreProgramRequest;
use App\Http\Requests\Api\UpdateProgramRequest;
use App\Http\Resources\Api\ProgramResource;
use App\Models\Program;
use App\Services\MessageHtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProgramController extends Controller
{
    /**
     * Homepage program cards in order (public: visible only; a super admin also gets hidden ones).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Program::query()->orderBy('sort_order')->orderBy('id');

        if (! $request->user()?->isSuperAdmin()) {
            $query->where('is_visible', true);
        }

        return response()->json([
            'data' => ProgramResource::collection($query->get()),
        ]);
    }

    /**
     * One program for its public page (a hidden one only for a super admin).
     */
    public function show(Request $request, Program $program): JsonResponse
    {
        if (! $program->is_visible && ! $request->user()?->isSuperAdmin()) {
            abort(404);
        }

        return response()->json([
            'data' => new ProgramResource($program),
        ]);
    }

    /**
     * Store a new program at the end of the list (super admin only).
     */
    public function store(StoreProgramRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $data = $this->cleanDetails($request->safe()->except('photo'));
        $data['sort_order'] = (int) Program::query()->max('sort_order') + 1;

        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        }

        $program = Program::create($data);

        return (new ProgramResource($program->fresh()))->response()->setStatusCode(201);
    }

    /**
     * Update a program, replacing or removing its photo (super admin only).
     */
    public function update(UpdateProgramRequest $request, Program $program): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $data = $this->cleanDetails($request->safe()->except(['photo', 'remove_photo']));
        $oldPhoto = $program->photo;

        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storePhoto($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $data['photo'] = null;
        }

        $program->update($data);

        if (array_key_exists('photo', $data) && $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return response()->json([
            'data' => new ProgramResource($program->fresh()),
        ]);
    }

    /**
     * Delete a program and its photo (super admin only).
     */
    public function destroy(Request $request, Program $program): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        if ($program->photo) {
            Storage::disk('public')->delete($program->photo);
        }
        $program->delete();

        return response()->json(null, 204);
    }

    /**
     * Set the order from the position of each id in the list (super admin only).
     */
    public function reorder(ReorderProgramsRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        DB::transaction(function () use ($request): void {
            foreach ($request->validated('ids') as $index => $id) {
                Program::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'data' => ProgramResource::collection(Program::query()->orderBy('sort_order')->orderBy('id')->get()),
        ]);
    }

    /**
     * Clean the rich-text details when they were sent; empty editor content becomes null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function cleanDetails(array $data): array
    {
        if (array_key_exists('details', $data)) {
            $data['details'] = MessageHtmlSanitizer::clean($data['details']);
        }

        return $data;
    }

    private function storePhoto(UploadedFile $file): string
    {
        $filename = 'program_'.Str::random(20).'.'.$file->getClientOriginalExtension();

        return $file->storeAs('programs', $filename, 'public');
    }
}
