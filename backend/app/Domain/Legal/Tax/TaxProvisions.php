<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\LegalTaxProvision;
use Illuminate\Database\Eloquent\Collection;

/**
 * The tax provisions a legal entity carries — V4 R10.18.
 *
 * A provision is the one figure in this module that nothing can derive. The mirror does not hold
 * it, no approved rule computes it and no authority has agreed it: it is the business stating what
 * it expects to owe for a period that is not yet settled. So every answer here is `ESTIMATED`,
 * never `OK`, and it carries the basis somebody wrote for it — a provision whose reason is blank is
 * a number somebody typed, and §7 does not let this platform publish one of those.
 *
 * How one is proposed, approved and revised is {@see TaxLedger}'s. This class is what a provision
 * is once it is on the register.
 *
 * ## What this class refuses to do
 *
 * It does not add a provision to a recorded tax figure. `TaxPosition` keeps `tax_collected` and
 * `tax_estimated` apart for exactly this reason, and a provision summed into either would make a
 * recorded figure unrecorded or an estimate look posted. The provision is published beside them,
 * with its own state, for a reader to put together or not.
 *
 * It also writes nothing to Odoo, and could not: these rows live in a table the mirror has no
 * knowledge of, and `ReadOnlyGuaranteeTest` holds that line for the whole platform.
 *
 * @extends TaxLedger<LegalTaxProvision>
 */
final class TaxProvisions extends TaxLedger
{
    /**
     * The provisions this entity carries, as a reader sees them.
     *
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity): array
    {
        $currency = EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity));
        $entries = $this->entriesOf($entity);

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => (string) $entity->name],
            'currency' => $currency,
            'provisions' => $this->published($entries, fn (LegalTaxProvision $entry): array => $this->publish($entry)),

            /*
             * The total of what is currently carried, and only of that.
             *
             * Proposals are excluded: a figure nobody has approved is not carried in anybody's
             * accounts, and adding it here would publish an unapproved estimate as a total.
             * Superseded rows are excluded too — summing an estimate with its own replacement
             * doubles it, which is the easiest mistake this table makes available.
             */
            'carried_total' => $this->total(
                $entries->filter(static fn (LegalTaxProvision $entry): bool => $entry->isCarried()),
                $currency,
            ),
            'counts' => $this->counts($entries),
        ];
    }

    protected function entryClass(): string
    {
        return LegalTaxProvision::class;
    }

    protected function operation(): string
    {
        return ApprovalOperation::TAX_PROVISION_APPROVE;
    }

    protected function subject(): string
    {
        return 'legal_tax_provision';
    }

    protected function bases(): array
    {
        return ['basis', 'basis_ar'];
    }

    /**
     * What the carried provisions come to, where they can be added.
     *
     * Refused where the entity's books have no settled currency or a provision is stated in
     * another one. Two amounts in two currencies have no total until somebody chooses a rate and a
     * date, and this class is not the place that does.
     *
     * @param  Collection<int, LegalTaxProvision>  $carried
     */
    private function total(Collection $carried, ?string $currency): Metric
    {
        if ($currency === null
            || $carried->contains(static fn (LegalTaxProvision $entry): bool => (string) $entry->currency_code !== $currency)) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
        }

        if ($carried->isEmpty()) {
            return Metric::estimated(
                Money::zero($currency),
                'No provision is carried. This says what is on the register, not what is owed.',
                basisAr: 'لا يوجد مخصص محمول. وهذا وصف لما في السجل، لا لما هو مستحق.',
            );
        }

        $total = $carried->reduce(
            static fn (Money $sum, LegalTaxProvision $entry): Money => $sum->plus($entry->money()),
            Money::zero($currency),
        );

        return Metric::estimated(
            $total,
            'The provisions currently carried, added. Proposals waiting for a decision and provisions '
                .'that have been replaced are not in it.',
            basisAr: 'مجموع المخصصات المحمولة حالياً، ولا يشمل المقترحات التي تنتظر قراراً ولا '
                .'المخصصات التي حلّ غيرها محلها.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function publish(LegalTaxProvision $entry): array
    {
        return [
            ...$this->describe($entry),

            // Always estimated, never `OK`. Nothing here was read from a record or agreed by an
            // authority, and a provision rendered as a measurement is the misreading §7 names.
            'amount' => Metric::estimated(
                $entry->money(),
                (string) $entry->basis,
                basisAr: (string) $entry->basis_ar,
            ),
        ];
    }
}
