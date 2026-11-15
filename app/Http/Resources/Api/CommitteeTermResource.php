<?php

namespace App\Http\Resources\Api;

use App\Models\CommitteeTerm;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CommitteeTerm
 */
class CommitteeTermResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'is_current' => $this->id === self::currentTermId($request),
        ];
    }

    /**
     * The current term's id, looked up once per request.
     */
    public static function currentTermId(Request $request): ?int
    {
        if (! $request->attributes->has('current_committee_term_id')) {
            $request->attributes->set('current_committee_term_id', CommitteeTerm::current()?->id);
        }

        return $request->attributes->get('current_committee_term_id');
    }
}
