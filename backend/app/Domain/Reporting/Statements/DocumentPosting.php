<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Brick\Math\BigDecimal;

/** What one document posted to one account of one company on one day, debit less credit. */
final readonly class DocumentPosting
{
    public function __construct(
        public int $moveOdooId,
        public AccountBalance $account,
        public string $on,
        /** Whether these lines name a product, which a tax line and the line somebody owes never do. */
        public bool $isGoods,
        public BigDecimal $net,
    ) {}
}
