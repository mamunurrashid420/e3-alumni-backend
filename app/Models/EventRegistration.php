<?php

namespace App\Models;

use App\Enums\EventRegistrationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventRegistration extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'event_id',
        'user_id',
        'participant_type',
        'name',
        'father_name',
        'gender',
        'phone',
        'address',
        'email',
        'workplace',
        'ssc_jsc',
        'occupation',
        'team_name',
        'institute_name',
        'team_member_count',
        'registered_at',
        'notes',
        'guest_count',
        'guest_details',
        'participant_fee',
        'total_fees',
        'payment_document_path',
        'photo',
        'team_photo',
        'institute_photo',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejected_reason',
    ];

    /**
     * The model's default values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'PENDING',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'status' => EventRegistrationStatus::class,
            'reviewed_at' => 'datetime',
            'approval_sms_sent_at' => 'datetime',
            'approval_email_sent_at' => 'datetime',
            'participant_fee' => 'decimal:2',
            'total_fees' => 'decimal:2',
        ];
    }

    /**
     * Uploaded pictures are personal, so they go when the registration goes. (Rows removed by a database
     * cascade skip this; EventController::destroy and UserController::destroy clear those.)
     */
    protected static function booted(): void
    {
        static::deleted(fn (EventRegistration $registration) => $registration->deletePictures());
    }

    /**
     * Remove this registration's uploaded pictures from the public disk.
     */
    public function deletePictures(): void
    {
        Storage::disk('public')->delete(array_filter([
            $this->photo,
            $this->team_photo,
            $this->institute_photo,
        ]));
    }

    /**
     * The unguessable code in this registrant's card links, created on first use and then kept. Short, so both
     * links fit in one SMS. Written only while the column is still empty, so two requests at once agree on one
     * code and a link already sent never stops working.
     */
    public function ensureCardToken(): string
    {
        if ($this->card_token === null) {
            static::query()->whereKey($this->id)->whereNull('card_token')->update(['card_token' => Str::random(12)]);
            $this->card_token = static::query()->whereKey($this->id)->value('card_token');
            $this->syncOriginalAttribute('card_token');
        }

        return $this->card_token;
    }

    /**
     * Where an event's registration pictures are kept on the public disk.
     */
    public static function photoDirectory(int $eventId): string
    {
        return "events/registrations/{$eventId}/photos";
    }

    /**
     * The participant's picture: the one sent with the registration, otherwise the member's profile photo.
     */
    public function photoPath(): ?string
    {
        return $this->photo ?? $this->user?->memberProfile?->photo;
    }

    /**
     * What the person registered as. Registrations from before participant types were Member or Guest.
     */
    public function participantTypeName(): string
    {
        return $this->participant_type ?? ($this->user_id !== null ? 'Member' : 'Guest');
    }

    /**
     * Get the event for the registration.
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Get the fee lines (price snapshot) of the registration.
     */
    public function feeLines(): HasMany
    {
        return $this->hasMany(EventRegistrationFee::class)->orderBy('id');
    }

    /**
     * Get the people in the team besides the leader (the registrant).
     */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(EventTeamMember::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Get the user for the registration.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
