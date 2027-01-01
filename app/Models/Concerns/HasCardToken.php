<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * The unguessable code in the links of a card (`card_token`). Short, so links fit in one SMS and a small QR.
 */
trait HasCardToken
{
    /**
     * The code, created on first use and then kept. Written only while the column is still empty, so two requests
     * at once agree on one code and a link already given out never stops working.
     */
    public function ensureCardToken(): string
    {
        if ($this->card_token === null) {
            static::query()->whereKey($this->getKey())->whereNull('card_token')->update(['card_token' => Str::random(12)]);
            $this->card_token = static::query()->whereKey($this->getKey())->value('card_token');
            $this->syncOriginalAttribute('card_token');
        }

        return $this->card_token;
    }

    /**
     * Replace the code: links and cards with the old one stop working.
     */
    public function replaceCardToken(): void
    {
        $this->forceFill(['card_token' => Str::random(12)])->save();
    }
}
