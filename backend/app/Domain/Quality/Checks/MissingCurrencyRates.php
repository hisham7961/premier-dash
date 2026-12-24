<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Months in which a figure could not be converted, on either of the two legs it travels.
 *
 * This platform converts every amount at the date of the transaction that produced it, through its
 * own company's base currency, and refuses rather than converting when no rate is within the
 * tolerance. That refusal is correct and it is also invisible: the figure comes back `unavailable`
 * with `missing_exchange_rate`, and an owner who sees one blank tile has no way to learn that it is
 * four months of one currency rather than a bug.
 *
 * ## There are two legs, and this used to look at one of them
 *
 * A money figure makes two conversions, not one:
 *
 *  1. **document → the company's books.** An invoice raised in SAR against a company that keeps its
 *     books in KWD needs a SAR/KWD rate at the invoice's own date.
 *  2. **the books → the currency the reader is reading in.** Every ledger figure travels this leg —
 *     `FinanceMetrics::ledgerRevenue`, `costOfSales`, `collections`, `cashPosition` and
 *     `receivablesAsOf` all pass `company_currency_code` as the column to convert from — and it is
 *     needed even when leg 1 is not, because a company can trade exclusively in its own currency
 *     and still be read in another.
 *
 * Until the second leg was added here, a company that books in AED, trades only in AED, and is read
 * in KWD by a mirror holding only AED-quoted-against-KWD rows had **every** finance figure withheld
 * while this check reported `healthy` and stated, in both languages, that no rate could be missing.
 * That is the worst shape a diagnostic can have: the one page built to explain a blank figure
 * denying the cause of it.
 *
 * ## How each leg is asked
 *
 * Leg 1 is a grouped read of the documents, because the question is which months hold documents the
 * mirror cannot price, and a month is the unit a reader can act on. Leg 2 is put to
 * {@see CurrencyConverter::canConvert()} directly, because there is no document to group: the
 * question is whether this company's books can reach this reporting currency at all, and the
 * converter is the only thing allowed to answer which rate governs. Reimplementing that rule in SQL
 * a second time is how the two halves of a money system come to disagree.
 *
 * **Per month rather than per document.** A thousand invoices in one month with no rate are one
 * fact, and listing them individually would make the page unreadable while telling a reader nothing
 * the month does not.
 *
 * **A company's own currency needs no rate** on leg 1, and is excluded rather than reported as
 * covered: a figure already in the base currency is never converted on that leg. The same holds on
 * leg 2 for a reader reading in the company's own currency.
 */
final class MissingCurrencyRates extends MirrorCheck implements KeptForItsAccount
{
    /** Months reported individually; beyond this the tail is counted. */
    private const MONTHS = 10;

    public function key(): string
    {
        return 'missing_currency_rates';
    }

    public function dataset(): string
    {
        return 'exchange rates';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'collections', 'purchase_cost', 'inventory_value'];
    }

    protected function label(): string
    {
        return 'Missing currency rates';
    }

    protected function labelAr(): string
    {
        return 'أسعار صرف ناقصة';
    }

    protected function remediation(): array
    {
        $tolerance = $this->toleranceDays();

        return [
            'en' => 'Add the missing rates in Odoo for the months and currency pairs named, then '
                .'re-run the currency rate step. Nothing is invented meanwhile: a rate is carried '
                .'forward for at most '.$tolerance.' days, and beyond that window the figure is '
                .'reported unavailable rather than converted.',
            'ar' => 'أضف الأسعار الناقصة في أودو للأشهر وأزواج العملات المذكورة، ثم أعد تشغيل خطوة '
                .'أسعار الصرف. ولا شيء يُختلق في الأثناء: فالسعر يُحمل إلى ما بعد تاريخه '
                .$tolerance.' يوماً على الأكثر، وخارج هذه النافذة يُعرض الرقم غير متاح لا محوَّلاً.',
        ];
    }

    private function toleranceDays(): int
    {
        return max(1, (int) config('premier.fx_rate_tolerance_days', 31));
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    /** The currencies people read figures in, which are theirs to choose, and how far a rate reaches. */
    public function restsOn(): string
    {
        $currencies = $this->reportingCurrencies();
        sort($currencies);

        return implode(',', $currencies).':'.$this->toleranceDays();
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $tolerance = $this->toleranceDays();

        $documentLeg = $this->documentLeg($scope, $tolerance);
        $reportingLeg = $this->reportingLeg($scope, $tolerance);

        $findings = [...$documentLeg['findings'], ...$reportingLeg['findings']];

        if ($findings !== []) {
            return $findings;
        }

        /*
         * Nothing refused on either leg — and the message says which two things were looked at.
         *
         * It used to say "no conversion is needed and no rate can be missing" whenever the
         * document query matched nothing, which is a claim about every conversion the platform
         * makes drawn from a query that examined one of the two legs. An owner whose finance
         * screen is blank reads this sentence and concludes the blankness is a fault in the
         * software. Saying what was checked lets them see what was not.
         */
        return [$this->clean(
            [
                'en' => $this->cleanSentence($documentLeg, $reportingLeg, $tolerance),
                'ar' => $this->cleanSentenceAr($documentLeg, $reportingLeg, $tolerance),
            ],
            [
                'document_months_checked' => $documentLeg['examined'],
                'book_to_reporting_pairs_checked' => $reportingLeg['examined'],
                'reporting_currency' => implode(', ', $reportingLeg['currencies']),
                'tolerance_days' => $tolerance,
            ],
            $this->mirrorWrittenAt($scope->connectionIds()),
        )];
    }

    /**
     * Leg 1: documents written in a currency that is not their company's own, by month.
     *
     * @return array{findings: list<Finding>, examined: int}
     */
    private function documentLeg(QualityScope $scope, int $tolerance): array
    {
        // Sales orders and invoices between them cover every money figure a conversion can reach.
        $used = DB::query()
            ->fromSub(
                DB::table('sales_orders as o')
                    ->join('companies as c', 'c.id', '=', 'o.company_id')
                    ->whereIn('o.company_id', $scope->companyIds)
                    ->whereNull('o.removed_at')
                    ->whereColumn('o.currency_code', '!=', 'c.currency_code')
                    ->selectRaw("o.company_id, c.currency_code as base, o.currency_code as code, to_char(date_trunc('month', o.date_order), 'YYYY-MM') as month, count(*) as documents")
                    ->groupBy('o.company_id', 'c.currency_code', 'o.currency_code', DB::raw("date_trunc('month', o.date_order)"))
                    ->unionAll(
                        DB::table('invoices as i')
                            ->join('companies as c', 'c.id', '=', 'i.company_id')
                            ->whereIn('i.company_id', $scope->companyIds)
                            ->whereNull('i.removed_at')
                            ->whereNotNull('i.invoice_date')
                            ->whereColumn('i.currency_code', '!=', 'c.currency_code')
                            ->selectRaw("i.company_id, c.currency_code as base, i.currency_code as code, to_char(date_trunc('month', i.invoice_date), 'YYYY-MM') as month, count(*) as documents")
                            ->groupBy('i.company_id', 'c.currency_code', 'i.currency_code', DB::raw("date_trunc('month', i.invoice_date)"))
                    ),
                'u'
            )
            ->selectRaw('company_id, base, code, month, sum(documents) as documents')
            ->groupBy('company_id', 'base', 'code', 'month')
            ->orderBy('month')
            ->get();

        if ($used->isEmpty()) {
            return ['findings' => [], 'examined' => 0];
        }

        /*
         * Coverage for every month at once.
         *
         * This loop used to ask the database once per row — one `exists()` per company, currency
         * pair and month. On the §48 benchmark that was 288 round trips for a single reading of
         * this check, and it grows with the history: a company billing in two currencies for five
         * years asks 120 times before it can say whether anything is missing. Each query was fast
         * and there were simply too many of them.
         *
         * One query now reads the rate dates that could cover any of these months, and the
         * covering is worked out here. A rate dated `d` covers month `M` when
         * `monthStart(M) - tolerance <= d <= monthEnd(M)` — the same test as before, read from the
         * other end: starting at `d`'s own month and walking forward while a month's start is
         * still within the tolerance of `d`.
         */
        $monthKeys = array_keys(array_flip(array_map(
            static fn (object $row): string => (string) $row->month,
            $used->all(),
        )));
        sort($monthKeys);

        $windowStart = date('Y-m-d', strtotime($monthKeys[0].'-01 -'.$tolerance.' days'));
        $windowEnd = date('Y-m-t', strtotime(end($monthKeys).'-01'));

        $rates = DB::table('currency_rates')
            ->whereIn('currency_code', array_values(array_unique(array_map(
                static fn (object $row): string => (string) $row->code,
                $used->all(),
            ))))
            ->whereIn('base_currency_code', array_values(array_unique(array_map(
                static fn (object $row): string => (string) $row->base,
                $used->all(),
            ))))
            ->whereBetween('rate_date', [$windowStart, $windowEnd])
            ->distinct()
            ->get(['currency_code', 'base_currency_code', 'rate_date']);

        // The two `whereIn`s above are a cross product of the codes and the bases, which is a
        // superset of the pairs actually used. Harmless: the key below is the pair itself, so a
        // rate for a combination nobody billed in covers nothing.
        /** @var array<string, true> $covers */
        $covers = [];

        foreach ($rates as $rate) {
            $date = substr((string) $rate->rate_date, 0, 10);
            $reach = strtotime($date.' +'.$tolerance.' days');
            $cursor = strtotime(substr($date, 0, 7).'-01');

            while ($cursor !== false && $cursor <= $reach) {
                $covers[$rate->currency_code.'|'.$rate->base_currency_code.'|'.date('Y-m', $cursor)] = true;
                $cursor = strtotime(date('Y-m-01', $cursor).' +1 month');
            }
        }

        $uncovered = [];

        foreach ($used as $row) {
            if (! isset($covers[$row->code.'|'.$row->base.'|'.$row->month])) {
                $uncovered[] = $row;
            }
        }

        if ($uncovered === []) {
            return ['findings' => [], 'examined' => $used->count()];
        }

        $findings = [];

        foreach (array_slice($uncovered, 0, self::MONTHS) as $row) {
            $company = (int) $row->company_id;
            $connectionId = $scope->connectionOf($company);
            $documents = (int) $row->documents;

            $findings[] = $this->confirmed(
                Finding::HIGH,
                [
                    'en' => 'No '.$row->code.' rate covers '.$row->month,
                    'ar' => 'لا سعر لـ'.$row->code.' يغطّي '.$row->month,
                ],
                [
                    'en' => $documents.' document'.($documents === 1 ? '' : 's').' that month are in '
                        .$row->code.' and this company reports in '.$row->base.'. The mirror holds '
                        .'no rate between them within '.$tolerance.' days of that month, so every '
                        .'figure over those documents is reported unavailable rather than converted '
                        .'at a rate nobody recorded.',
                    'ar' => $documents.' مستنداً في ذلك الشهر بعملة '.$row->code.' وهذه الشركة تُبلّغ '
                        .'بـ'.$row->base.'. ولا تحوي المرآة سعراً بينهما ضمن '.$tolerance.' يوماً من '
                        .'ذلك الشهر، فكل رقم على تلك المستندات يُعرض غير متاح لا محوَّلاً بسعر لم '
                        .'يسجّله أحد.',
                ],
                [
                    'month' => $row->month,
                    'currency' => $row->code,
                    'base_currency' => $row->base,
                    'documents' => $documents,
                    'tolerance_days' => $tolerance,
                ],
                $connectionId,
                $scope->connectionName($connectionId),
                $company,
                $scope->companyName($company),
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        if (count($uncovered) > self::MONTHS) {
            $rest = array_slice($uncovered, self::MONTHS);
            $findings[] = $this->warning(
                Finding::MEDIUM,
                [
                    'en' => count($rest).' further months have no rate either',
                    'ar' => 'و'.count($rest).' شهراً آخر بلا سعر أيضاً',
                ],
                [
                    'en' => 'The '.self::MONTHS.' earliest are listed above. Between them these '
                        .'months hold '.array_sum(array_map(static fn ($r): int => (int) $r->documents, $rest))
                        .' further documents whose figures cannot be converted.',
                    'ar' => 'أقدم '.self::MONTHS.' مذكورة أعلاه. وتحوي هذه الأشهر بينها '
                        .array_sum(array_map(static fn ($r): int => (int) $r->documents, $rest))
                        .' مستنداً آخر لا يمكن تحويل أرقامها.',
                ],
                ['further_months' => count($rest)],
            );
        }

        return ['findings' => $findings, 'examined' => $used->count()];
    }

    /**
     * Leg 2: whether each company's books can reach each currency a reader reports in.
     *
     * There is no document to group here, so the shape is different from leg 1. The question is
     * whether `company_currency_code → reporting currency` resolves at all, and it is put to
     * {@see CurrencyConverter::canConvert()} rather than restated in SQL, for the reason
     * `ExchangeRatesPresent` gives: a second rate policy sharing a name with the first is how the
     * figures and the diagnostics come to disagree about money, and that disagreement is exactly
     * the defect this leg was added to close.
     *
     * One probe per (company, reporting currency, month in which the company holds a record). The
     * month list includes `accounting_entry_lines`, which no part of this check used to read even
     * though the ledger is where most of the withheld figures come from. The converter loads a
     * whole rate series per triple and answers from memory afterwards, so the probes cost one
     * query per currency pair rather than one per month.
     *
     * @return array{findings: list<Finding>, examined: int, currencies: list<string>}
     */
    private function reportingLeg(QualityScope $scope, int $tolerance): array
    {
        $currencies = $this->reportingCurrencies();

        /** @var Collection<int, object> $companies */
        $companies = Company::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $scope->companyIds)
            ->get(['id', 'currency_code', 'odoo_connection_id']);

        $converter = CurrencyConverter::make();
        $months = $this->monthsHoldingRecords($scope->companyIds);

        $refused = [];
        $examined = 0;

        foreach ($companies as $company) {
            $companyId = (int) $company->id;
            $book = strtoupper((string) $company->currency_code);
            $companyMonths = $months[$companyId] ?? [];

            if ($book === '' || $companyMonths === []) {
                continue;
            }

            foreach ($currencies as $reporting) {
                if ($reporting === $book) {
                    // A reader reading in this company's own books converts nothing on this leg.
                    continue;
                }

                $without = [];

                foreach ($companyMonths as $month) {
                    $examined++;

                    if ($converter->canConvert($book, $reporting, $this->probeDay($month), $companyId)) {
                        continue;
                    }

                    $without[] = $month;
                }

                if ($without !== []) {
                    $refused[] = [
                        'company_id' => $companyId,
                        'book' => $book,
                        'reporting' => $reporting,
                        'months' => $without,
                        'total_months' => count($companyMonths),
                    ];
                }
            }
        }

        $findings = [];

        foreach (array_slice($refused, 0, self::MONTHS) as $row) {
            $companyId = (int) $row['company_id'];
            $connectionId = $scope->connectionOf($companyId);
            $count = count($row['months']);
            $all = $count === $row['total_months'];
            $span = $all
                ? 'every month in which it holds a record'
                : $count.' of the '.$row['total_months'].' months in which it holds a record';
            $spanAr = $all
                ? 'كل شهر يحمل فيه سجلاً'
                : $count.' من '.$row['total_months'].' شهراً يحمل فيها سجلات';

            $findings[] = $this->confirmed(
                Finding::HIGH,
                [
                    'en' => 'No rate takes '.$row['book'].' books to '.$row['reporting'],
                    'ar' => 'لا سعر ينقل دفاتر '.$row['book'].' إلى '.$row['reporting'],
                ],
                [
                    'en' => 'This company keeps its books in '.$row['book'].' and is read in '
                        .$row['reporting'].'. Every figure on its finance screens makes that '
                        .'conversion, whatever currency the documents behind them were written in, '
                        .'and no rate from '.$row['book'].' to '.$row['reporting'].' is held '
                        .'within '.$tolerance.' days of '.$span.'. Those figures are not shown '
                        .'for want of a rate, which is why a finance screen can be blank while '
                        .'every document on it is in the company\'s own currency.',
                    'ar' => 'تمسك هذه الشركة دفاترها بـ'.$row['book'].' وتُقرأ بـ'.$row['reporting']
                        .'. وكل رقم في شاشاتها المالية يجري هذا التحويل مهما كانت عملة المستندات '
                        .'خلفه، ولا تحوي المرآة سعراً من '.$row['book'].' إلى '.$row['reporting']
                        .' ضمن '.$tolerance.' يوماً من '.$spanAr.'. فلا تُعرض تلك الأرقام لغياب '
                        .'السعر، ولهذا قد تكون شاشة مالية فارغة وكل مستند عليها بعملة الشركة نفسها.',
                ],
                [
                    'leg' => 'book_to_reporting',
                    'base_currency' => $row['book'],
                    'reporting_currency' => $row['reporting'],
                    'months_without_a_rate' => $count,
                    'months_checked' => $row['total_months'],
                    'first_month' => $row['months'][0],
                    'last_month' => $row['months'][$count - 1],
                    'tolerance_days' => $tolerance,
                ],
                $connectionId,
                $scope->connectionName($connectionId),
                $companyId,
                $scope->companyName($companyId),
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        if (count($refused) > self::MONTHS) {
            $rest = count($refused) - self::MONTHS;
            $findings[] = $this->warning(
                Finding::MEDIUM,
                [
                    'en' => $rest.' further book-to-reporting pairs have no rate either',
                    'ar' => 'و'.$rest.' زوجاً آخر من الدفاتر إلى عملة العرض بلا سعر أيضاً',
                ],
                [
                    'en' => 'The '.self::MONTHS.' listed above are the first. Each further pair '
                        .'withholds every finance figure for one company read in one currency.',
                    'ar' => 'الـ'.self::MONTHS.' المذكورة أعلاه هي الأولى. وكل زوج آخر يحجب كل رقم '
                        .'مالي لشركة واحدة تُقرأ بعملة واحدة.',
                ],
                ['further_pairs' => $rest],
            );
        }

        return ['findings' => $findings, 'examined' => $examined, 'currencies' => $currencies];
    }

    /**
     * The currencies a reader actually reports in: the installation default, plus every distinct
     * value a user has chosen for themselves.
     *
     * Not every currency the mirror holds. A company whose books cannot reach a currency nobody
     * reads in is not a defect worth a row on this page, and listing one per mirrored currency
     * would bury the pairs that are withholding figures today. Not the asking reader's own
     * currency either: this report is cached on the companies and permissions it covers, so an
     * answer that varied with the reader's own setting would be served from the wrong bucket.
     *
     * @return list<string>
     */
    private function reportingCurrencies(): array
    {
        $chosen = DB::table('users')
            ->whereNotNull('reporting_currency')
            ->distinct()
            ->pluck('reporting_currency')
            ->all();

        $codes = [
            strtoupper((string) config('premier.default_reporting_currency', 'KWD')),
            ...array_map(static fn ($code): string => strtoupper((string) $code), $chosen),
        ];

        return array_values(array_filter(array_unique($codes), static fn (string $c): bool => $c !== ''));
    }

    /**
     * Every month in which each company holds a record a figure could be built from.
     *
     * Three tables, because the three answer different screens: invoices and sales orders drive
     * the commercial figures, and `accounting_entry_lines` drives the ledger ones — which are the
     * figures that travel the book-to-reporting leg whether or not a document ever needed the
     * first leg.
     *
     * @param  list<int>  $companyIds
     * @return array<int, list<string>>
     */
    private function monthsHoldingRecords(array $companyIds): array
    {
        $month = static fn (string $table, string $column): Builder => DB::table($table)
            ->whereIn('company_id', $companyIds)
            ->whereNotNull($column)
            ->when(
                Schema::hasColumn($table, 'removed_at'),
                static fn ($q) => $q->whereNull('removed_at'),
            )
            ->selectRaw("company_id, to_char(date_trunc('month', {$column}), 'YYYY-MM') as month")
            ->groupBy('company_id', DB::raw("date_trunc('month', {$column})"));

        $rows = $month('invoices', 'invoice_date')
            ->unionAll($month('sales_orders', 'date_order'))
            ->unionAll($month('accounting_entry_lines', 'date'))
            ->get();

        $byCompany = [];

        foreach ($rows as $row) {
            $byCompany[(int) $row->company_id][(string) $row->month] = true;
        }

        foreach ($byCompany as $companyId => $months) {
            $keys = array_keys($months);
            sort($keys);
            $byCompany[$companyId] = $keys;
        }

        return $byCompany;
    }

    /**
     * The day inside a month a rate is asked for.
     *
     * The last day, because a step rate is carried forward and the tolerance window reaches
     * backwards: a month whose last day resolves has a rate governing the whole of it, and the
     * last day is the hardest day in the month to satisfy.
     */
    private function probeDay(string $month): CarbonImmutable
    {
        return CarbonImmutable::parse($month.'-01')->endOfMonth()->startOfDay();
    }

    /**
     * @param  array{findings: list<Finding>, examined: int}  $documentLeg
     * @param  array{findings: list<Finding>, examined: int, currencies: list<string>}  $reportingLeg
     */
    private function cleanSentence(array $documentLeg, array $reportingLeg, int $tolerance): string
    {
        $first = $documentLeg['examined'] === 0
            ? 'No document in scope is in a currency other than its own company\'s, so none needed '
                .'a rate on that leg'
            : 'Each of the '.$documentLeg['examined'].' months holding a document in another '
                .'currency has a rate within '.$tolerance.' days of it';

        $second = $reportingLeg['examined'] === 0
            ? 'and no company in scope keeps its books in a currency other than the ones read in'
            : 'and every company\'s books reach '.implode(' and ', $reportingLeg['currencies'])
                .' across all '.$reportingLeg['examined'].' month and currency combinations checked';

        return 'Two conversion legs were checked. '.$first.', '.$second.'.';
    }

    /**
     * @param  array{findings: list<Finding>, examined: int}  $documentLeg
     * @param  array{findings: list<Finding>, examined: int, currencies: list<string>}  $reportingLeg
     */
    private function cleanSentenceAr(array $documentLeg, array $reportingLeg, int $tolerance): string
    {
        $first = $documentLeg['examined'] === 0
            ? 'لا مستند ضمن النطاق بعملة غير عملة شركته، فلا سعر لزم في هذه المرحلة'
            : 'كل شهر من '.$documentLeg['examined'].' شهراً يحمل مستنداً بعملة أخرى له سعر ضمن '
                .$tolerance.' يوماً منه';

        $second = $reportingLeg['examined'] === 0
            ? 'ولا شركة ضمن النطاق تمسك دفاترها بعملة غير العملات المقروء بها'
            : 'ودفاتر كل شركة تصل إلى '.implode(' و', $reportingLeg['currencies']).' في كل '
                .$reportingLeg['examined'].' تركيب شهر وعملة جرى فحصه';

        return 'فُحصت مرحلتا التحويل. '.$first.'، '.$second.'.';
    }
}
