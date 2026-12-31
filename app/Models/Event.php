<?php

namespace App\Models;

use App\Enums\EventFeeType;
use App\Enums\EventKind;
use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'events';

    /**
     * Relations always loaded: every event screen needs its fee list.
     *
     * @var list<string>
     */
    protected $with = ['fees'];

    /**
     * The event's name as printed on cards: the short card title when there is one.
     */
    public function cardHeading(): string
    {
        return filled($this->card_title) ? $this->card_title : $this->title;
    }

    /**
     * Give every new event its mandatory Member and Guest fee rows.
     */
    protected static function booted(): void
    {
        static::created(function (Event $event): void {
            if ($event->fees()->exists()) {
                return;
            }

            $event->fees()->createMany([
                ['type' => EventFeeType::Member, 'name' => 'Member', 'amount' => 0, 'sort_order' => 0],
                ['type' => EventFeeType::Guest, 'name' => 'Guest', 'amount' => 0, 'sort_order' => 1],
            ]);
            $event->unsetRelation('fees');
        });
    }

    /**
     * Get the attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'card_title',
        'description',
        'short_description',
        'location',
        'event_at',
        'registration_opens_at',
        'registration_closes_at',
        'status',
        'kind',
        'team_label',
        'photo_card_design',
        'cover_photo',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_at' => 'datetime',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'status' => EventStatus::class,
            'kind' => EventKind::class,
        ];
    }

    /**
     * Get the event's fee list (Member, Guest, then the admin's participant types) in display order.
     */
    public function fees(): HasMany
    {
        return $this->hasMany(EventFee::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Get the photos for the event (gallery when closed).
     */
    public function photos(): HasMany
    {
        return $this->hasMany(EventPhoto::class)->orderBy('sort_order');
    }

    /**
     * Get the registrations for the event.
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /**
     * Get the users (members) registered for the event.
     */
    public function registeredUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_registrations')
            ->withPivot('registered_at')
            ->withTimestamps();
    }

    /**
     * Scope to only open events.
     */
    public function scopeOpen($query)
    {
        return $query->where('status', EventStatus::Open);
    }

    /**
     * Scope to only closed events.
     */
    public function scopeClosed($query)
    {
        return $query->where('status', EventStatus::Closed);
    }

    /**
     * Scope to only upcoming events (registration not yet closed).
     * Events appear as upcoming while registration is still open.
     */
    public function scopeUpcoming($query)
    {
        return $query->where('registration_closes_at', '>=', now());
    }

    /**
     * Check if registration is currently open (within the registration window).
     */
    public function isRegistrationOpen(): bool
    {
        $now = now();

        return $this->registration_opens_at <= $now && $this->registration_closes_at >= $now;
    }

    /**
     * Get a user-facing message when registration is not open (too early or already ended).
     */
    public function registrationClosedMessage(): string
    {
        $now = now();
        if ($now < $this->registration_opens_at) {
            return 'Registration has not opened yet for this event.';
        }

        return 'Registration period has ended for this event.';
    }
}
