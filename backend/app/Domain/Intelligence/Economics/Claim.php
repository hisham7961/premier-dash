<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Money\Money;

/** One sale a platform says it brought. Most platforms do not say which order that was. */
final readonly class Claim
{
    /**
     * @param  string  $by  the platform or account
     * @param  ?string  $order  the order it names, if it names one
     * @param  ?string  $window  the time after a click or a view it counts, as it calls it
     */
    public function __construct(public string $by, public Money $value, public int $number = 1, public ?string $order = null, public ?string $window = null) {}
}
