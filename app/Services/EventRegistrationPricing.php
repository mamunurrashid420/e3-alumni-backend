<?php

namespace App\Services;

use App\Enums\EventFeeType;
use App\Models\Event;
use App\Models\EventFee;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Prices an event registration from the event's fee list. The browser only sends a count per
 * fee row; amounts and the total always come from here.
 */
class EventRegistrationPricing
{
    /**
     * Build the fee lines and total for a registration.
     *
     * Members always count once on the Member row; non-members cannot use it and count themselves
     * in the Guest row (at least 1). Extra rows are people the registrant brings.
     *
     * @param  array<int|string, int|string|null>  $counts  event_fee_id => count
     * @return array{lines: list<array{event_fee_id: int, name: string, amount: string, count: int, subtotal: string}>, total: string, own_amount: string, people: int}
     *
     * @throws ValidationException
     */
    public function price(Event $event, array $counts, bool $asMember): array
    {
        /** @var Collection<int, EventFee> $fees */
        $fees = $event->fees()->get();
        $feeIds = $fees->pluck('id')->all();

        foreach (array_keys($counts) as $feeId) {
            if (! in_array((int) $feeId, $feeIds, true)) {
                throw ValidationException::withMessages([
                    'counts' => "This event's fees have changed. Please reload the page and try again.",
                ]);
            }
        }

        $lines = [];
        $totalPoisha = 0;
        $people = 0;
        $ownAmount = '0.00';

        foreach ($fees as $fee) {
            $requested = $counts[$fee->id] ?? null;
            $count = $requested === null || $requested === '' ? null : (int) $requested;

            if ($fee->type === EventFeeType::Member) {
                if ($asMember) {
                    $count = 1;
                    $ownAmount = $fee->amount;
                } elseif ($count !== null && $count > 0) {
                    throw ValidationException::withMessages([
                        "counts.{$fee->id}" => 'Log in as a member to use the Member fee.',
                    ]);
                }
            }

            if ($fee->type === EventFeeType::Guest && ! $asMember) {
                $count ??= 1;
                if ($count < 1) {
                    throw ValidationException::withMessages([
                        "counts.{$fee->id}" => 'At least one guest (you) is required.',
                    ]);
                }
                $ownAmount = $fee->amount;
            }

            $count ??= 0;
            if ($count < 1) {
                continue;
            }

            $amountPoisha = $this->toPoisha($fee->amount);
            $subtotalPoisha = $amountPoisha * $count;
            $totalPoisha += $subtotalPoisha;
            $people += $count;

            $lines[] = [
                'event_fee_id' => $fee->id,
                'name' => $fee->name,
                'amount' => $this->fromPoisha($amountPoisha),
                'count' => $count,
                'subtotal' => $this->fromPoisha($subtotalPoisha),
            ];
        }

        return [
            'lines' => $lines,
            'total' => $this->fromPoisha($totalPoisha),
            'own_amount' => $ownAmount,
            'people' => $people,
        ];
    }

    /**
     * Convert a decimal taka amount to integer poisha.
     */
    private function toPoisha(string|float|int $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * Convert integer poisha to a 2-decimal taka string.
     */
    private function fromPoisha(int $poisha): string
    {
        return number_format($poisha / 100, 2, '.', '');
    }
}
