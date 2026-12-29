<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person in a competition team besides the leader, who is the registrant.
 */
class EventTeamMember extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'event_registration_id',
        'name',
        'phone',
        'father_name',
        'email',
        'sort_order',
    ];

    /**
     * Get the registration this person belongs to.
     */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'event_registration_id');
    }
}
