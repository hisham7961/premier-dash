<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Reporting\Statements\AccountBalance;
use Brick\Math\BigDecimal;

/** What one company holds on one account with a contact that is another company of the group, or may be. */
final readonly class Held
{
    /**
     * @param  string  $with  whom it is with, one name for all numbers of one business
     * @param  int|null  $other  the company it is, or null where nobody knows which
     * @param  string|null  $contact  the name of a contact that may be a company of the group
     * @param  bool  $isOwed  whether it stands on an account of customers or suppliers
     * @param  array<string, BigDecimal>  $days  of what is earned, spent or equity: day => debit less credit
     */
    public function __construct(
        public int $company,
        public string $with,
        public ?int $other,
        public ?string $contact,
        public AccountBalance $account,
        public bool $isOwed,
        public array $days = [],
    ) {}

    /** Whether it says anything about the group, and not only how much of a pair is still open. */
    public function isInside(): bool
    {
        return $this->other !== null || $this->contact !== null;
    }
}
