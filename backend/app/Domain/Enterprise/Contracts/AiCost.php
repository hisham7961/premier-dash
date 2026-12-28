<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

/** Calls of one model for one purpose in one month, and what they cost. */
final readonly class AiCost
{
    /**
     * @param  string  $month  its first day
     * @param  string  $amount  in the currency of the ledger
     * @param  int  $unpriced  of the calls, those that came back without a price and stand at an estimate
     */
    public function __construct(public string $month, public ?string $provider, public ?string $model, public string $purpose, public int $calls, public int $tokensIn, public int $tokensOut, public string $amount, public string $currency, public int $unpriced) {}
}
