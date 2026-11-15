<?php

namespace App\Models;

use Database\Factories\ExecutiveCommitteeMemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person holding a post in a committee term. Either linked to a member account (details read from the
 * account, a filled typed value overrides it) or typed by hand.
 *
 * @property Carbon $served_from
 * @property Carbon $served_to
 */
class ExecutiveCommitteeMember extends Model
{
    /** @use HasFactory<ExecutiveCommitteeMemberFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'committee_term_id',
        'user_id',
        'member_type_id',
        'name',
        'profession',
        'institute',
        'photo',
        'served_from',
        'served_to',
        'show_in_archive',
        'signature',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'served_from' => 'date',
            'served_to' => 'date',
            'show_in_archive' => 'boolean',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MemberType, $this>
     */
    public function memberType(): BelongsTo
    {
        return $this->belongsTo(MemberType::class);
    }

    public function displayName(): ?string
    {
        return $this->name ?? $this->user?->name;
    }

    public function displayProfession(): ?string
    {
        return $this->profession ?? $this->user?->memberProfile?->profession;
    }

    public function displayInstitute(): ?string
    {
        return $this->institute ?? $this->user?->memberProfile?->institute_name;
    }

    public function displayPhotoPath(): ?string
    {
        return $this->photo ?? $this->user?->memberProfile?->photo;
    }

    /**
     * Entries in office on the given date.
     *
     * @param  Builder<ExecutiveCommitteeMember>  $query
     */
    public function scopeServingOn(Builder $query, string $date): void
    {
        $query->whereDate('served_from', '<=', $date)->whereDate('served_to', '>=', $date);
    }

    /**
     * Entries shown on a term's archive page: everyone who served to the end of the term, plus replaced people
     * whose "show in archive" switch is on.
     *
     * @param  Builder<ExecutiveCommitteeMember>  $query
     */
    public function scopeShownInArchive(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where('show_in_archive', true)
                ->orWhereExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('committee_terms')
                        ->whereColumn('committee_terms.id', 'executive_committee_members.committee_term_id')
                        ->whereColumn('executive_committee_members.served_to', '>=', 'committee_terms.ends_on');
                });
        });
    }

    /**
     * @param  Builder<ExecutiveCommitteeMember>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The sort order that places a new entry after the last one in the term.
     */
    public static function nextSortOrder(int $termId): int
    {
        $max = static::query()->where('committee_term_id', $termId)->max('sort_order');

        return $max === null ? 0 : ((int) $max) + 1;
    }
}
