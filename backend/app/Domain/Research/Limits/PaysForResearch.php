<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Models\ResearchBudget;
use App\Models\ResearchCeiling;

/** The ledger of money, which belongs to the part that pays for models. There is one, for everything that is paid. */
interface PaysForResearch
{
    /**
     * Holds the price of one paid call for this errand, before it is made. It counts from then on, also when
     * the call fails: a provider that was asked has been paid.
     *
     * @param  int  $micros  millionths of a US dollar
     * @param  string  $provider  as a budget names it among its paid sources
     */
    public function pay(Errand $errand, int $micros, string $provider): int|UsedUp;

    /** Nobody was asked in the end, so the price of that call counts no more. A receipt that a model took over is that model's. */
    public function giveBack(int $receipt): void;

    /** Whether an approved budget allows for this source, whatever is left of it. */
    public function mayPay(Errand $errand, string $provider): bool;

    /** What a budget allows in money holds from now on, in place of the version before it. */
    public function putInForce(ResearchBudget $budget): void;

    public function putOutOfForce(ResearchBudget $budget): void;

    public function keepUnder(ResearchCeiling $ceiling): void;
}
