<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Brick\Math\BigDecimal;

/**
 * What one account of one company's books carried in, moved by, and carried out of a span.
 *
 * `opening` and `closing` are debit less credit, so a receivable reads positive and a payable
 * negative. A statement that prints a liability the way a reader expects turns the sign itself.
 */
final readonly class AccountBalance
{
    public function __construct(
        public ?int $accountOdooId,
        public string $code,
        public string $name,
        public ?string $type,
        public ?string $group,
        public string $currency,
        public BigDecimal $opening,
        public BigDecimal $debit,
        public BigDecimal $credit,
        public BigDecimal $closing,
        public int $lines,
    ) {}

    /**
     * Which account this is, among those of one company. By the type each line carries as well, because
     * an account whose type was changed in Odoo stands in two places.
     */
    public static function keyOf(?int $accountOdooId, ?string $code, ?string $type, ?string $group): string
    {
        return implode('|', [$accountOdooId ?? '', $code ?? '', $type ?? '', $group ?? '']);
    }

    public function key(): string
    {
        return self::keyOf($this->accountOdooId, $this->code, $this->type, $this->group);
    }

    /** Debit less credit over the span alone. */
    public function movement(): BigDecimal
    {
        return $this->debit->minus($this->credit);
    }

    /** Whether the span and everything before it leave nothing to say about this account. */
    public function isEmpty(): bool
    {
        return $this->lines === 0 && $this->opening->isZero() && $this->closing->isZero();
    }
}
