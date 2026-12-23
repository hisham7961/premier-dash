<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\StatisticsPanel;
use App\Domain\Intelligence\TaxBase;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Tax\TaxRate;
use App\Models\Company;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The working behind one company's tax for a period.
 *
 * One line for each tax, on each side of the trade, in each currency and at each exchange rate, with
 * the entries behind it. The amounts are the ones Odoo posted. The rate is the one recorded on the
 * tax, and never one worked back from the amounts.
 *
 * The totals are the declared figures of the metric catalogue, asked for the whole period in a
 * question of their own. They are not the lines added up, so where the two disagree the paper has
 * found something, and says so.
 */
final class TaxWorkingPaper
{
    /** @var list<string> */
    public const METRICS = [
        'taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_net', 'tax_line_count',
    ];

    /** @var list<string> */
    public const DIMENSIONS = ['tax', 'tax_direction'];

    /** The odoo ids a line rests on are the ids of these. */
    public const RECORDS = 'account.move.line';

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly QueryEngine $engine,
        private readonly CurrencyConverter $converter,
    ) {}

    /** What the paper asks, declared: which figures, by what, and over which bucket of time. */
    public static function panel(): StatisticsPanel
    {
        return new StatisticsPanel(
            id: 'tax_working_paper',
            section: 'financial',
            label: 'Tax working paper',
            labelAr: 'ورقة العمل الضريبية',
            description: 'The tax posted in the period, by tax and by side of the trade.',
            descriptionAr: 'الضريبة المرحَّلة في الفترة، حسب الضريبة وجهة التعامل.',
            metrics: self::METRICS,
            dimensions: self::DIMENSIONS,
            grain: null,
            limit: AnalyticsQuery::MAX_LIMIT,
        );
    }

    /**
     * @return array{
     *     currency: ?string,
     *     declared: array{metrics: list<string>, dimensions: list<string>, grain: ?string},
     *     lines: list<array<string, mixed>>,
     *     totals: array<string, Metric>,
     *     lines_agree_with_totals: ?bool,
     *     unavailable: ?Metric,
     * }
     */
    public function of(Company $company, string $from, string $to): array
    {
        $books = StatementBooks::of($company, $from, $to, balances: false);
        $problem = match (true) {
            $books->problem !== null => $books->unavailable(),
            ! Freshness::hasEverSynced(['invoice_taxes'], [(int) $company->id]) => Metric::unavailable(
                Unavailable::NEVER_SYNCED,
                'The tax on this company\'s documents has never been read from Odoo.',
                [],
                'لم تُقرأ من أودو قط الضريبة المسجَّلة على مستندات هذه الشركة.',
            ),
            default => RecordedTax::documentsMissing($company, $from)
                ?? RecordedTax::linesMissing($company, $from, $to, [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES]),
        };

        $declared = ['metrics' => self::METRICS, 'dimensions' => self::DIMENSIONS, 'grain' => self::panel()->grain];

        if ($problem !== null) {
            return [
                'currency' => null,
                'declared' => $declared,
                'lines' => [],
                'totals' => array_fill_keys(self::METRICS, $problem),
                'lines_agree_with_totals' => null,
                'unavailable' => $problem,
            ];
        }

        $currency = (string) $books->currency;
        $lines = $this->lines($company, $from, $to, $currency);
        $totals = $this->totals($company, $from, $to, $currency);

        return [
            'currency' => $currency,
            'declared' => $declared,
            'lines' => array_map(static fn (array $line): array => self::presented($line, $currency), $lines),
            'totals' => $totals,
            'lines_agree_with_totals' => self::agree($lines, $totals),
            'unavailable' => null,
        ];
    }

    /**
     * What a tax came to as a share of what it was charged on, worked out from the two amounts.
     *
     * For a total this is the whole tax over the whole base. Averaging the lines' rates would give a
     * small export at zero the same weight as everything sold at home.
     */
    public static function effectiveRate(BigDecimal $tax, BigDecimal $base): ?string
    {
        return $base->isZero()
            ? null
            : (string) $tax->multipliedBy(100)->dividedBy($base, 4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }

    /**
     * The declared figures over the whole period, in the books' own currency.
     *
     * @return array<string, Metric>
     */
    public function totals(Company $company, string $from, string $to, string $currency): array
    {
        $range = DateRange::of($from, $to);
        $context = MetricContext::from($this->companies, $range, $currency)->withCompanies([(int) $company->id]);

        $panel = self::panel();
        $query = $context->user === null
            ? AnalyticsQuery::forTheBooks($panel, $context)
            : AnalyticsQuery::fromArray(['metrics' => $panel->metrics, 'dimensions' => $panel->dimensions, 'limit' => $panel->limit], $context->user, $range);

        return array_intersect_key($this->engine->run($query, $context)->totals, array_flip(self::METRICS));
    }

    /**
     * The lines with their amounts still exact, so they can be held against the totals before
     * anything is rounded for a reader.
     *
     * @return list<array<string, mixed>>
     */
    private function lines(Company $company, string $from, string $to, string $currency): array
    {
        $direction = "case when t.move_type in ('".implode("','", Invoice::CUSTOMER_TYPES)."') then 'collected' else 'paid' end";

        // By day as well, because the exchange rate is the day's. The days fold together again
        // below wherever the rate was the same.
        $rows = DB::table('invoice_taxes as t')
            ->leftJoin('taxes as x', 'x.id', '=', 't.tax_id')
            ->where('t.company_id', $company->id)
            ->whereNull('t.removed_at')
            ->where('t.move_state', 'posted')
            ->whereBetween('t.invoice_date', [$from, $to])
            ->selectRaw($direction.' as direction')
            ->selectRaw('t.tax_id, max(coalesce(x.name, t.name)) as tax, max(x.amount_type) as amount_type, max(x.amount) as rate')
            ->selectRaw('t.currency_code, coalesce(t.company_currency_code, t.currency_code) as books_currency, t.invoice_date')
            ->selectRaw('sum(('.TaxBase::once('t').') * t.sign) as base, sum(t.tax_amount_company * t.sign) as amount, sum(t.tax_amount * t.sign) as in_document_currency')
            ->selectRaw('count(*) as postings, json_agg(t.odoo_id order by t.odoo_id) as records')
            ->groupByRaw($direction.', t.tax_id, t.currency_code, coalesce(t.company_currency_code, t.currency_code), t.invoice_date')
            ->orderByRaw('direction, max(coalesce(x.name, t.name)), t.tax_id, t.currency_code, t.invoice_date')
            ->get();

        $lines = [];

        foreach ($rows as $row) {
            $documents = strtoupper((string) $row->currency_code);
            $held = $documents === $currency ? null : $this->converter->rateOn(
                $documents, $currency, CarbonImmutable::parse((string) $row->invoice_date), (int) $company->id, (int) $company->odoo_connection_id,
            );
            $rate = $held === null ? null : (string) $held->strippedOfTrailingZeros();
            $key = implode('|', [$row->direction, $row->tax_id ?? 'none', $documents, $rate ?? 'none']);

            $line = $lines[$key] ?? [
                'direction' => (string) $row->direction,
                'tax' => $row->tax,
                'recorded_rate' => TaxRate::label($row->amount_type, $row->rate),
                'document_currency' => $documents,
                'converted' => $documents !== $currency,
                'exchange_rate' => $rate,
                'base' => BigDecimal::zero(),
                'amount' => BigDecimal::zero(),
                'in_document_currency' => BigDecimal::zero(),
                'postings' => 0,
                'records' => [],
            ];

            $line['base'] = $line['base']->plus((string) $row->base);
            $line['amount'] = $line['amount']->plus((string) $row->amount);
            $line['in_document_currency'] = $line['in_document_currency']->plus((string) $row->in_document_currency);
            $line['postings'] += (int) $row->postings;
            $line['records'] = [...$line['records'], ...array_map(intval(...), (array) json_decode((string) $row->records, true))];
            $lines[$key] = $line;
        }

        return array_values($lines);
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private static function presented(array $line, string $currency): array
    {
        sort($line['records']);

        return [
            ...$line,
            'base' => Metric::ok(Money::of($line['base'], $currency)),
            'amount' => Metric::ok(Money::of($line['amount'], $currency)),
            'in_document_currency' => Metric::ok(Money::of($line['in_document_currency'], $line['document_currency'])),
            'effective_rate' => self::effectiveRate($line['amount'], $line['base']),
            // What the tax comes to at the rate held for those days, beside what Odoo posted.
            'at_that_rate' => match (true) {
                ! $line['converted'] => null,
                $line['exchange_rate'] === null => Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    'No '.$line['document_currency'].' to '.$currency.' rate is held for those days.',
                    [],
                    'لا يوجد سعر من '.$line['document_currency'].' إلى '.$currency.' لتلك الأيام.',
                ),
                default => Metric::ok(Money::of($line['in_document_currency']->multipliedBy($line['exchange_rate']), $currency)),
            },
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, Metric>  $totals
     */
    private static function agree(array $lines, array $totals): ?bool
    {
        foreach (['collected' => ['taxable_base_collected', 'tax_collected'], 'paid' => ['taxable_base_paid', 'tax_paid']] as $direction => [$base, $tax]) {
            foreach (['base' => $base, 'amount' => $tax] as $column => $metric) {
                $stated = $totals[$metric] ?? null;

                if ($stated === null || ! $stated->isAvailable()) {
                    return null;
                }

                $added = BigDecimal::zero();

                foreach ($lines as $line) {
                    $added = $line['direction'] === $direction ? $added->plus($line[$column]) : $added;
                }

                if (! $added->isEqualTo($stated->money()->amount)) {
                    return false;
                }
            }
        }

        return true;
    }
}
