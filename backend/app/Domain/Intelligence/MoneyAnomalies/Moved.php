<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\MoneyAnomalies;

use App\Domain\Money\Money;

/** One movement of a bank as far as it is needed to wonder about it. */
final readonly class Moved
{
    /**
     * @param  Money  $amount  signed
     * @param  ?string  $side  the digest of the other side or the reference, whichever tells two apart; none where neither is told
     * @param  bool  $isExplained  something is tied to it, a person said what it was, or its kind says it
     */
    public function __construct(public int $id, public int $source, public string $day, public Money $amount, public ?string $side, public string $kind, public bool $isExplained) {}
}
