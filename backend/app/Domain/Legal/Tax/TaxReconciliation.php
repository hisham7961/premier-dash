<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\LegalEntity;

/**
 * For one book and one period: the tax the accounting source recorded, beside the tax the approved
 * rules work out to.
 *
 * Two answers to two questions, under two keys. Nothing here adds one to the other, and the
 * difference is a third figure with its own reasons for being missing.
 *
 * The recorded side is handed in, because it is read by a module this one may not import.
 */
final class TaxReconciliation
{
    /** What the rules make the tax on this period's sales. */
    public const OUTPUT_TAX = 'output_tax';

    public function __construct(private readonly TaxPosition $position = new TaxPosition) {}

    /**
     * @param  array{currency: ?string, figures: array<string, Metric>, accounts: list<array<string, mixed>>}  $recorded
     * @return array<string, mixed>
     */
    public function of(Company $company, string $from, string $to, array $recorded, TaxDisclosure $disclosure): array
    {
        $found = EntityBooks::entityOf($company);
        [$entity, $problem] = $found instanceof LegalEntity ? [$found, null] : [null, $found];

        $position = $entity === null ? null : $this->position->for($entity, $from, $to, $disclosure, $company);

        $withheld = Metric::unavailable(
            Unavailable::NOT_PERMITTED,
            'Seeing the tax these books recorded needs permission to view tax.',
            ['permission' => 'finance.view_tax'],
            'يتطلب عرض الضريبة المسجَّلة في هذه الدفاتر صلاحية عرض الضريبة.',
        );

        return [
            'company' => ['id' => (int) $company->id, 'name' => $company->displayName()],
            'legal_entity' => $entity === null ? null : [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'name_ar' => $entity->name_ar,
            ],
            'period' => ['from' => $from, 'to' => $to],
            'currency' => $recorded['currency'],
            'recorded' => $disclosure->recorded
                ? $recorded['figures']
                : array_map(static fn (Metric $figure): Metric => $withheld, $recorded['figures']),
            'recorded_accounts' => $disclosure->recorded ? $recorded['accounts'] : [],
            'modelled' => [
                self::OUTPUT_TAX => $position['figures']['tax_estimated'] ?? $problem,
            ],
            'difference' => [
                self::OUTPUT_TAX => $position['figures']['estimate_difference'] ?? $problem,
            ],
            'basis' => [
                'rates_in_force' => $position['basis']['rates_in_force'] ?? [],
                'rate_changed_on' => $position['basis']['rate_changed_on'] ?? [],
                // A rule two versions claim, a kind of sale with no rate and one with no value
                // each leave the estimate short of the period, and then no difference is stated.
                'rules_ambiguous' => $position['basis']['rules_ambiguous'] ?? [],
                'sale_shapes' => $position['basis']['sale_shapes'] ?? null,
                'sale_shapes_undecided' => $position['basis']['sale_shapes_undecided'] ?? null,
                'sale_shapes_decided_without_a_value' => $position['basis']['sale_shapes_decided_without_a_value'] ?? null,
                // How the estimate was reached: each kind of sale, the rate that applied to it or why
                // none did. What a kind of sale came to is recorded money, so it goes with that grant.
                'shapes' => $disclosure->recorded ? ($position['classification']['shapes'] ?? []) : [],
            ],
            'what_this_is' => [
                'en' => 'What the books recorded and what the approved rules work out to answer two different questions. They are shown side by side and never added together.',
                'ar' => 'ما سجّلته الدفاتر وما تُفضي إليه القواعد المعتمدة إجابتان عن سؤالين مختلفين. يُعرضان جنباً إلى جنب ولا يُجمعان أبداً.',
            ],
        ];
    }
}
