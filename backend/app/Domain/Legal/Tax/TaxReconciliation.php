<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;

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
        [$entity, $problem] = $this->entityOf($company);

        $position = $entity === null ? null : $this->position->for(
            $entity,
            $from,
            $to,
            $disclosure,
            // A period is worked out under the rules of that period, including one replaced since.
            governingOn: $to,
            book: $company,
        );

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
                'rules_resolved_on' => $to,
                'rates_in_force' => $position['basis']['rates_in_force'] ?? [],
                'sale_shapes' => $position['basis']['sale_shapes'] ?? null,
                'sale_shapes_undecided' => $position['basis']['sale_shapes_undecided'] ?? null,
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

    /**
     * The legal entity these books belong to, or why the rules cannot be applied to them.
     *
     * @return array{0: LegalEntity|null, 1: Metric|null}
     */
    private function entityOf(Company $company): array
    {
        $ids = LegalEntityCompany::query()
            ->verified()
            ->where('company_id', '=', $company->id)
            ->distinct()
            ->pluck('legal_entity_id')
            ->all();

        $entity = count($ids) === 1 ? LegalEntity::query()->find($ids[0]) : null;

        if ($entity instanceof LegalEntity) {
            return [$entity, null];
        }

        return [null, count($ids) > 1
            ? Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'These books are linked to more than one legal entity, so it is not settled whose rules apply to them.',
                [],
                'هذه الدفاتر مرتبطة بأكثر من كيان قانوني، فلم يُحسم أي القواعد تنطبق عليها.',
            )
            : Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'These books are not linked to a legal entity with a verified link, so no country\'s rules can be applied to them.',
                [],
                'هذه الدفاتر غير مرتبطة بكيان قانوني برابط موثَّق، فلا يمكن تطبيق قواعد أي دولة عليها.',
            ),
        ];
    }
}
