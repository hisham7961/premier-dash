<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * One approved rule about which costs a tax may be reduced by.
 *
 * It names kinds of cost, never an account or a supplier, and it says what has to be shown before
 * a cost of that kind counts. Meeting the first half is what makes a cost a candidate.
 */
final readonly class DeductionRule
{
    /**
     * @param  int  $versionId  the approved rule version the candidate rests on
     * @param  list<string>  $categories  of `ExpenseCategory`
     * @param  array{en: string, ar: string}  $evidence  what must be shown before it may be deducted
     */
    public function __construct(
        public int $versionId,
        public array $categories,
        public array $evidence,
    ) {}
}
