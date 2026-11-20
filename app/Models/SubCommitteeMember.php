<?php

namespace App\Models;

use App\Enums\SubCommittee;
use Database\Factories\SubCommitteeMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubCommitteeMember extends Model
{
    /** @use HasFactory<SubCommitteeMemberFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'committee_term_id',
        'committee',
        'name',
        'photo',
        'ssc_batch',
        'village',
        'designation',
        'mobile_number',
        'duties',
        'occupation',
        'remarks',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'committee' => SubCommittee::class,
            'ssc_batch' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CommitteeTerm, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(CommitteeTerm::class, 'committee_term_id');
    }
}
