<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * One approved rule about a kind of cost a tax may be reduced by, as it covered one company.
 *
 * It names a kind of cost, never an account or a supplier, and says what has to be shown before a
 * cost of that kind counts. Being of the kind is what makes a cost a candidate.
 */
final readonly class DeductionRule
{
    /**
     * @param  int  $versionId  the approved version the candidate rests on
     * @param  array{en: string, ar: string}  $title
     * @param  string  $category  one of `ExpenseCategory`
     * @param  array{en: string, ar: string}  $evidence  what must be shown before it may be deducted
     * @param  array{en: string, ar: string}|null  $restriction  what the rule limits it to, where it does
     * @param  non-empty-list<array{0: string, 1: string}>  $days  the first and last day of each stretch
     *                                                             it covered the company for, in order
     */
    public function __construct(
        public int $versionId,
        public array $title,
        public string $category,
        public array $evidence,
        public ?array $restriction,
        public array $days,
    ) {}
}
