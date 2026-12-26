<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/** A cost of several things once it is divided: who bears what, and what nobody bears. */
final readonly class Shares
{
    /**
     * @param  array<array-key, Money>  $each  by the key it was asked for
     * @param  Money  $unallocated  together with all of `$each` it is the whole amount, to the last digit
     * @param  ?string  $driver  what it was divided by, with its version
     */
    public function __construct(public Money $whole, public array $each, public Money $unallocated, public ?string $driver, public ?string $why = null, public ?string $whyAr = null) {}

    public function isAllocated(): bool
    {
        return $this->each !== [];
    }

    /** The share of one of them, which is an estimate always: another driver would give another. */
    public function of(int|string $key): ?Metric
    {
        return isset($this->each[$key]) ? Metric::estimated($this->each[$key], 'Shared out by '.$this->driver.'.', ['driver' => $this->driver], 'موزّع حسب '.$this->driver.'.') : null;
    }
}
