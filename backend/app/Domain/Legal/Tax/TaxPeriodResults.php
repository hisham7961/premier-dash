<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\LegalEntity;
use App\Models\LegalTaxPeriodResult;

/**
 * What a legal entity's taxable result came to, period by period — V4 R10.17, the recorded half.
 *
 * The facts {@see LossSchedule} walks. A result is a profit or a loss for a tax that can have one,
 * so only the taxes in {@see TaxType::BEARS_LOSSES} are accepted here: a quarter with little output
 * tax is not a loss some later quarter may absorb.
 *
 * Correcting a result corrects everything after it. No balance is stored, so the revision reaches
 * every later period the moment it is approved — and none of them before, because until then the
 * original is still the result the schedule reads.
 *
 * @extends TaxLedger<LegalTaxPeriodResult>
 */
final class TaxPeriodResults extends TaxLedger
{
    protected const MAY_BE_NEGATIVE = true;

    // What a year is expected to come to is a forecast, and a loss nobody has made yet would be
    // carried forward beside the ones that happened.
    protected const PERIOD_HAS_TO_HAVE_ENDED = true;

    /**
     * The register, as a reader sees it.
     *
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity): array
    {
        $entries = $this->entriesOf($entity);

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => (string) $entity->name],
            'results' => $this->published($entries, fn (LegalTaxPeriodResult $result): array => $this->publish($result)),
            'counts' => $this->counts($entries),
        ];
    }

    protected function entryClass(): string
    {
        return LegalTaxPeriodResult::class;
    }

    protected function operation(): string
    {
        return ApprovalOperation::TAX_PERIOD_RESULT_APPROVE;
    }

    protected function subject(): string
    {
        return 'legal_tax_period_result';
    }

    protected function bases(): array
    {
        return ['basis', 'basis_ar'];
    }

    protected function furtherProblemsWith(array $input, LegalEntity $entity): array
    {
        $tax = (string) $input['tax_type'];

        return in_array($tax, TaxType::ALL, true) && ! TaxType::bearsLosses($tax)
            ? ['this_tax_bears_no_losses']
            : [];
    }

    /** @return array<string, mixed> */
    private function publish(LegalTaxPeriodResult $entry): array
    {
        return [
            ...$this->describe($entry),
            'result' => Metric::estimated(
                $entry->money(),
                (string) $entry->basis,
                basisAr: (string) $entry->basis_ar,
            ),
            'is_loss' => $entry->figure()->isNegative(),
        ];
    }
}
