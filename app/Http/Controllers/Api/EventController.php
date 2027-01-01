<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventFeeType;
use App\Enums\EventRegistrationStatus;
use App\Enums\EventStatus;
use App\Exports\EventRegistrationsExport;
use App\Exports\EventsExport;
use App\Exports\EventSouvenirExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreEventGuestRegistrationRequest;
use App\Http\Requests\Api\StoreEventRegistrationRequest;
use App\Http\Requests\Api\StoreEventRequest;
use App\Http\Requests\Api\UpdateEventRequest;
use App\Http\Resources\Api\EventListResource;
use App\Http\Resources\Api\EventRegistrationResource;
use App\Http\Resources\Api\EventResource;
use App\Models\Event;
use App\Models\EventFee;
use App\Models\EventPhoto;
use App\Models\EventRegistration;
use App\Services\EventCard;
use App\Services\EventRegistrationPricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class EventController extends Controller
{
    public function __construct(private readonly EventRegistrationPricing $pricing) {}

    /**
     * Display a listing of events (public).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Event::query()->withCount('registrations');
        $this->applyListFilters($query, $request);

        $query->orderBy('event_at', 'desc');

        $events = $query->get();

        return response()->json([
            'data' => EventListResource::collection($events),
        ]);
    }

    /**
     * Display the specified event (public for non-draft; super_admin can see draft).
     */
    public function show(Request $request, Event $event): JsonResponse
    {
        if ($event->status === EventStatus::Draft) {
            if (! $request->user() || ! $request->user()->isSuperAdmin()) {
                abort(404);
            }
        }

        $event->load('photos')->loadCount('registrations');

        if ($request->user()) {
            $registration = $event->registrations()->where('user_id', $request->user()->id)->first();
            $event->setAttribute('is_registered', $registration !== null);
            if ($registration) {
                $event->setAttribute('my_registration', [
                    'status' => $registration->status->value,
                    'rejected_reason' => $registration->rejected_reason,
                    'card_token' => $registration->status === EventRegistrationStatus::Approved ? $registration->ensureCardToken() : null,
                ]);
            }
        }

        return response()->json([
            'data' => new EventResource($event),
        ]);
    }

    /**
     * Register the current user for the event (member only).
     */
    public function register(StoreEventRegistrationRequest $request, Event $event): JsonResponse
    {
        if (! $request->user()) {
            abort(401, 'Unauthenticated.');
        }

        if (! $request->user()->member_id) {
            abort(403, 'Only approved members can register for events.');
        }

        if ($event->status !== EventStatus::Open) {
            abort(422, 'Event is not open for registration.');
        }

        if (! $event->isRegistrationOpen()) {
            abort(422, $event->registrationClosedMessage());
        }

        $exists = $event->registrations()->where('user_id', $request->user()->id)->exists();
        if ($exists) {
            abort(422, 'Already registered for this event.');
        }

        $user = $request->user();
        $profile = $user->load('memberProfile')->memberProfile;
        $data = $request->validated();
        $participant = $this->pricing->participantFee($event, null, true);

        $profileBatch = match (true) {
            $profile?->ssc_year !== null => 'SSC '.$profile->ssc_year,
            $profile?->jsc_year !== null => 'JSC '.$profile->jsc_year,
            default => null,
        };
        $profileOccupation = collect([$profile?->profession, $profile?->designation])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode(', ');

        $this->storeRegistration($request, $event, $participant, [
            'user_id' => $user->id,
            'name' => $data['name'] ?? $user->name,
            'father_name' => $data['father_name'] ?? $profile?->father_name,
            'gender' => $data['gender'] ?? $profile?->gender,
            'phone' => $data['phone'] ?? $user->phone,
            'address' => $data['address'] ?? $profile?->permanent_address,
            'email' => $data['email'] ?? $user->email,
            'workplace' => $data['workplace'] ?? (filled($profile?->institute_name) ? $profile->institute_name : null),
            'ssc_jsc' => $data['ssc_jsc'] ?? $profileBatch,
            'occupation' => $data['occupation'] ?? ($profileOccupation !== '' ? Str::limit($profileOccupation, 255, '') : null),
            'team_name' => $data['team_name'] ?? null,
            'institute_name' => $data['institute_name'] ?? null,
            'team_member_count' => $data['team_member_count'] ?? null,
            'notes' => $data['notes'] ?? null,
            'guest_details' => $data['guest_details'] ?? null,
        ]);

        return response()->json(['message' => 'Registered successfully.'], 201);
    }

    /**
     * Unregister the current user from the event.
     */
    public function unregister(Request $request, Event $event): JsonResponse
    {
        if (! $request->user()) {
            abort(401, 'Unauthenticated.');
        }

        $event->registrations()->where('user_id', $request->user()->id)->get()->each->delete();

        return response()->json(null, 204);
    }

    /**
     * Register a guest for the event (public, no auth).
     */
    public function registerGuest(StoreEventGuestRegistrationRequest $request, Event $event): JsonResponse
    {
        if ($event->status !== EventStatus::Open) {
            abort(422, 'Event is not open for registration.');
        }

        if (! $event->isRegistrationOpen()) {
            abort(422, $event->registrationClosedMessage());
        }

        $data = $request->validated();
        $participant = $this->pricing->participantFee($event, (int) $data['participant_fee_id'], false);

        $this->storeRegistration($request, $event, $participant, [
            'user_id' => null,
            'name' => $data['name'],
            'father_name' => $data['father_name'] ?? null,
            'gender' => $data['gender'] ?? null,
            'phone' => $data['phone'],
            'address' => $data['address'],
            'email' => $data['email'] ?? null,
            'workplace' => $data['workplace'] ?? null,
            'ssc_jsc' => $data['ssc_jsc'] ?? null,
            'occupation' => $data['occupation'] ?? null,
            'team_name' => $data['team_name'] ?? null,
            'institute_name' => $data['institute_name'] ?? null,
            'team_member_count' => $data['team_member_count'] ?? null,
            'notes' => $data['notes'] ?? null,
            'guest_details' => $data['guest_details'] ?? null,
        ]);

        return response()->json(['message' => 'Registered successfully.'], 201);
    }

    /**
     * Store a newly created event (super_admin only).
     */
    public function store(StoreEventRequest $request): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->validated();
        $fees = array_values($request->input('fees'));
        unset($data['cover_photo'], $data['fees']);
        if ($request->hasFile('cover_photo')) {
            $file = $request->file('cover_photo');
            $filename = 'cover_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['cover_photo'] = $file->storeAs('events/covers', $filename, 'public');
        }
        $event = DB::transaction(function () use ($data, $fees): Event {
            $event = Event::create($data);
            $this->syncFees($event, $fees);

            return $event;
        });

        $event->load('fees')->loadCount('registrations');

        return (new EventResource($event))->response()->setStatusCode(201);
    }

    /**
     * Update the specified event (super_admin only).
     */
    public function update(UpdateEventRequest $request, Event $event): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $data = $request->validated();
        $fees = $request->has('fees') ? array_values($request->input('fees')) : null;
        unset($data['cover_photo'], $data['photos'], $data['fees']);

        if ($request->hasFile('cover_photo')) {
            if ($event->cover_photo) {
                Storage::disk('public')->delete($event->cover_photo);
            }
            $file = $request->file('cover_photo');
            $filename = 'cover_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $data['cover_photo'] = $file->storeAs('events/covers', $filename, 'public');
        }

        if ($request->hasFile('photos')) {
            $sortOrder = 0;
            foreach ($request->file('photos') as $photo) {
                $filename = 'photo_'.Str::random(20).'.'.$photo->getClientOriginalExtension();
                $path = $photo->storeAs('events/'.$event->id.'/gallery', $filename, 'public');
                $event->photos()->create([
                    'path' => $path,
                    'sort_order' => $sortOrder++,
                ]);
            }
        }

        DB::transaction(function () use ($event, $data, $fees): void {
            $event->update($data);
            if ($fees !== null) {
                $this->syncFees($event, $fees);
            }
        });

        $event->load(['photos', 'fees'])->loadCount('registrations');

        return response()->json([
            'data' => new EventResource($event),
        ]);
    }

    /**
     * Price and save a registration with its fee lines, team members and files. Fields that do not
     * belong to the event's form (team fields on gatherings, batch, occupation and workplace on
     * competitions) are dropped. Files are removed again when saving fails.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private function storeRegistration(StoreEventRegistrationRequest|StoreEventGuestRegistrationRequest $request, Event $event, EventFee $participant, array $attributes): void
    {
        $isCompetition = $event->kind->isCompetition();
        $needsBatch = $participant->type === EventFeeType::Member || $participant->needs_batch;

        if ($isCompetition) {
            $attributes['ssc_jsc'] = null;
            $attributes['occupation'] = null;
            $attributes['workplace'] = null;
        } else {
            $attributes['team_name'] = null;
            $attributes['institute_name'] = null;
            $attributes['team_member_count'] = null;
            if ($needsBatch && blank($attributes['ssc_jsc'])) {
                throw ValidationException::withMessages(['ssc_jsc' => 'The SSC/JSC batch is required.']);
            }
        }

        $guests = (int) $request->validated('guests', 0);
        $pricing = $this->pricing->price($event, $participant, $guests);
        $teamMembers = $isCompetition ? array_values($request->validated('team_members') ?? []) : [];

        $photoDirectory = EventRegistration::photoDirectory($event->id);
        $files = [];

        try {
            $files['payment_document_path'] = $this->storeUpload($request, 'payment_document', 'events/registrations/'.$event->id, 'payment_');
            $files['photo'] = $this->storeUpload($request, 'photo', $photoDirectory, 'participant_');
            $files['team_photo'] = $isCompetition ? $this->storeUpload($request, 'team_photo', $photoDirectory, 'team_') : null;
            $files['institute_photo'] = $isCompetition ? $this->storeUpload($request, 'institute_photo', $photoDirectory, 'institute_') : null;

            DB::transaction(function () use ($event, $participant, $pricing, $guests, $attributes, $files, $teamMembers): void {
                $registration = $event->registrations()->create($attributes + $files + [
                    'participant_type' => $participant->name,
                    'registered_at' => now(),
                    'guest_count' => $guests,
                    'participant_fee' => $pricing['own_amount'],
                    'total_fees' => $pricing['total'],
                ]);
                $registration->feeLines()->createMany($pricing['lines']);
                $registration->teamMembers()->createMany(array_map(
                    fn (array $member, int $index): array => $member + ['sort_order' => $index],
                    $teamMembers,
                    array_keys($teamMembers),
                ));
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete(array_filter($files));

            throw $e;
        }
    }

    /**
     * Store one uploaded file under a random name, or return null when it was not sent. The disk reports a
     * failed write only by returning false, so that is turned into an error here.
     *
     * @throws RuntimeException
     */
    private function storeUpload(Request $request, string $field, string $directory, string $prefix): ?string
    {
        $file = $request->file($field);

        if (! $file) {
            return null;
        }

        return $file->storeAs($directory, $prefix.Str::random(20).'.'.$file->extension(), 'public')
            ?: throw new RuntimeException("The {$field} upload could not be saved.");
    }

    /**
     * Replace the event's fee list with the submitted one: Member and Guest rows are matched by
     * type, extra rows by id (new ones created, missing ones deleted); list order becomes sort order.
     *
     * @param  list<array{id?: int|null, type: string, name?: string|null, amount: int|float|string}>  $fees
     *
     * @throws ValidationException
     */
    private function syncFees(Event $event, array $fees): void
    {
        $existing = $event->fees()->get();
        $keptExtraIds = [];

        foreach (array_values($fees) as $index => $fee) {
            $type = EventFeeType::from($fee['type']);
            $values = ['amount' => $fee['amount'], 'sort_order' => $index];

            if ($type !== EventFeeType::Extra) {
                $row = $existing->firstWhere('type', $type);
                $values['name'] = $type === EventFeeType::Member ? 'Member' : 'Guest';
                $row ? $row->update($values) : $event->fees()->create($values + ['type' => $type]);

                continue;
            }

            $values['name'] = trim((string) $fee['name']);
            $values['needs_batch'] = filter_var($fee['needs_batch'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! empty($fee['id'])) {
                $row = $existing->first(fn (EventFee $f): bool => $f->id === (int) $fee['id'] && $f->type === EventFeeType::Extra);
                if (! $row) {
                    throw ValidationException::withMessages([
                        "fees.{$index}.id" => 'This fee row does not belong to the event.',
                    ]);
                }
                $row->update($values);
                $keptExtraIds[] = $row->id;

                continue;
            }

            $keptExtraIds[] = $event->fees()->create($values + ['type' => EventFeeType::Extra])->id;
        }

        $event->fees()
            ->where('type', EventFeeType::Extra)
            ->whereNotIn('id', $keptExtraIds)
            ->delete();

        $event->unsetRelation('fees');
    }

    /**
     * Remove a photo from the event gallery (super_admin only).
     */
    public function destroyPhoto(Event $event, EventPhoto $eventPhoto): JsonResponse
    {
        if (! request()->user() || ! request()->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        if ($eventPhoto->event_id !== $event->id) {
            abort(404);
        }

        Storage::disk('public')->delete($eventPhoto->path);
        $eventPhoto->delete();

        return response()->json(null, 204);
    }

    /**
     * Remove the specified event (super_admin only).
     */
    public function destroy(Event $event): JsonResponse
    {
        if (! request()->user() || ! request()->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        if ($event->cover_photo) {
            Storage::disk('public')->delete($event->cover_photo);
        }
        foreach ($event->photos as $photo) {
            Storage::disk('public')->delete($photo->path);
        }
        $event->delete();
        if ($event->photo_card_design) {
            Storage::disk('public')->delete($event->photo_card_design);
        }
        Storage::disk('public')->deleteDirectory(EventRegistration::photoDirectory($event->id));

        return response()->json(null, 204);
    }

    /**
     * List registrations for the event (super_admin only).
     * Paginated by default. Use ?all=1 to return all (e.g. for CSV export).
     */
    public function registrations(Request $request, Event $event): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        $query = $event->registrations()->with(['user.memberProfile', 'feeLines', 'teamMembers'])->orderBy('registered_at', 'desc');
        $counts = $event->registrations()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $status = EventRegistrationStatus::tryFrom((string) $request->query('status'));
        if ($status) {
            $query->where('status', $status);
        }

        if ($request->boolean('all')) {
            $registrations = $query->get();

            return response()->json([
                'data' => EventRegistrationResource::collection($registrations),
            ]);
        }

        $registrations = $query->paginate($request->integer('per_page', 15));

        return EventRegistrationResource::collection($registrations)
            ->additional(['status_counts' => [
                'PENDING' => (int) ($counts['PENDING'] ?? 0),
                'APPROVED' => (int) ($counts['APPROVED'] ?? 0),
                'REJECTED' => (int) ($counts['REJECTED'] ?? 0),
            ]])
            ->response();
    }

    /**
     * The data for one registration's printable event card (super admin only).
     */
    public function card(Request $request, Event $event, EventRegistration $registration, EventCard $card): JsonResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Forbidden.');
        }

        if ($registration->event_id !== $event->id) {
            abort(404);
        }

        return response()->json(['data' => $card->forRegistration($registration)]);
    }

    /**
     * Download the list as an Excel file (super admin only).
     */
    public function export(Request $request): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = Event::query()->withCount('registrations')->orderBy('event_at', 'desc');
        $this->applyListFilters($query, $request);

        return Excel::download(new EventsExport($query), 'events-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Download an event's registrations as an Excel file (super admin only).
     */
    public function exportRegistrations(Request $request, Event $event): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = EventRegistration::query()->where('event_id', $event->id)->with(['user.memberProfile', 'feeLines', 'teamMembers'])->orderBy('registered_at', 'desc');

        return Excel::download(new EventRegistrationsExport($query, $event), 'event-'.$event->id.'-registrations-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Export an event's souvenir details (the client's 8 fields), oldest registration first. Rejected
     * registrations are left out: the sheet has no status column to tell them apart.
     */
    public function exportSouvenir(Request $request, Event $event): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = EventRegistration::query()
            ->where('event_id', $event->id)
            ->where('status', '!=', EventRegistrationStatus::Rejected)
            ->with('user')
            ->orderBy('registered_at')
            ->orderBy('id');

        return Excel::download(new EventSouvenirExport($query), 'event-'.$event->id.'-souvenir-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Filters shared by the list endpoint and its Excel export.
     *
     * @param  Builder<Event>  $query
     */
    private function applyListFilters(Builder $query, Request $request): void
    {
        $status = $request->query('status');
        if ($status && in_array($status, ['open', 'closed'], true)) {
            $query->where('status', $status);
        }

        if ($request->boolean('upcoming')) {
            $query->open()->upcoming();
        }
    }
}
