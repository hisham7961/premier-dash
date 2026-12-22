<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;

/**
 * What a saved scenario would have a business pay, for a statement to lay beside what it already owes.
 *
 * Handed in rather than worked out here: which tax or fee a plan would bring is a question of law,
 * and this module does not read law. It receives an amount, a day where the scenario gives one, and
 * a sentence where it does not.
 */
final readonly class SupposedOutflows
{
    /**
     * @param  int|null  $companyId  whose exchange rates apply, where the scenario is about one company
     * @param  list<array{key: string, label: string, label_ar: string, amount: Metric, on: string|null, why_undated: string|null, why_undated_ar: string|null}>  $flows
     */
    public function __construct(
        public int $scenarioId,
        public string $name,
        public string $type,
        public ?int $companyId,
        public array $flows,
    ) {}
}
