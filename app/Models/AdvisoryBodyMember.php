<?php

namespace App\Models;

use Database\Factories\AdvisoryBodyMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvisoryBodyMember extends Model
{
    /** @use HasFactory<AdvisoryBodyMemberFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'committee_term_id',
        'name',
        'mobile_number',
        'designation',
        'occupation',
        'photo',
        'sort_order',
    ];

    /**
     * @return BelongsTo<CommitteeTerm, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(CommitteeTerm::class, 'committee_term_id');
    }
}
