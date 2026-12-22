<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\LegalEntity;
use App\Models\LegalTaxCredit;
use Illuminate\Database\Eloquent\Model;

/**
 * The credits a legal entity claims against its taxes — V4 R10.16, the register half.
 *
 * What a credit does to a computed liability is {@see CreditsApplied}'s, and it reads this register
 * without needing anything that can write to it. How a credit is proposed, approved and revised is
 * {@see TaxLedger}'s, with two differences that follow from what a credit is:
 *
 * - **Several may cover one period.** A provision is the answer to one question, and a second one
 *   for the same period contradicts it. Credits come from different sources and add up.
 * - **A credit is approved with its eligibility.** An uncertain credit may be approved: what is
 *   approved then is the statement that it exists and that nobody is sure of it. Settling the doubt
 *   is a revision, and costs an approval of its own.
 *
 * @extends TaxLedger<LegalTaxCredit>
 */
final class TaxCredits extends TaxLedger
{
    protected const ONE_CARRIED_PER_DAY = false;

    /** What the two evidence columns hold. */
    private const EVIDENCE_WIDTHS = ['evidence_kind' => 64, 'evidence_reference' => 160];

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
            'credits' => $this->published($entries, fn (LegalTaxCredit $credit): array => $this->publish($credit)),
            'counts' => [
                ...$this->counts($entries),

                // Carried and unsettled: on the register, reducing nothing, waiting for somebody.
                'to_review' => $entries->filter(static fn (LegalTaxCredit $credit): bool => $credit->isCarried()
                    && $credit->eligibility === LegalTaxCredit::UNCERTAIN)->count(),
            ],
        ];
    }

    protected function entryClass(): string
    {
        return LegalTaxCredit::class;
    }

    protected function operation(): string
    {
        return ApprovalOperation::TAX_CREDIT_APPROVE;
    }

    protected function subject(): string
    {
        return 'legal_tax_credit';
    }

    protected function bases(): array
    {
        return ['eligibility_basis', 'eligibility_basis_ar'];
    }

    protected function shownToTheDecider(Model $entry): array
    {
        // The whole difference between a credit that lowers a figure and one that does not. A
        // decider who was not shown it would be signing an amount and not a claim.
        return ['eligibility' => (string) $entry->eligibility];
    }

    protected function inheriting(Model $original, array $input): array
    {
        // Settling whether a credit is allowed usually changes nothing about what proves it, so
        // the pointer stays unless the revision says something about it. An empty one is said.
        foreach (array_keys(self::EVIDENCE_WIDTHS) as $column) {
            if (! array_key_exists($column, $input)) {
                $input[$column] = $original->getAttribute($column);
            }
        }

        return $input;
    }

    protected function furtherProblemsWith(array $input): array
    {
        $problems = [];
        $eligibility = $input['eligibility'] ?? null;

        if (! is_string($eligibility) || trim($eligibility) === '') {
            $problems[] = 'missing:eligibility';
        } elseif (! in_array($eligibility, LegalTaxCredit::ELIGIBILITIES, true)) {
            $problems[] = 'unknown:eligibility';
        }

        foreach (self::EVIDENCE_WIDTHS as $column => $width) {
            if (mb_strlen(trim((string) ($input[$column] ?? ''))) > $width) {
                $problems[] = 'too_long:'.$column;
            }
        }

        return $problems;
    }

    /** @return array<string, mixed> */
    private function publish(LegalTaxCredit $credit): array
    {
        return [
            ...$this->describe($credit),
            'amount' => Metric::estimated(
                $credit->money(),
                (string) $credit->eligibility_basis,
                basisAr: (string) $credit->eligibility_basis_ar,
            ),
            'eligibility' => (string) $credit->eligibility,

            // What kind of document proves it, and whether anybody wrote down where it is. The
            // reference itself is not served: it is usually the number on an authority's letter.
            'evidence_kind' => $credit->evidence_kind,
            'evidence_is_referenced' => $credit->evidence_reference !== null,
        ];
    }
}
