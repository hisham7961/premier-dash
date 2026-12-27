<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

/**
 * How much of one dataset and currency hangs together with what it should lead to, by number and by money. What cannot be
 * tied at all is told apart from what is not tied yet: the source or the company has nothing it could be tied to.
 */
final readonly class Agreement
{
    /**
     * @param  int  $asked  of those that are not tied, how many wait for the answer of a person
     * @param  ?string  $why  why what cannot be tied cannot: a word of `enterprise_ties.cannot`
     */
    public function __construct(
        public string $dataset, public string $currency, public int $count, public string $amount, public int $tied, public string $tiedAmount,
        public int $cannot, public string $cannotAmount, public int $asked, public ?string $why = null,
    ) {}
}
