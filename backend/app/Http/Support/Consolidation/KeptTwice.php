<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Consolidation\Matching\Duplicates;
use App\Models\Company;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationStructure;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Support\Collection;

/**
 * Which of a reader's companies look like one business kept in two Odoo accounts.
 *
 * For the place where companies are chosen. Several of them are shown together by adding what each has,
 * and then such a business is counted twice. A report of the group waits until a person has ruled on the
 * pair. A page of sales does not wait, so it says it. Two that an approved structure of the group calls
 * two businesses are not named again.
 */
final readonly class KeptTwice
{
    public function __construct(private Duplicates $duplicates) {}

    /**
     * @param  Collection<int, Company>  $companies  those this reader may choose between, and no others
     * @return list<array{company_id: int, other_company_id: int}>
     */
    public function among(Collection $companies): array
    {
        if ($companies->pluck('odoo_connection_id')->filter()->unique()->count() < 2) {
            return [];
        }

        $pairs = $this->duplicates->among($companies->map(static fn (Company $one): int => (int) $one->id)->values()->all());
        $ruled = $pairs === [] ? collect() : ConsolidationPairRuling::query()->withoutGlobalScope(ConsolidationScope::class)
            ->join('consolidation_structures as s', 's.id', '=', 'consolidation_pair_rulings.consolidation_structure_id')
            ->where('s.status', ConsolidationStructure::APPROVED)
            ->whereIn('consolidation_pair_rulings.company_id', array_column($pairs, 'company'))
            ->orderBy('s.effective_from')->orderBy('s.version')
            ->get(['consolidation_pair_rulings.company_id', 'consolidation_pair_rulings.other_company_id', 'verdict'])
            // The one that took effect last is what holds.
            ->mapWithKeys(static fn (ConsolidationPairRuling $one): array => [$one->company_id.':'.$one->other_company_id => $one->verdict]);

        return array_values(array_map(
            static fn (array $pair): array => ['company_id' => $pair['company'], 'other_company_id' => $pair['other']],
            array_filter($pairs, static fn (array $pair): bool => $ruled->get($pair['company'].':'.$pair['other']) !== ConsolidationPairRuling::DIFFERENT),
        ));
    }
}
