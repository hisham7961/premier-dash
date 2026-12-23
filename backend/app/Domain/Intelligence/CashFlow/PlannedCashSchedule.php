<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Grain;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\CashFlowAssumption;
use Carbon\CarbonImmutable;

/**
 * V3 §35's local approved planning assumptions, laid out across the horizon.
 *
 * The only input to this statement that rests on nobody's records. An invoice has a residual, a
 * purchase order line has a quantity not yet billed, a recurring cost has a history; a planning
 * assumption has a person who entered it and a person who approved it, and that is the whole of its
 * evidence. So it is published in the assumed chain beside the inferred recurring costs, where it
 * cannot reach a figure headed closing cash, and the statement names every one of them.
 *
 * ## Only approved rows, and the proposals are counted out loud
 *
 * §35 says *approved*. A proposal is in no bucket and no total. But an owner who entered a plan
 * yesterday and cannot find it in today's statement is owed the reason, so the count of proposals
 * waiting on a decision travels with the schedule and becomes a warning.
 *
 * ## A plan whose day has passed is reported, not bucketed
 *
 * Exactly as a missing recurring occurrence is, and for the same reason. A plan dated last Tuesday
 * that produced no document says one of two things — it did not happen, or it happened and the
 * mirror records it as an ordinary payment — and nothing here can tell which. Putting it in the
 * first bucket would assume the first; dropping it silently would assume the second. It is reported
 * instead, with its date, as `expected_before_the_as_of_date`.
 *
 * ## The rate is today's, and that is said out loud
 *
 * A plan is dated in the future and no rate exists for a future date. §35's rule — never use
 * current rates for historical accounting values — is about history, and this is not history: it is
 * a figure a person typed this morning. So it is converted at the as-of date's rate, which is the
 * only rate that exists, and the statement says so. Where that rate is missing the whole planned
 * layer is withheld rather than published smaller.
 *
 * ## A plan to pay a tax
 *
 * A tax reaches the statement from its own record. A plan that says which tax it pays is therefore
 * counted only while the statement has no figure for that tax, and otherwise it is listed with the
 * reason it is left out. A plan that names no tax is taken at its word.
 */
final class PlannedCashSchedule
{
    /** It says which tax it pays, and the statement already answers for that tax. */
    public const COUNTED_AS_A_TAX = 'counted_as_a_tax';

    private const BASIS = 'Entered by hand and approved locally. No record in Odoo contains it.';

    private const BASIS_AR = 'أُدخِلت يدوياً واعتُمدت محلياً. ولا يتضمّنها أي سجل في أودو.';

    public function __construct(private readonly CurrencyConverter $converter) {}

    /**
     * @param  array<string, string>  $spokenFor  the taxes the statement already answers for, and how {@see TaxLiabilitySchedule::schedule()}
     * @return array{
     *     inflows: array<string, Metric>,
     *     outflows: array<string, Metric>,
     *     items: list<array<string, mixed>>,
     *     in_total: Metric,
     *     out_total: Metric,
     *     expected_before_the_as_of_date: Metric,
     *     expected_before_the_as_of_date_count: int,
     *     beyond: Metric,
     *     beyond_count: int,
     *     awaiting_decision: int,
     * }
     */
    public function schedule(MetricContext $context, Horizon $horizon, array $spokenFor = []): array
    {
        if (! $context->hasCompanies()) {
            return $this->withheld($horizon, Unavailable::NO_COMPANY_IN_SCOPE);
        }

        $currency = $context->reportingCurrency;
        $inflows = array_fill_keys($horizon->buckets(), Money::zero($currency));
        $outflows = $inflows;
        $items = [];
        $passed = Money::zero($currency);
        $passedCount = 0;
        $beyond = Money::zero($currency);
        $beyondCount = 0;

        $rows = CashFlowAssumption::query()
            ->whereIn('company_id', $context->companyIds)
            ->where('status', CashFlowAssumption::APPROVED)
            ->orderBy('expected_on')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $on = CarbonImmutable::parse((string) $row->expected_on)->startOfDay();

            try {
                // The as-of date, not the expected date: no rate exists for a day that has not
                // happened, and inventing one by carrying today's forward silently is worse than
                // using today's openly.
                $amount = $this->converter->convertRaw(
                    (string) $row->amount,
                    (string) $row->currency,
                    $currency,
                    $horizon->from,
                    (int) $row->company_id,
                );
            } catch (MissingExchangeRateException) {
                return $this->withheld($horizon, Unavailable::MISSING_EXCHANGE_RATE);
            }

            $inflow = $row->direction === CashFlowAssumption::INFLOW;
            $placement = 'in_window';
            $tax = $row->pays_for === null ? null : ($spokenFor[(string) $row->pays_for] ?? null);

            if ($tax !== null) {
                $placement = self::COUNTED_AS_A_TAX;
            } elseif ($on < $horizon->from) {
                $passed = $passed->plus($amount);
                $passedCount++;
                $placement = 'expected_before_the_as_of_date';
            } elseif ($on > $horizon->to()) {
                $beyond = $beyond->plus($amount);
                $beyondCount++;
                $placement = 'beyond_the_horizon';
            } else {
                $bucket = Grain::bucketStart($horizon->grain, $on)->toDateString();

                if ($inflow) {
                    $inflows[$bucket] = $inflows[$bucket]->plus($amount);
                } else {
                    $outflows[$bucket] = $outflows[$bucket]->plus($amount);
                }
            }

            // §35: "Expose assumptions and underlying records." Every approved plan up to the end
            // of the window is published, including the ones in no bucket, with the reason it is in
            // none. The ones dated past the window are a figure and a count and not a list: an
            // install that has been planning for years would otherwise carry its whole future in
            // every statement, and a plan two years out is not what the reader is looking at.
            if ($placement === 'beyond_the_horizon' || ($tax !== null && $on > $horizon->to())) {
                continue;
            }

            $items[] = [
                'id' => (int) $row->id,
                'company_id' => (int) $row->company_id,
                'direction' => (string) $row->direction,
                'label' => (string) $row->label,
                'expected_on' => $on->toDateString(),
                'amount' => $amount->rounded()->toDecimalString(),
                'currency' => $currency,
                'entered_amount' => (string) $row->amount,
                'entered_currency' => (string) $row->currency,
                'placement' => $placement,
                // Which tax it pays is the entity's legal record and costs its grant.
                'pays_for' => $context->can(Permissions::LEGAL_VIEW) ? $row->pays_for : null,
                'why' => $tax === null ? null : self::whyNotCounted($tax)[0],
                'why_ar' => $tax === null ? null : self::whyNotCounted($tax)[1],
                'decided_at' => $row->decided_at?->toIso8601String(),
                'note' => $row->note === null ? null : (string) $row->note,
            ];
        }

        return [
            'inflows' => array_map(static fn (Money $m): Metric => self::estimate($m), $inflows),
            'outflows' => array_map(static fn (Money $m): Metric => self::estimate($m), $outflows),
            'items' => $items,
            'in_total' => self::estimate($this->fold($inflows, $currency)),
            'out_total' => self::estimate($this->fold($outflows, $currency)),
            // Money, as every other schedule in this module reports a figure outside the window,
            // and a count beside it for the warning that says how many rows it is. One payload with
            // two meanings for one key name would be a bug waiting in a client.
            'expected_before_the_as_of_date' => self::estimate($passed),
            'expected_before_the_as_of_date_count' => $passedCount,
            'beyond' => self::estimate($beyond),
            'beyond_count' => $beyondCount,
            'awaiting_decision' => $this->awaiting($context),
        ];
    }

    /** @return array{0: string, 1: string} why a plan to pay a tax is in no figure */
    private static function whyNotCounted(string $standing): array
    {
        return match ($standing) {
            TaxLiability::SETTLED => [
                'Nothing of the tax this plan pays is left to pay, so the plan is not counted.',
                'لم يبقَ من الضريبة التي تسددها هذه الخطة ما يُدفع، فلا تُحتسب الخطة.',
            ],
            TaxLiability::OWED_BACK => [
                'More of the tax this plan pays was paid than was due, so the plan is not counted.',
                'سُدِّد من الضريبة التي تسددها هذه الخطة أكثر من المستحق، فلا تُحتسب الخطة.',
            ],
            TaxLiability::IN_THE_BOOKS => [
                'The tax this plan pays is among the bills to be paid, so the plan is not counted as well.',
                'الضريبة التي تسددها هذه الخطة ضمن الفواتير المستحقة، فلا تُحتسب الخطة معها.',
            ],
            default => [
                'The tax this plan pays is counted from its own record, so the plan is not counted as well.',
                'الضريبة التي تسددها هذه الخطة محتسبة من سجلها، فلا تُحتسب الخطة معها.',
            ],
        };
    }

    /** How many plans are entered and undecided, and so in no figure here. */
    private function awaiting(MetricContext $context): int
    {
        return CashFlowAssumption::query()
            ->whereIn('company_id', $context->companyIds)
            ->where('status', CashFlowAssumption::PROPOSED)
            ->count();
    }

    /** @param  array<string, Money>  $buckets */
    private function fold(array $buckets, string $currency): Money
    {
        return array_reduce(
            $buckets,
            static fn (Money $carry, Money $each): Money => $carry->plus($each),
            Money::zero($currency),
        );
    }

    private static function estimate(Money $money): Metric
    {
        return Metric::estimated($money, self::BASIS, basisAr: self::BASIS_AR);
    }

    /** @return array<string, mixed> */
    private function withheld(Horizon $horizon, string $reason): array
    {
        $metric = Metric::unavailable($reason);

        return [
            'inflows' => array_fill_keys($horizon->buckets(), $metric),
            'outflows' => array_fill_keys($horizon->buckets(), $metric),
            'items' => [],
            'in_total' => $metric,
            'out_total' => $metric,
            'expected_before_the_as_of_date' => $metric,
            'expected_before_the_as_of_date_count' => 0,
            'beyond' => $metric,
            'beyond_count' => 0,
            'awaiting_decision' => 0,
        ];
    }
}
