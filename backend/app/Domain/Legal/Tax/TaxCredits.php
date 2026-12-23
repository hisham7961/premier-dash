<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Money\Money;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalTaxCredit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
 * One made from tax that customers in another country held back names the documents of the books it was
 * held back on and the paper that proves it: {@see self::proposeWithheld()}. No document is claimed twice.
 *
 * @extends TaxLedger<LegalTaxCredit>
 */
final class TaxCredits extends TaxLedger
{
    protected const ONE_CARRIED_PER_DAY = false;

    /** What the two evidence columns hold. */
    private const EVIDENCE_WIDTHS = ['evidence_kind' => 64, 'evidence_reference' => 160];

    /** Every one of these documents already stands on the register, or one of them does. */
    public const ALREADY_ON_THE_REGISTER = 'already_on_the_register';

    public const NOT_WITHHELD_THERE = 'not_withheld_there';

    public const COUNTRY_NOT_ON_RECORD = 'country_not_on_record';

    /**
     * The register, as a reader sees it.
     *
     * @param  bool  $mayReadTheBooks  whether the documents a credit was made from are named: they are the
     *                                 books' own record, and the register itself costs less
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, bool $mayReadTheBooks = false, bool $mayReadNames = false): array
    {
        $entries = $this->entriesOf($entity)->load(['taxedIn:id,code,name,name_ar', 'document']);

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => (string) $entity->name],
            'credits' => $this->published($entries, fn (LegalTaxCredit $credit): array => $this->publish($credit, $mayReadTheBooks, $mayReadNames)),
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
        return [
            'eligibility' => (string) $entry->eligibility,
            ...($entry->taxed_in_id === null ? [] : [
                'taxed_in_id' => (int) $entry->taxed_in_id,
                'taxed_on' => (string) $entry->taxed_on,
                'income_amount' => $entry->income_amount,
            ]),
            ...($entry->document_id === null ? [] : ['document_id' => (int) $entry->document_id]),
        ];
    }

    protected function inheriting(Model $original, array $input): array
    {
        // Settling whether a credit is allowed usually changes nothing about what proves it, so
        // the pointer stays unless the revision says something about it. An empty one is said. Where
        // the tax was paid and out of what is kept in the same way.
        foreach ([...array_keys(self::EVIDENCE_WIDTHS), 'taxed_in_id', 'taxed_on', 'income_amount', 'document_id'] as $column) {
            if (! array_key_exists($column, $input)) {
                $input[$column] = $original->getAttribute($column);
            }
        }

        // What it was made from is what happened, and no revision changes that.
        $input['withheld_from'] = $original->withheld_from;

        return $input;
    }

    protected function furtherProblemsWith(array $input, LegalEntity $entity): array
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

        return [...$problems, ...$this->problemsWithTaxAbroad($input), ...self::problemsWithThePaper($input, $entity)];
    }

    protected function besides(array $input): array
    {
        $given = static fn (string $key): bool => trim((string) ($input[$key] ?? '')) !== '';

        return [
            'taxed_in_id' => $given('taxed_in_id') ? (int) $input['taxed_in_id'] : null,
            'taxed_on' => $given('taxed_on') ? (string) $input['taxed_on'] : null,
            'income_amount' => $given('income_amount') ? (string) BigDecimal::of(trim((string) $input['income_amount']))->toScale(Money::SCALE) : null,
            'document_id' => $given('document_id') ? (int) $input['document_id'] : null,
            'withheld_from' => $input['withheld_from'] ?? null,
        ];
    }

    /**
     * Put on the register, as a proposal, tax that customers in one other country held back.
     *
     * The amounts are the books' own and are read again here. Whoever proposes it says why the business
     * may take the credit and hands in the paper, and it takes nothing off until somebody else approves it.
     *
     * @param  list<\stdClass>  $documents  as {@see SalesTaxedAbroad} gives them: one country's, in one currency
     * @param  array<string, mixed>  $input  where it is claimed, the period, the paper and the claim
     * @return array{0: ?LegalTaxCredit, 1: list<string>}
     */
    public function proposeWithheld(LegalEntity $entity, array $documents, string $country, array $input, User $by): array
    {
        $there = Jurisdiction::query()->where('level', 'country')->where('country_code', strtoupper($country))->first();

        if (! $there instanceof Jurisdiction) {
            return [null, [self::COUNTRY_NOT_ON_RECORD]];
        }

        if ($documents === [] || count(array_unique(array_map(static fn (\stdClass $one): string => (string) $one->code, $documents))) !== 1) {
            return [null, [self::NOT_WITHHELD_THERE]];
        }

        $currency = (string) $documents[0]->code;
        $added = static fn (string $which): string => array_reduce(
            $documents, static fn (Money $sum, \stdClass $one): Money => $sum->plus(Money::fromDatabase($one->{$which}, $currency)), Money::zero($currency),
        )->toDecimalString();

        return DB::transaction(function () use ($entity, $documents, $there, $currency, $added, $input, $by): array {
            // Two people putting the same documents on the register are answered one after the other.
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first();

            $on = self::documentsOnTheRegister($entity);

            if (array_filter($documents, static fn (\stdClass $one): bool => isset($on[self::nameOf($one)])) !== []) {
                return [null, [self::ALREADY_ON_THE_REGISTER]];
            }

            return $this->propose($entity, [
                ...$input,
                'tax_type' => TaxType::CORPORATE_INCOME,
                'amount' => $added('held_back'),
                'currency_code' => $currency,
                'taxed_in_id' => (int) $there->id,
                'taxed_on' => LegalTaxCredit::ON_INCOME_RECEIVED,
                'income_amount' => $added('income'),
                'withheld_from' => array_map(static fn (\stdClass $one): array => [
                    'connection' => (int) $one->odoo_connection_id, 'document' => (int) $one->odoo_id,
                    'name' => (string) $one->name, 'on' => (string) $one->invoice_date,
                    'tax' => Money::fromDatabase($one->held_back, $currency)->toResponseString(),
                    'income' => Money::fromDatabase($one->income, $currency)->toResponseString(),
                ], $documents),
            ], $by);
        });
    }

    /**
     * The documents of the books a credit was already made from, by account and number, with that credit.
     *
     * One that was turned down, taken back or taken off gives its documents free again.
     *
     * @return array<string, int>
     */
    public static function documentsOnTheRegister(LegalEntity $entity): array
    {
        $on = [];

        $entries = LegalTaxCredit::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('withheld_from')
            ->whereNull('superseded_by_id')
            ->whereIn('status', [LegalTaxCredit::PROPOSED, LegalTaxCredit::APPROVED])
            ->orderBy('id')->get(['id', 'withheld_from']);

        foreach ($entries as $entry) {
            foreach ((array) $entry->withheld_from as $one) {
                $on[$one['connection'].':'.$one['document']] = (int) $entry->id;
            }
        }

        return $on;
    }

    /** What one of them is told apart by: a number in Odoo is one account's own. */
    public static function nameOf(\stdClass $document): string
    {
        return $document->odoo_connection_id.':'.$document->odoo_id;
    }

    /**
     * What is wrong with the country, the income and what was taxed there, each taken with the others.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function problemsWithTaxAbroad(array $input): array
    {
        $given = static fn (string $key): bool => trim((string) ($input[$key] ?? '')) !== '';

        if (! $given('taxed_in_id')) {
            return $given('taxed_on') || $given('income_amount') ? ['missing:taxed_in_id'] : [];
        }

        $there = Jurisdiction::query()->whereKey((int) $input['taxed_in_id'])->where('level', 'country')->first();
        $here = Jurisdiction::query()->whereKey((int) $input['jurisdiction_id'])->value('country_code');
        $income = trim((string) ($input['income_amount'] ?? ''));
        $unreadable = $income === '' ? [] : $this->figureProblemsWith('income_amount', $income);

        return array_values(array_filter([
            $there === null ? 'unknown:taxed_in_id' : ($there->country_code === $here ? 'taxed_in_the_same_country' : null),
            TaxType::bearsLosses((string) $input['tax_type']) ? null : 'only_against_a_tax_on_a_profit',
            match (true) {
                ! $given('taxed_on') => 'missing:taxed_on',
                ! in_array($input['taxed_on'], LegalTaxCredit::TAXED_ON, true) => 'unknown:taxed_on',
                default => null,
            },
            ...$unreadable,
            // Before any cost, so it holds the tax that was taken from it.
            $income !== '' && $unreadable === [] && $this->figureProblemsWith('amount', trim((string) $input['amount'])) === []
                && BigDecimal::of($income)->isLessThan(trim((string) $input['amount'])) ? 'the_tax_is_more_than_the_income' : null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private static function problemsWithThePaper(array $input, LegalEntity $entity): array
    {
        $paper = trim((string) ($input['document_id'] ?? ''));

        if ($paper === '') {
            return ($input['withheld_from'] ?? null) === null ? [] : ['missing:document_id'];
        }

        return LegalDocument::query()->openToWhoeverAsks()->whereKey((int) $paper)->where('legal_entity_id', $entity->id)->exists() ? [] : ['unknown:document_id'];
    }

    /** @return array<string, mixed> */
    private function publish(LegalTaxCredit $credit, bool $mayReadTheBooks, bool $mayReadNames): array
    {
        // One this reader may not open is said to be there and to be closed to them.
        $paper = $mayReadNames || ! ($credit->document?->namesAParty() ?? false) ? $credit->document : null;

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

            // Tax paid in another country: where, on what, out of how much, and what proves it.
            'taxed_in' => $credit->taxedIn === null ? null : [
                'id' => (int) $credit->taxedIn->id, 'code' => $credit->taxedIn->code, 'name' => $credit->taxedIn->name, 'name_ar' => $credit->taxedIn->name_ar,
            ],
            'taxed_on' => $credit->taxed_on,
            'income' => $credit->income_amount === null ? null : Money::of((string) $credit->income_amount, (string) $credit->currency_code)->toResponseString(),
            'paper' => $credit->document_id === null ? null : [
                'id' => $paper === null ? null : (int) $paper->id,
                'title' => $paper?->title, 'title_ar' => $paper?->title_ar,
                'withheld' => $paper === null,
            ],
            'documents' => count((array) $credit->withheld_from),
            'withheld_from' => $mayReadTheBooks ? array_map(
                static fn (array $one): array => ['name' => $one['name'], 'on' => $one['on'], 'tax' => $one['tax'], 'income' => $one['income']],
                (array) $credit->withheld_from,
            ) : [],
        ];
    }
}
