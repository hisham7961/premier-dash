<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use Brick\Math\BigDecimal;

/** One company's books as they go into a report: every part, and what they came to by themselves. */
final readonly class Worked
{
    public const MEASURES = ['assets', 'liabilities', 'equity', 'result'];

    /**
     * @param  list<array{0: Place, 1: Part}>  $parts
     * @param  array<string, BigDecimal>  $own  each measure in the company's own currency, all of it
     * @param  array<string, Total>  $atClosing  each measure at the closing rate, by the share that is taken in
     * @param  array<string, Total>  $whole  net worth and result as translated, before any share
     * @param  array{count: int, placed: int, by: string, not_placed: list<array<string, mixed>>, without_a_type: list<array<string, mixed>>, beside: list<array<string, mixed>>}  $accounts
     */
    public function __construct(
        public Taken $taken,
        public array $parts,
        public array $own,
        public array $atClosing,
        public array $whole,
        public Rate $closing,
        public array $accounts,
    ) {}
}
