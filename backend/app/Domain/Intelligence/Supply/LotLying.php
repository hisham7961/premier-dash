<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

/** What lies of one lot of an article. A day nobody told is null: it is unknown, and never far away. */
final readonly class LotLying
{
    /** @param  ?string  $free  what can still be sold of it; null where the store does not say what is reserved */
    public function __construct(public string $key, public string $onHand, public ?string $free, public ?string $expiresOn) {}
}
