<?php

namespace App\Models;

use App\Enums\EventFeeType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventFee extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'event_id',
        'type',
        'name',
        'amount',
        'needs_batch',
        'sort_order',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EventFeeType::class,
            'amount' => 'decimal:2',
            'needs_batch' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Get the event this fee row belongs to.
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
