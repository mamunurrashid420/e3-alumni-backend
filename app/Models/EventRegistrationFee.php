<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One fee row a registrant used, with the name and price copied at registration time.
 */
class EventRegistrationFee extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'event_registration_id',
        'event_fee_id',
        'name',
        'amount',
        'count',
        'subtotal',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'count' => 'integer',
        ];
    }

    /**
     * Get the registration this line belongs to.
     */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'event_registration_id');
    }

    /**
     * Get the event fee row this line was priced from (null once the row is deleted).
     */
    public function eventFee(): BelongsTo
    {
        return $this->belongsTo(EventFee::class);
    }
}
