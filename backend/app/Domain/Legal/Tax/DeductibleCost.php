<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\RuleOutcome;

/**
 * A kind of cost an approved rule lets a tax on profit be reduced by, and the days the rule covered
 * one entity for.
 *
 * It settles nothing about any cost. It says which of them somebody should look at, and what the
 * law wants to see before one of them counts.
 */
final readonly class DeductibleCost
{
    /**
     * @param  string  $cost  one of {@see RuleOutcome::COSTS}
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $evidence
     * @param  array{en: string, ar: string}|null  $restriction  null where the rule states none
     * @param  non-empty-list<array{0: string, 1: string}>  $days  the first and last day of each
     *                                                             stretch, in order
     */
    public function __construct(
        public int $ruleVersionId,
        public string $cost,
        public array $title,
        public array $evidence,
        public ?array $restriction,
        public array $days,
    ) {}
}
