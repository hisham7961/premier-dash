<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/** Several companies beside each other. Their sum is a sum and no money that may move from one to another. */
final readonly class Together
{
    /**
     * @param  Metric  $free  what they may use, each by itself, added up
     * @param  array<int, Money>  $short  by company: how much what it may use falls below what it has to pay soon
     * @param  bool  $isHidden  the sum is enough for all of them, and still one of them is short
     */
    public function __construct(public Metric $free, public array $short, public bool $isHidden) {}
}
