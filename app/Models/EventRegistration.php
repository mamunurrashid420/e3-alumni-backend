<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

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
            'participant_fee' => 'decimal:2',
            'total_fees' => 'decimal:2',
        ];
    }

    /**
     * Uploaded pictures are personal, so they go when the registration goes. (Rows removed by a database
     * cascade skip this; EventController::destroy clears those.)
     */
    protected static function booted(): void
    {
        static::deleted(function (EventRegistration $registration): void {
            Storage::disk('public')->delete(array_filter([
                $registration->photo,
                $registration->team_photo,
                $registration->institute_photo,
            ]));
        });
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
