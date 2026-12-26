<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Money\Money;

/** A movement at the bank, and what ties it to a payout. An amount that happens to be the same ties nothing. */
final readonly class BankRecord
{
    /** @param  ?string  $link  the reference, the approved rule or the person that ties them; null is a mere likeness */
    public function __construct(public Money $amount, public string $on, public ?string $link) {}
}
