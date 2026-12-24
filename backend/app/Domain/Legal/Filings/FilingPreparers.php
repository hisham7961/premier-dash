<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalTaxAdjustment;
use App\Models\LegalTaxPlaceFigure;
use App\Models\Scopes\LegalEntityScope;

/**
 * Whose work a return is, asked by its page, its review, its approval and the request to send it.
 *
 * Beside whoever opened it, wrote in it or made a document of it, that is whoever set the amount it
 * states: a tax on profit follows from adjustments and from figures of a place that a person types.
 */
final class FilingPreparers
{
    /** @return list<int> user ids */
    public static function of(LegalFiling $filing): array
    {
        return array_values(array_unique([...$filing->preparers(), ...self::whoSetTheProfitTax($filing)]));
    }

    /**
     * Whoever wrote or took out what the tax on profit of this place and period was worked out from,
     * where the document states that tax.
     *
     * @return list<int>
     */
    private static function whoSetTheProfitTax(LegalFiling $filing): array
    {
        if (! self::statesTheProfitTax($filing)) {
            return [];
        }

        $people = [];

        foreach ([
            LegalTaxAdjustment::query()->where('tax_type', '=', TaxType::CORPORATE_INCOME),
            LegalTaxPlaceFigure::query(),
        ] as $rows) {
            // Without the scope and by the entity's own number: a row that is out of sight must not free anybody.
            $people = [...$people, ...$filing->book()->narrow($rows->withoutGlobalScope(LegalEntityScope::class))
                ->where('legal_entity_id', '=', $filing->legal_entity_id)
                ->when($filing->jurisdiction_id !== null, static fn ($query) => $query->where('jurisdiction_id', '=', $filing->jurisdiction_id))
                ->whereDate('period_from', '=', $filing->period_from->toDateString())
                ->whereDate('period_to', '=', $filing->period_to->toDateString())
                ->get(['recorded_by', 'removed_by'])
                ->flatMap(static fn ($row): array => [$row->recorded_by, $row->removed_by])
                ->all()];
        }

        return array_values(array_unique(array_map(intval(...), array_filter($people))));
    }

    private static function statesTheProfitTax(LegalFiling $filing): bool
    {
        $document = app(LegalEntityContext::class)->once('the document filing '.$filing->id.' stands on', static fn (): ?LegalFilingArtifact => FilingApproval::documentOf($filing));

        foreach ($document?->figures?->answer()['lines'] ?? [] as $line) {
            if (str_starts_with((string) ($line['from'] ?? ''), CorporateTaxComputation::KIND.'.')) {
                return true;
            }
        }

        return false;
    }
}
