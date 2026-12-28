<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * The year a dashboard figure belongs to: when the record was approved (or rejected),
 * otherwise when it was submitted, as the date reads in Dhaka.
 */
class DashboardYear
{
    private const TIMEZONE = 'Asia/Dhaka';

    private const DATE = 'COALESCE(approved_at, created_at)';

    /**
     * Validation rules for the optional `year` query parameter.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['year' => ['nullable', 'integer', 'between:2000,2100']];
    }

    /**
     * Limit a query to one year. Timestamps are stored in UTC.
     */
    public static function filter(Builder $query, int $year): void
    {
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, self::TIMEZONE);

        $query->whereRaw(self::DATE.' >= ? AND '.self::DATE.' < ?', [
            $start->utc()->toDateTimeString(),
            $start->addYear()->utc()->toDateTimeString(),
        ]);
    }

    /**
     * Years that have records, newest first, always including the current year.
     *
     * @return list<int>
     */
    public static function available(Builder $query): array
    {
        return $query
            ->selectRaw('DISTINCT EXTRACT(YEAR FROM '.self::DATE." AT TIME ZONE 'UTC' AT TIME ZONE '".self::TIMEZONE."')::int AS year")
            ->pluck('year')
            ->push(now(self::TIMEZONE)->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }
}
