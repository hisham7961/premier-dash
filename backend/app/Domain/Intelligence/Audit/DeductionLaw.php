<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use Carbon\CarbonImmutable;

/**
 * What the approved rules say about deducting one company's costs over a period, and what cannot
 * be said.
 */
final readonly class DeductionLaw
{
    /**
     * @param  list<DeductionRule>  $rules  the rules that covered the company, each with its days
     * @param  list<array{en: string, ar: string}>  $notSettled  the names of approved rules nobody can
     *                                                           yet say covered it, for some or all of
     *                                                           the period
     * @param  array{en: string, ar: string}|null  $unknown  why no rule could be looked for at all
     */
    public function __construct(
        public array $rules = [],
        public array $notSettled = [],
        public ?array $unknown = null,
    ) {}

    /** How many days of a period none of these rules answers for. */
    public function daysWithoutARule(string $from, string $to): int
    {
        $stretches = array_merge(...array_map(static fn (DeductionRule $rule): array => $rule->days, $this->rules));
        sort($stretches);

        $next = CarbonImmutable::parse($from);
        $without = 0;

        foreach ($stretches as [$first, $last]) {
            $without += max(0, (int) $next->diffInDays(CarbonImmutable::parse($first)));
            $next = $next->max(CarbonImmutable::parse($last)->addDay());
        }

        return $without + max(0, (int) $next->diffInDays(CarbonImmutable::parse($to)->addDay()));
    }
}
