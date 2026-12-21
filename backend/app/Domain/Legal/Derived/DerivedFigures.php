<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a legal entity's books add up to over a window — the `derived` half of a rule's evidence.
 *
 * §10 asks this platform to monitor registration thresholds, and a threshold is a comparison
 * between a figure and a rule. The rules have existed since M2 and the figure did not: every
 * `derived` input answered `nothing_computed_it_yet`, so a VAT registration rule read `unknown`
 * however much the business sold. This computes them.
 *
 * ## Everything here is a sum of amounts Odoo posted
 *
 * Nothing is estimated, projected or apportioned. {@see DerivedFigure} says why the catalogue is
 * four figures and not more: a statutory threshold decided by a cost basis this platform
 * estimated, or by an extrapolation, is a figure nobody could defend in front of the authority
 * that asked for it.
 *
 * ## A window has to mean something on a date
 *
 * A threshold is tested *as at* a day — the day an obligation is evaluated, the day an owner
 * opens the screen. So each window is resolved against that date and the resolved window travels
 * with the figure, because "turnover" without one is not a figure. `fiscal_year` is resolved from
 * the entity's own recorded fiscal period and is **refused** where nobody recorded one, rather
 * than falling back to the calendar year: a business whose year ends in March, measured against a
 * calendar year, is measured against a window its own accounts do not have.
 *
 * ## Gaps are named, and a gap is not a nought
 *
 * No verified company, no single currency, a window this platform cannot place, a figure the
 * catalogue does not hold, a rule that does not say which figure it means — each is its own named
 * answer. None of them is nought, because nought is a claim: *this business sold nothing* is a
 * different statement from *nobody could work out what it sold*, and a threshold rule reading the
 * first answers **no** where the truth is unknown. §9 forbids exactly that conversion.
 */
final class DerivedFigures
{
    public function __construct(
        private readonly ?CurrencyConverter $converter = null,
    ) {}

    /**
     * One figure over one window, as at a date.
     *
     * @return array{
     *     metric: Metric,
     *     figure: ?string,
     *     window: ?string,
     *     from: ?string,
     *     to: ?string,
     *     currency: ?string,
     *     companies_counted: int,
     *     companies_excluded_unverified: int,
     *     gap: ?string,
     * }
     */
    public function for(LegalEntity $entity, string $figure, string $window, CarbonImmutable $asOf): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        $answer = [
            'figure' => DerivedFigure::exists($figure) ? $figure : null,
            'window' => DerivedFigure::isWindow($window) ? $window : null,
            'from' => null,
            'to' => $asOf->toDateString(),
            'currency' => $currency,
            'companies_counted' => count($companies),
            'companies_excluded_unverified' => EntityBooks::proposedCompanyCount($entity),
        ];

        if (! DerivedFigure::exists($figure)) {
            return $this->gap($answer, 'this_platform_does_not_compute_that_figure');
        }

        if (! DerivedFigure::isWindow($window)) {
            return $this->gap($answer, 'this_platform_cannot_place_that_window_on_a_date');
        }

        [$from, $windowGap] = $this->windowStart($entity, $window, $asOf);

        if ($windowGap !== null) {
            return $this->gap($answer, $windowGap);
        }

        $answer['from'] = $from?->toDateString();

        if ($companies === []) {
            return $this->gap(
                $answer,
                'no_company_is_linked_to_this_entity_with_a_verified_link',
                Unavailable::NO_COMPANY_IN_SCOPE,
                'No company is linked to this legal entity with a verified link.',
                'لا شركة مرتبطة بهذا الكيان القانوني برابط موثَّق.',
            );
        }

        if ($currency === null) {
            return $this->gap(
                $answer,
                'this_entity_states_no_currency_and_its_companies_do_not_agree',
                Unavailable::MISSING_EXCHANGE_RATE,
                'This entity states no functional currency and its companies do not agree on one, so these figures cannot be added together.',
                'لا يحدّد هذا الكيان عملة تشغيلية ولا تتفق شركاته على واحدة، فلا يمكن جمع هذه الأرقام.',
            );
        }

        /** @var CarbonImmutable $from */
        $metric = $this->sum($figure, $companies, $from->toDateString(), $asOf->toDateString(), $currency);

        return $answer + ['metric' => $metric, 'gap' => $metric->isAvailable() ? null : 'the_figures_could_not_be_stated_in_one_currency'];
    }

    /**
     * The first day of the window, or why it has none.
     *
     * Every window ends on the date being asked about. `since_inception` and `fiscal_year` are the
     * two that need something recorded about the entity, and both are refused by name rather than
     * falling back to a window somebody else's business has.
     *
     * @return array{0: ?CarbonImmutable, 1: ?string}
     */
    private function windowStart(LegalEntity $entity, string $window, CarbonImmutable $asOf): array
    {
        return match ($window) {
            // The twelve months ending on the date, inclusive of both ends: a rolling year is
            // "the last twelve months", and starting it a day later would drop the day that
            // matters most on the morning a threshold is crossed.
            'rolling_12_months' => [$asOf->subYear()->addDay(), null],
            'calendar_year' => [$asOf->startOfYear(), null],
            'quarter' => [$asOf->startOfQuarter(), null],
            'month' => [$asOf->startOfMonth(), null],
            'since_inception' => $entity->formation_date === null
                ? [null, 'no_formation_date_is_recorded_for_this_entity']
                : [CarbonImmutable::parse($entity->formation_date->toDateString()), null],
            'fiscal_year' => $this->fiscalYearStart($entity, $asOf),
            default => [null, 'this_platform_cannot_place_that_window_on_a_date'],
        };
    }

    /**
     * The start of the fiscal year this date falls in, from the entity's own recorded period.
     *
     * Read from `legal_entity_facts` under `fiscal_period`, which records `start_month` and
     * `start_day` — the same fact {@see FactEvidence} answers an
     * integer input from. Refused where nobody recorded one: a business whose year ends in March,
     * measured against a calendar year, is measured against a window its own accounts do not
     * have, and a threshold crossed in the wrong window is an obligation asserted on the wrong
     * day.
     *
     * @return array{0: ?CarbonImmutable, 1: ?string}
     */
    private function fiscalYearStart(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        // Through the scope, not around it. `FactEvidence` reads the same table the same way, and
        // a second reader that dropped the guard would be a second answer to *whose facts may this
        // caller see* — the one question §29 is about. A caller that reaches the entity reaches its
        // facts; one that does not gets a gap, which is the correct answer and not a bug.
        $fact = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind(LegalFactKey::FISCAL_PERIOD)
            ->authoritative()
            ->effectiveOn($asOf)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        $value = is_array($fact?->value) ? $fact->value : null;
        $month = isset($value['start_month']) ? (int) $value['start_month'] : null;
        $day = isset($value['start_day']) ? (int) $value['start_day'] : 1;

        if ($month === null || $month < 1 || $month > 12 || $day < 1 || $day > 28) {
            return [null, 'no_fiscal_period_is_recorded_for_this_entity'];
        }

        $start = $asOf->setDate($asOf->year, $month, $day);

        // A year that began this calendar year but after the date being asked about began last
        // one. Checked rather than assumed, because a December year-start and a January question
        // is the ordinary case for half the businesses that have one.
        return [$start->greaterThan($asOf) ? $start->subYear() : $start, null];
    }

    /**
     * The figure itself, summed into one currency.
     *
     * Two readings of each side of trade, and they read different tables. The untaxed value of
     * trade comes from the documents' own lines, narrowed to commercial ones as §13's P1
     * established — a cost-of-sale posting carries the product and quantity of the sale it costs,
     * and counting it would add the cost of goods to the turnover of selling them. The taxable
     * reading comes from `invoice_taxes`, which exists only where a tax applied.
     *
     * @param  list<int>  $companies
     */
    private function sum(string $figure, array $companies, string $from, string $to, string $currency): Metric
    {
        $declared = DerivedFigure::catalogue()[$figure];
        $moveTypes = $declared['customer'] ? Invoice::CUSTOMER_TYPES : Invoice::SUPPLIER_TYPES;

        $rows = $declared['from_tax_rows']
            ? $this->taxRows($companies, $from, $to, $moveTypes)
            : $this->lineRows($companies, $from, $to, $moveTypes);

        $sum = new MoneySum($currency, $this->converter ?? CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add(
                (string) $row->amount,
                (string) $row->code,
                CarbonImmutable::parse((string) $row->date),
            );
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary());
        }

        return Metric::ok(
            Money::of($sum->total()->amount, $currency),
            ['contributions' => $sum->contributions()],
        );
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     * @return Collection<int, \stdClass>
     */
    private function lineRows(array $companies, string $from, string $to, array $moveTypes)
    {
        $query = DB::table('invoice_items as li')
            ->whereIn('li.company_id', $companies)
            ->whereNull('li.removed_at')
            ->whereIn('li.move_type', $moveTypes)
            ->where('li.move_state', 'posted')
            ->whereNotNull('li.invoice_date')
            ->whereBetween('li.invoice_date', [$from, $to]);

        InvoiceItem::commercialLineCondition($query, 'li.display_type');

        return $query
            ->selectRaw('li.currency_code as code, li.invoice_date as date, sum(li.price_subtotal * li.sign) as amount')
            ->groupBy('li.currency_code', 'li.invoice_date')
            ->get();
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $moveTypes
     * @return Collection<int, \stdClass>
     */
    private function taxRows(array $companies, string $from, string $to, array $moveTypes)
    {
        return DB::table('invoice_taxes as t')
            ->whereIn('t.company_id', $companies)
            ->whereNull('t.removed_at')
            ->whereIn('t.move_type', $moveTypes)
            ->where('t.move_state', 'posted')
            ->whereNotNull('t.invoice_date')
            ->whereBetween('t.invoice_date', [$from, $to])
            ->selectRaw(
                'coalesce(t.company_currency_code, t.currency_code) as code, t.invoice_date as date, '
                .'sum(t.base_amount_company * t.sign) as amount'
            )
            ->groupBy('code', 't.invoice_date')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function gap(
        array $answer,
        string $gap,
        string $reason = Unavailable::DATA_NOT_AVAILABLE,
        ?string $detail = null,
        ?string $detailAr = null,
    ): array {
        return $answer + [
            'metric' => Metric::unavailable($reason, $detail, [], $detailAr),
            'gap' => $gap,
        ];
    }
}
