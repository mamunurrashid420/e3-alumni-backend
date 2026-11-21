<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'team_member_count',
        'registered_at',
        'notes',
        'guest_count',
        'guest_details',
        'participant_fee',
        'total_fees',
        'payment_document_path',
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
     * Get the user for the registration.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
