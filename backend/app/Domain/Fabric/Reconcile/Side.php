<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;

/** One fact as it stands in a tie or a case: which, of which day, over how much and in which state. */
final readonly class Side
{
    /**
     * @param  ?string  $name  what its source calls it, which is never a word of a bank or a customer
     * @param  ?string  $net  what of the amount comes to the company, where its source says so
     * @param  ?string  $original  the amount before the bank changed it, where the bank says so
     */
    public function __construct(public Reference $of, public string $day, public ?string $amount, public ?string $net, public ?string $currency, public ?string $state, public string $name, public ?string $original = null, public ?string $originalCurrency = null) {}
}
