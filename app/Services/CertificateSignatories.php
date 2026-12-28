<?php

namespace App\Services;

use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Who signs a membership certificate: the President and Secretary General in office on its date.
 */
class CertificateSignatories
{
    /**
     * The holder of a post on a date. If two hold it, the one listed first; if nobody does, the holder whose
     * served dates are nearest (the earlier one on a tie); null if the post was never held.
     */
    public function holderOn(string $postName, string $date): ?ExecutiveCommitteeMember
    {
        $entries = ExecutiveCommitteeMember::query()
            ->whereHas('memberType', fn ($q) => $q->where('name', $postName))
            ->with('user')
            ->get();

        $inOffice = $entries
            ->filter(fn (ExecutiveCommitteeMember $e) => $e->served_from->toDateString() <= $date && $e->served_to->toDateString() >= $date)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']]);

        if ($inOffice->isNotEmpty()) {
            return $inOffice->first();
        }

        $day = Carbon::parse($date)->startOfDay();

        return $entries
            ->sortBy([
                fn (ExecutiveCommitteeMember $a, ExecutiveCommitteeMember $b) => $this->distance($a, $day) <=> $this->distance($b, $day),
                fn (ExecutiveCommitteeMember $a, ExecutiveCommitteeMember $b) => $a->served_to <=> $b->served_to,
                fn (ExecutiveCommitteeMember $a, ExecutiveCommitteeMember $b) => [$a->sort_order, $a->id] <=> [$b->sort_order, $b->id],
            ])
            ->first();
    }

    /**
     * Both signatories for a date (Y-m-d).
     *
     * @return array{president: array{name: ?string, signature: ?string}, secretary_general: array{name: ?string, signature: ?string}}
     */
    public function forDate(string $date): array
    {
        return [
            'president' => $this->signatory($this->holderOn(MemberType::PRESIDENT, $date)),
            'secretary_general' => $this->signatory($this->holderOn(MemberType::SECRETARY_GENERAL, $date)),
        ];
    }

    /**
     * Public URL of the signature of whoever holds the post on the date, or null when there is no signature
     * or the holder is not the person named (case and spacing ignored), so a new holder's signature never
     * appears under a message still signed with the previous holder's name.
     */
    public function signatureUrlFor(string $postName, string $date, ?string $expectedName): ?string
    {
        $entry = $this->holderOn($postName, $date);

        if (! $entry?->signature || $this->normalizeName($entry->displayName()) !== $this->normalizeName($expectedName)) {
            return null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($entry->signature) ? $disk->url($entry->signature) : null;
    }

    private function normalizeName(?string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /**
     * Name plus the signature image as a data URL, so the browser can draw it into the PDF without a
     * cross-origin request and the file never needs a public address.
     *
     * @return array{name: ?string, signature: ?string}
     */
    private function signatory(?ExecutiveCommitteeMember $entry): array
    {
        return [
            'name' => $entry?->displayName(),
            'signature' => $entry?->signature ? $this->dataUrl($entry->signature) : null,
        ];
    }

    private function dataUrl(string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $mime = $disk->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
    }

    private function distance(ExecutiveCommitteeMember $entry, Carbon $day): int
    {
        if ($day->lt($entry->served_from)) {
            return (int) $day->diffInDays($entry->served_from, true);
        }

        return (int) $entry->served_to->diffInDays($day, true);
    }
}
