<?php

namespace App\Services;

use App\Enums\EventFeeType;
use App\Models\Event;
use App\Models\EventFee;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Prices an event registration from the event's fee list. The browser only sends which participant
 * type was chosen and how many guests come along; amounts and the total always come from here.
 */
class EventRegistrationPricing
{
    /**
     * The fee row the registrant pays for themselves: always Member for a logged-in member, otherwise
     * the participant type they chose from the admin's rows. Guest is only for people brought along.
     *
     * @throws ValidationException
     */
    public function participantFee(Event $event, ?int $feeId, bool $asMember): EventFee
    {
        /** @var Collection<int, EventFee> $fees */
        $fees = $event->fees()->get();

        if ($asMember) {
            return $fees->firstWhere('type', EventFeeType::Member)
                ?? throw ValidationException::withMessages(['participant_fee_id' => 'This event has no Member fee.']);
        }

        $fee = $fees->firstWhere('id', $feeId);
        $problem = match ($fee?->type) {
            EventFeeType::Extra => null,
            EventFeeType::Member => 'Log in as a member to use the Member fee.',
            EventFeeType::Guest => 'Choose a participant type.',
            null => "This event's fees have changed. Please reload the page and try again.",
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['participant_fee_id' => $problem]);
        }

        return $fee;
    }

    /**
     * Build the fee lines and total: the registrant once, then their guests.
     *
     * @return array{lines: list<array{event_fee_id: int, name: string, amount: string, count: int, subtotal: string}>, total: string, own_amount: string}
     */
    public function price(Event $event, EventFee $participant, int $guests): array
    {
        $lines = [$this->line($participant, 1)];

        $guestFee = $guests > 0 ? $event->fees()->where('type', EventFeeType::Guest)->first() : null;
        if ($guestFee) {
            $lines[] = $this->line($guestFee, $guests);
        }

        return [
            'lines' => $lines,
            'total' => $this->fromPoisha(array_sum(array_map(fn (array $line): int => $this->toPoisha($line['subtotal']), $lines))),
            'own_amount' => $lines[0]['amount'],
        ];
    }

    /**
     * @return array{event_fee_id: int, name: string, amount: string, count: int, subtotal: string}
     */
    private function line(EventFee $fee, int $count): array
    {
        $poisha = $this->toPoisha($fee->amount);

        return [
            'event_fee_id' => $fee->id,
            'name' => $fee->name,
            'amount' => $this->fromPoisha($poisha),
            'count' => $count,
            'subtotal' => $this->fromPoisha($poisha * $count),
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
