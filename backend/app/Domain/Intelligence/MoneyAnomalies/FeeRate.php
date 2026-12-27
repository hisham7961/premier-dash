<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\MoneyAnomalies;

use App\Domain\Analytics\Support\Metric;

/** What a payment company kept of every hundred, now and in the same number of days before. */
final readonly class FeeRate
{
    public function __construct(public int $source, public string $day, public Metric $now, public Metric $before, public int $payments, public int $paymentsBefore) {}
}
