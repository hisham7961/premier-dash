<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\Metric;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** How much of a whole one part of it is, in percent to one place. */
final class ShareOfTotal
{
    /** Null where either is not known for sure, they are in two currencies, or a share of the whole would mean nothing. */
    public static function of(Metric $part, Metric $whole): ?string
    {
        if (! $part->isAvailable() || ! $whole->isAvailable() || $part->isRange() || $whole->isRange() || $part->money()?->currency !== $whole->money()?->currency) {
            return null;
        }

        $all = BigDecimal::of((string) $whole->decimal());
        $one = BigDecimal::of((string) $part->decimal());

        return $all->isPositive() && ! $one->isNegative() ? (string) $one->multipliedBy(100)->dividedBy($all, 1, RoundingMode::HalfUp) : null;
    }
}
