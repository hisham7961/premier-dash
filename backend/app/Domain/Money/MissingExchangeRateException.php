<?php

declare(strict_types=1);

namespace App\Domain\Money;

use RuntimeException;

/**
 * Thrown when no exchange rate is available for a required conversion.
 *
 * The caller must surface the affected KPI as `unavailable` with reason
 * `missing_exchange_rate`. A rate of 1.0 is NEVER substituted.
 */
final class MissingExchangeRateException extends RuntimeException
{
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly string $onDate,
        public readonly ?int $companyId = null,
    ) {
        parent::__construct("No {$from}/{$to} exchange rate on or before {$onDate}.");
    }

    public function detail(): string
    {
        return $this->getMessage();
    }
}
