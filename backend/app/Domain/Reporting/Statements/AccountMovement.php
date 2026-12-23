<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Brick\Math\BigDecimal;

/** What one account of one company moved by in one stretch of time, debit less credit. */
final readonly class AccountMovement
{
    public function __construct(
        public string $account,
        /** A day, or a month as `2026-03`. */
        public string $stretch,
        /** Whether it is of the span that was asked about, or came before it. */
        public bool $within,
        public BigDecimal $net,
    ) {}
}
