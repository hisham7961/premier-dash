<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;

/**
 * What a saved scenario would have a business pay, for a statement to lay beside what it already owes.
 *
 * Handed in rather than worked out here: which tax or fee a plan would bring is a question of law,
 * and this module does not read law. It receives an amount, a day where the scenario gives one, and
 * a sentence where it does not. An amount paid `every` month or year is what a whole year of it
 * comes to, and its day is the first of them.
 */
final readonly class SupposedOutflows
{
    /**
     * @param  int|null  $companyId  whose exchange rates apply, where the scenario is about one company
     * @param  list<array{key: string, label: string, label_ar: string, amount: Metric, on: string|null, every: string|null, why_undated: string|null, why_undated_ar: string|null}>  $flows
     * @param  list<array{key: string, label: string, label_ar: string, amount: Metric, why: string, why_ar: string}>  $leftOut  what the scenario is about and has no payment for
     */
    public function __construct(
        public int $scenarioId,
        public string $name,
        public string $type,
        public ?int $companyId,
        public array $flows,
        public array $leftOut = [],
    ) {}
}
