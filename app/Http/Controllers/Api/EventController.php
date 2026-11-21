<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventFeeType;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
            $event->setAttribute('is_registered', $event->registrations()
                ->where('user_id', $request->user()->id)
                ->exists());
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
        $pricing = $this->pricing->price($event, (array) $request->input('counts', []), true);

        $profileBatch = match (true) {
            $profile?->ssc_year !== null => 'SSC '.$profile->ssc_year,
            $profile?->jsc_year !== null => 'JSC '.$profile->jsc_year,
            default => null,
        };
        $profileOccupation = collect([$profile?->profession, $profile?->designation])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode(', ');

        $this->storeRegistration($request, $event, $pricing, [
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

        $event->registrations()->where('user_id', $request->user()->id)->delete();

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
        $pricing = $this->pricing->price($event, (array) $request->input('counts', []), false);

        $this->storeRegistration($request, $event, $pricing, [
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
     * Save a priced registration with its fee lines and optional payment document. Fields that do
     * not belong to the event's form (team fields on gatherings, batch, occupation and workplace on
     * competitions) are dropped; gatherings must end up with an SSC/JSC batch.
     *
     * @param  array{lines: list<array<string, mixed>>, total: string, own_amount: string, people: int}  $pricing
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private function storeRegistration(Request $request, Event $event, array $pricing, array $attributes): void
    {
        if ($event->kind->isCompetition()) {
            $attributes['ssc_jsc'] = null;
            $attributes['occupation'] = null;
            $attributes['workplace'] = null;
        } else {
            $attributes['team_name'] = null;
            $attributes['team_member_count'] = null;
            if (blank($attributes['ssc_jsc'])) {
                throw ValidationException::withMessages(['ssc_jsc' => 'The SSC/JSC batch is required.']);
            }
        }

        $paymentPath = null;
        if ($request->hasFile('payment_document')) {
            $file = $request->file('payment_document');
            $filename = 'payment_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $paymentPath = $file->storeAs('events/registrations/'.$event->id, $filename, 'public');
        }

        DB::transaction(function () use ($event, $pricing, $attributes, $paymentPath): void {
            $registration = $event->registrations()->create($attributes + [
                'registered_at' => now(),
                'guest_count' => max(0, $pricing['people'] - 1),
                'participant_fee' => $pricing['own_amount'],
                'total_fees' => $pricing['total'],
                'payment_document_path' => $paymentPath,
            ]);
            $registration->feeLines()->createMany($pricing['lines']);
        });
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

        $query = $event->registrations()->with(['user', 'feeLines'])->orderBy('registered_at', 'desc');

        if ($request->boolean('all')) {
            $registrations = $query->get();

            return response()->json([
                'data' => EventRegistrationResource::collection($registrations),
            ]);
        }

        $registrations = $query->paginate($request->integer('per_page', 15));

        return EventRegistrationResource::collection($registrations)->response();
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

        $query = EventRegistration::query()->where('event_id', $event->id)->with(['user', 'feeLines'])->orderBy('registered_at', 'desc');

        return Excel::download(new EventRegistrationsExport($query, $event), 'event-'.$event->id.'-registrations-'.now()->format('Y-m-d').'.xlsx');
    }

    /**
     * Export an event's souvenir details (the client's 8 fields), oldest registration first.
     */
    public function exportSouvenir(Request $request, Event $event): BinaryFileResponse
    {
        if (! $request->user() || ! $request->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $query = EventRegistration::query()->where('event_id', $event->id)->with('user')->orderBy('registered_at')->orderBy('id');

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
