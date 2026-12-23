<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Brick\Math\BigDecimal;

/**
 * One line of a financial statement: a heading, an account, or a figure that adds others up.
 *
 * A line whose figure cannot be stated carries null and a note saying why, in both languages.
 */
final readonly class StatementLine
{
    public const HEADING = 'heading';

    public const ACCOUNT = 'account';

    public const TOTAL = 'total';

    /** Said about the statement as a whole. It has no figure. */
    public const MEMO = 'memo';

    /** @param  array<string, BigDecimal|null>  $amounts  by column */
    public function __construct(
        public string $key,
        public string $level,
        public string $label,
        public string $labelAr,
        public array $amounts = [],
        public ?string $account = null,
        /** Odoo's own id for the account, which is what a reader traces it by. */
        public ?int $accountOdooId = null,
        public ?string $note = null,
        public ?string $noteAr = null,
        /** Whether the figure is an estimate. The note says what it rests on. */
        public bool $isEstimate = false,
    ) {}

    public function amount(string $column): ?BigDecimal
    {
        return $this->amounts[$column] ?? null;
    }
}
