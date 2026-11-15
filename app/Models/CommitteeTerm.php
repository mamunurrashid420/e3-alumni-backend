<?php

namespace App\Models;

use Database\Factories\CommitteeTermFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One executive committee / advisory body term (e.g. "2026–2029").
 *
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 */
class CommitteeTerm extends Model
{
    /** @use HasFactory<CommitteeTermFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'label',
        'starts_on',
        'ends_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * @return HasMany<ExecutiveCommitteeMember, $this>
     */
    public function executiveMembers(): HasMany
    {
        return $this->hasMany(ExecutiveCommitteeMember::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<AdvisoryBodyMember, $this>
     */
    public function advisoryMembers(): HasMany
    {
        return $this->hasMany(AdvisoryBodyMember::class);
    }

    /**
     * @return HasMany<SelfDeclaration, $this>
     */
    public function selfDeclarations(): HasMany
    {
        return $this->hasMany(SelfDeclaration::class);
    }

    /**
     * The term containing today; in a gap between terms, the most recent term that has started.
     */
    public static function current(): ?self
    {
        return static::openForDeclarations()
            ?? static::query()->started()->orderByDesc('starts_on')->first();
    }

    /**
     * The term whose dates contain today, if any. Self-declarations are filed only into this term.
     */
    public static function openForDeclarations(): ?self
    {
        $today = today()->toDateString();

        return static::query()
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderByDesc('starts_on')
            ->first();
    }

    /**
     * The first term whose dates intersect the given range (inclusive).
     */
    public static function overlapping(string $startsOn, string $endsOn, ?int $ignoreId = null): ?self
    {
        return static::query()
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->orderBy('starts_on')
            ->first();
    }

    /**
     * Terms that have started (visible to the public).
     *
     * @param  Builder<CommitteeTerm>  $query
     */
    public function scopeStarted(Builder $query): void
    {
        $query->whereDate('starts_on', '<=', today()->toDateString());
    }

    public function containsToday(): bool
    {
        return $this->hasStarted() && ! $this->hasEnded();
    }

    public function hasStarted(): bool
    {
        return $this->starts_on->lte(today());
    }

    public function hasEnded(): bool
    {
        return $this->ends_on->lt(today());
    }
}
