<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use JsonSerializable;

/**
 * The statement itself: opening cash, what comes in, what goes out, and what is left.
 *
 * V3 §35 asks for *"opening cash; expected inflows; expected outflows; closing cash; minimum
 * expected cash; shortfall dates; liquidity warnings"*. All seven are here, and the arithmetic is
 * the obvious one — each bucket's closing balance is the next bucket's opening balance — with three
 * things that are not obvious at all.
 *
 * **A hole stops the chain.** If one bucket's inflow cannot be converted, that bucket's closing
 * balance is unknown, and so is every balance after it. A statement that skipped the unconvertible
 * figure and carried on would publish a closing balance that is wrong by exactly the amount it could
 * not read, in a figure that looks no different from a right one. So the chain breaks and says
 * where: every bucket from the hole onward is unavailable, with the reason.
 *
 * **A closing balance is only as strong as its weakest input.** Opening cash is a ledger fact; a
 * shifted due date is an estimate; a recurring cost is an assumption. Added together they produce
 * one number, and §35's whole demand is that nobody reads that number as a bank balance. Every
 * bucket therefore carries the weakest stratum that went into it, and the statement carries the
 * weakest of all of them.
 *
 * **An assumption is never folded into the records.** §35 asks for assumed cash flow to be
 * *distinguished* from the confirmed and expected kind, not merely labelled, so there are two
 * balance chains rather than one with a switch. `closing` counts only what is on a document.
 * `closing_with_assumptions` adds the recurring costs inferred from the ledger's own history. They
 * are published side by side, in every bucket, so the difference between them is visible as a figure
 * instead of being a word in a legend — and a reader who disagrees with the assumption reads the
 * first chain and loses nothing.
 */
final class CashFlowStatement implements JsonSerializable
{
    /** Under which a figure stands among what is kept. */
    private const A_FIGURE = '#figure';

    /**
     * @param  list<array<string, mixed>>  $buckets
     * @param  list<array<string, mixed>>  $shortfalls
     * @param  list<array<string, mixed>>  $shortfallsWithAssumptions
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $inputs
     */
    private function __construct(
        public readonly Horizon $horizon,
        public readonly string $basis,
        public readonly string $scenario,
        public readonly Metric $opening,
        public readonly array $buckets,
        public readonly Metric $closing,
        public readonly Metric $minimum,
        public readonly ?string $minimumOn,
        public readonly array $shortfalls,
        public readonly Metric $closingWithAssumptions,
        public readonly Metric $minimumWithAssumptions,
        public readonly ?string $minimumWithAssumptionsOn,
        public readonly array $shortfallsWithAssumptions,
        public readonly bool $hasAssumptions,
        public readonly array $warnings,
        public readonly string $stratum,
        public readonly array $inputs,
        public readonly ?string $workedOutAt = null,
    ) {}

    /**
     * Build the statement by walking the buckets forward from the opening balance.
     *
     * @param  array<string, Metric>  $inflows  bucket key → money in
     * @param  array<string, Metric>  $outflows  bucket key → money out, on a document
     * @param  array<string, Metric>  $assumed  bucket key → money out, inferred rather than recorded
     * @param  array<string, Metric>  $plannedIn  bucket key → money in, entered and approved by a
     *                                            person rather than recorded anywhere
     * @param  array<string, Metric>  $plannedOut  bucket key → money out, likewise
     * @param  array<string, Metric>  $supposed  bucket key → money out that only a scenario supposes
     * @param  array<string, Metric>  $taxFiled  bucket key → how much of the outflow is tax on a return
     * @param  array<string, Metric>  $taxWorkedOut  bucket key → tax the rules work out to and nobody has filed
     * @param  array<string, Metric>  $legalCosts  bucket key → legal costs agreed on the register, on no bill
     * @param  array<string, Metric>  $toldIn  bucket key → money in that payers tell of, on no invoice
     * @param  list<string>  $strata  which strata the flows were drawn from
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $inputs  what each component contributed, for the payload
     */
    public static function walk(
        Horizon $horizon,
        string $basis,
        string $scenario,
        Metric $opening,
        array $inflows,
        array $outflows,
        array $assumed,
        array $plannedIn,
        array $plannedOut,
        array $supposed,
        array $taxFiled,
        array $taxWorkedOut,
        array $legalCosts,
        array $toldIn,
        array $strata,
        array $warnings,
        array $inputs,
        string $currency,
        bool $hasAssumptions,
    ): self {
        $buckets = [];
        $record = new BalanceChain($opening, $currency);
        $withAssumptions = new BalanceChain($opening, $currency);
        $stratum = Stratum::weakest([Stratum::ACTUAL, ...$strata]);

        foreach ($horizon->buckets() as $key) {
            $in = $inflows[$key] ?? Metric::ok(Money::zero($currency));
            $out = $outflows[$key] ?? Metric::ok(Money::zero($currency));
            $assume = $assumed[$key] ?? Metric::ok(Money::zero($currency));
            $planIn = $plannedIn[$key] ?? Metric::ok(Money::zero($currency));
            $planOut = $plannedOut[$key] ?? Metric::ok(Money::zero($currency));
            $suppose = $supposed[$key] ?? Metric::ok(Money::zero($currency));
            $taxEstimate = $taxWorkedOut[$key] ?? Metric::ok(Money::zero($currency));
            $told = $toldIn[$key] ?? Metric::ok(Money::zero($currency));
            $agreed = $legalCosts[$key] ?? Metric::ok(Money::zero($currency));

            $recorded = $record->step($key, $in, $out);
            // The assumed chain carries every hole the record chain has, plus its own: a balance
            // that could not be computed without the assumption cannot be computed with it either.
            $assuming = $withAssumptions->step(
                $key,
                $in,
                $out,
                extraOut: [$assume, $planOut, $suppose, $taxEstimate, $agreed],
                extraIn: [$planIn, $told],
                inherited: $recorded['broken'],
            );

            $buckets[] = [
                'bucket' => $key,
                'opening' => $recorded['opening'],
                'inflow' => $in,
                'outflow' => $out,
                'closing' => $recorded['closing'],
                // Apart rather than one total, because they are worth different amounts: an
                // inferred cost rests on a history, a planned one on somebody's word, a supposed one
                // on a question somebody asked, and a reader weighing the closing balance against
                // them needs to see which is which.
                'assumed_outflow' => $assume,
                'planned_inflow' => $planIn,
                'planned_outflow' => $planOut,
                'supposed_outflow' => $suppose,
                // How much of the outflow above is tax on a return that was handed in, and beside it
                // the tax nobody has filed yet, which only the assumed balance includes.
                'tax_in_outflow' => $taxFiled[$key] ?? Metric::ok(Money::zero($currency)),
                'tax_worked_out' => $taxEstimate,
                'legal_costs_agreed' => $agreed,
                'told_inflow' => $told,
                'opening_with_assumptions' => $assuming['opening'],
                'closing_with_assumptions' => $assuming['closing'],
                'stratum' => $stratum,
            ];
        }

        return new self(
            horizon: $horizon,
            basis: $basis,
            scenario: $scenario,
            opening: $opening,
            buckets: $buckets,
            closing: $record->closing(),
            minimum: $record->minimum(),
            minimumOn: $record->minimumOn(),
            shortfalls: $record->shortfalls(),
            closingWithAssumptions: $withAssumptions->closing(),
            minimumWithAssumptions: $withAssumptions->minimum(),
            minimumWithAssumptionsOn: $withAssumptions->minimumOn(),
            shortfallsWithAssumptions: $withAssumptions->shortfalls(),
            hasAssumptions: $hasAssumptions,
            warnings: $warnings,
            stratum: $hasAssumptions ? Stratum::weakest([$stratum, Stratum::ASSUMED]) : $stratum,
            inputs: $inputs,
        );
    }

    /** A statement that could not be produced at all, with the reason on every part of it. */
    public static function unavailable(
        Horizon $horizon,
        string $basis,
        string $scenario,
        string $reason,
    ): self {
        $withheld = Metric::unavailable($reason);

        return new self(
            horizon: $horizon,
            basis: $basis,
            scenario: $scenario,
            opening: $withheld,
            buckets: array_map(static fn (string $key): array => [
                'bucket' => $key,
                'opening' => $withheld,
                'inflow' => $withheld,
                'outflow' => $withheld,
                'closing' => $withheld,
                'assumed_outflow' => $withheld,
                'planned_inflow' => $withheld,
                'planned_outflow' => $withheld,
                'supposed_outflow' => $withheld,
                'tax_in_outflow' => $withheld,
                'tax_worked_out' => $withheld,
                'legal_costs_agreed' => $withheld,
                'told_inflow' => $withheld,
                'opening_with_assumptions' => $withheld,
                'closing_with_assumptions' => $withheld,
                'stratum' => Stratum::ACTUAL,
            ], $horizon->buckets()),
            closing: $withheld,
            minimum: $withheld,
            minimumOn: null,
            shortfalls: [],
            closingWithAssumptions: $withheld,
            minimumWithAssumptions: $withheld,
            minimumWithAssumptionsOn: null,
            shortfallsWithAssumptions: [],
            hasAssumptions: false,
            warnings: [],
            stratum: Stratum::ACTUAL,
            inputs: [],
        );
    }

    /**
     * Everything of it but the days it was asked for, as plain data to be kept.
     *
     * @return array<string, mixed>
     */
    public function toKept(): array
    {
        return self::plain(array_diff_key(get_object_vars($this), ['horizon' => true, 'workedOutAt' => true]));
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept, Horizon $horizon, string $workedOutAt): self
    {
        return new self(...self::figures($kept), horizon: $horizon, workedOutAt: $workedOutAt);
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Metric => [self::A_FIGURE => $value->toKept()],
            is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    private static function figures(mixed $kept): mixed
    {
        return match (true) {
            ! is_array($kept) => $kept,
            isset($kept[self::A_FIGURE]) => Metric::fromKept($kept[self::A_FIGURE]),
            default => array_map(self::figures(...), $kept),
        };
    }

    /** Whether the statement ever goes below nothing on the records alone. §35's liquidity warning. */
    public function hasShortfall(): bool
    {
        return $this->shortfalls !== [];
    }

    /** The first bucket the business runs out of money in, if any. */
    public function firstShortfall(): ?string
    {
        return $this->shortfalls[0]['bucket'] ?? null;
    }

    /**
     * Whether the assumed costs turn a statement that holds up into one that does not.
     *
     * The one comparison worth making between the two chains, and the reason both are published:
     * "you are fine unless the rent keeps coming" is a different answer from either chain alone.
     */
    public function shortfallOnlyWithAssumptions(): bool
    {
        return $this->shortfalls === [] && $this->shortfallsWithAssumptions !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'horizon' => $this->horizon->jsonSerialize(),
            'basis' => $this->basis,
            'scenario' => $this->scenario,
            'opening_cash' => $this->opening,
            'closing_cash' => $this->closing,
            'minimum_cash' => $this->minimum,
            'minimum_on' => $this->minimumOn,
            'shortfalls' => $this->shortfalls,
            'first_shortfall' => $this->firstShortfall(),
            // The second chain. Equal to the first when nothing is assumed, which `has_assumptions`
            // says outright so that a client never has to infer it from two figures matching.
            'has_assumptions' => $this->hasAssumptions,
            'closing_cash_with_assumptions' => $this->closingWithAssumptions,
            'minimum_cash_with_assumptions' => $this->minimumWithAssumptions,
            'minimum_with_assumptions_on' => $this->minimumWithAssumptionsOn,
            'shortfalls_with_assumptions' => $this->shortfallsWithAssumptions,
            'first_shortfall_with_assumptions' => $this->shortfallsWithAssumptions[0]['bucket'] ?? null,
            'shortfall_only_with_assumptions' => $this->shortfallOnlyWithAssumptions(),
            'buckets' => $this->buckets,
            'warnings' => $this->warnings,
            // The weakest claim anything in this statement rests on. §35: never present projected
            // cash as actual cash — so the word travels with the figures rather than beside them.
            'stratum' => $this->stratum,
            'stratum_label' => Stratum::labels()[$this->stratum] ?? null,
            'stratum_definition' => Stratum::definitions()[$this->stratum] ?? null,
            'inputs' => $this->inputs,
            // Null where it was worked out for this answer alone.
            'worked_out_at' => $this->workedOutAt,
        ];
    }
}
