<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Support\PeriodName;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What one company earned and spent over a span, beside the span before it.
 *
 * The totals are the finance screen's own figures, asked of the same place, so this statement and
 * the dashboard cannot disagree about what the business made. The accounts under them are the
 * ledger's. Where the two do not add up to each other the statement says by how much.
 *
 * Read for one reader, because those figures are: a total they may not see is not stated.
 */
final class ProfitAndLoss
{
    public const COLUMNS = ['amount', 'prior'];

    private const GROSS = ['Gross profit', 'مجمل الربح'];

    private const NET = ['Net profit', 'صافي الربح'];

    private const NOT_KNOWN = 'kind_not_known';

    /**
     * The kinds of account that share a section with another, so that its total does not state them.
     *
     * @var array<string, array{0: string, 1: string, 2: string}> type => [section, label, label in Arabic]
     */
    private const KINDS = [
        'income' => ['income', 'Income from the business itself', 'إيرادات النشاط نفسه'],
        'income_other' => ['income', 'Other income', 'إيرادات أخرى'],
        'expense' => ['operating_expenses', 'Operating expenses without depreciation', 'المصروفات التشغيلية دون الإهلاك'],
        'expense_other' => ['operating_expenses', 'Other expenses', 'مصروفات أخرى'],
        'expense_depreciation' => ['operating_expenses', 'Depreciation', 'الإهلاك'],
    ];

    public function __construct(
        private readonly LedgerBalances $ledger,
        private readonly FinanceMetrics $metrics,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * The lines it can have whatever the company, in the order they are printed and by the key each
     * is found under. A `type:` is asked of {@see kind()}: the statement lists its accounts one by one.
     *
     * @return array<string, array{0: string, 1: string}> key => [label, label in Arabic]
     */
    public static function lines(): array
    {
        $lines = [];

        foreach (self::sections() as $section => [, , $total, $label, $labelAr]) {
            if ($section === self::NOT_KNOWN) {
                continue;
            }

            foreach (self::KINDS as $type => [$of, $kind, $kindAr]) {
                if ($of === $section) {
                    $lines['type:'.$type] = [$kind, $kindAr];
                }
            }

            $lines[$total] = [$label, $labelAr];
            $lines += $section === 'cost_of_sales' ? ['gross_profit' => self::GROSS] : [];
        }

        return $lines + ['net_profit' => self::NET];
    }

    /**
     * What its accounts of one kind come to, as a line of its own, or null where it lists none.
     *
     * Added up from the lines as they stand on it. Where the lines of a section do not come to the
     * total under them, or the statement lists an account of no known kind that may be of this very
     * one, no amount is given.
     */
    public static function kind(Statement $statement, string $type): ?StatementLine
    {
        [$section, $label, $labelAr] = self::KINDS[$type];
        $listed = self::accountsUnder($statement, $section);
        $of = array_filter($listed, static fn (StatementLine $line): bool => str_ends_with($line->key, ':'.$type));
        $untold = array_filter($listed, static fn (StatementLine $line): bool => str_ends_with($line->key, ':')) !== []
            || ($section !== 'income' && self::accountsUnder($statement, self::NOT_KNOWN) !== []);

        if ($of === [] && ! $untold) {
            return null;
        }

        [$note, $noteAr] = match (true) {
            $untold => [
                'The kind of some of the accounts on the statement is not known, so what accounts of this kind come to is not known either.',
                'صنف بعض الحسابات الواردة في القائمة غير معروف، فلا يُعرف ما تبلغه الحسابات من هذا الصنف.',
            ],
            $statement->line('difference:'.$section) !== null => [
                'The accounts on the statement do not come to the total under them, so what accounts of this kind come to is not known.',
                'لا تبلغ الحسابات الواردة في القائمة الإجمالي الذي تحتها، فلا يُعرف ما تبلغه الحسابات من هذا النوع.',
            ],
            default => [null, null],
        };

        return new StatementLine(
            'type:'.$type, StatementLine::TOTAL, $label, $labelAr,
            ['amount' => $note === null ? array_reduce($of, static fn (BigDecimal $sum, StatementLine $line): BigDecimal => $sum->plus($line->amount('amount') ?? 0), BigDecimal::zero()) : null],
            note: $note,
            noteAr: $noteAr,
        );
    }

    /** @return list<StatementLine> */
    private static function accountsUnder(Statement $statement, string $section): array
    {
        $listed = [];
        $under = null;

        foreach ($statement->lines as $line) {
            if ($line->level === StatementLine::HEADING) {
                $under = $line->key;
            } elseif ($line->level === StatementLine::ACCOUNT && $under === 'heading:'.$section) {
                $listed[] = $line;
            }
        }

        return $listed;
    }

    /**
     * The statement without the accounts behind its cost of sales, for a reader who may see what it came
     * to and not what it is made of. The total keeps standing and says which permission the rest takes.
     */
    public static function withoutCostOfSalesInDetail(Statement $statement, User $reader): Statement
    {
        $closed = array_map(static fn (StatementLine $line): string => $line->key, self::accountsUnder($statement, 'cost_of_sales'));

        if ($closed === []) {
            return $statement;
        }

        [$needs, $needsAr] = MissingPermission::said(Permissions::FINANCE_VIEW_COST_OF_SALES, $reader);
        $lines = [];

        foreach ($statement->lines as $line) {
            if (in_array($line->key, [...$closed, 'difference:cost_of_sales'], true)) {
                continue;
            }

            $lines[] = $line->key !== 'cost_of_sales' ? $line : new StatementLine(
                $line->key, $line->level, $line->label, $line->labelAr, $line->amounts, $line->account, $line->accountOdooId,
                note: trim($line->note.' '.__('ledger.cost_of_sales_closed', locale: 'en').' '.$needs),
                noteAr: trim($line->noteAr.' '.__('ledger.cost_of_sales_closed', locale: 'ar').' '.$needsAr),
                isEstimate: $line->isEstimate,
            );
        }

        return new Statement(
            $statement->kind, $statement->companyId, $statement->company, $statement->currency,
            $statement->from, $statement->to, $statement->columns, $lines, $statement->withheldBecause,
        );
    }

    /**
     * The statement without the accounts of owners and loans, such as the interest on a loan, for a reader
     * who may not open those. One line stands in their place, says so and gives no amount. The totals they
     * are part of stay what they are.
     *
     * @param  array<int, ?string>  $closed  the code of each of those accounts, by Odoo's own id
     */
    public static function withoutSensitiveAccounts(Statement $statement, array $closed, User $reader): Statement
    {
        $isClosed = static fn (StatementLine $line): bool => $line->level === StatementLine::ACCOUNT && ($line->accountOdooId === null
            // A line of the books that names its account by the code alone.
            ? $line->account !== null && in_array($line->account, $closed, true)
            : array_key_exists($line->accountOdooId, $closed));

        if (! array_any($statement->lines, $isClosed)) {
            return $statement;
        }

        [$needs, $needsAr] = MissingPermission::said(Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS, $reader);
        $name = LedgerDisclosure::segments()['owners'];
        [$lines, $under, $said] = [[], '', []];

        foreach ($statement->lines as $line) {
            $under = $line->level === StatementLine::HEADING ? $line->key : $under;

            if (! $isClosed($line)) {
                $lines[] = $line;
            } elseif (! isset($said[$under])) {
                $said[$under] = true;
                $lines[] = new StatementLine(
                    'closed:'.$under, StatementLine::ACCOUNT, $name['label'], $name['label_ar'],
                    note: __('ledger.sensitive_accounts_closed', locale: 'en').' '.$needs, noteAr: __('ledger.sensitive_accounts_closed', locale: 'ar').' '.$needsAr,
                );
            }
        }

        return new Statement(
            $statement->kind, $statement->companyId, $statement->company, $statement->currency,
            $statement->from, $statement->to, $statement->columns, $lines, $statement->withheldBecause,
        );
    }

    public function for(Company $company, string $from, string $to): Statement
    {
        $books = StatementBooks::of($company, $from, $to, balances: false);

        if ($books->problem !== null) {
            return $books->withheld('profit_and_loss', $from, $to, self::COLUMNS);
        }

        $range = DateRange::of($from, $to);
        $before = self::comparable($range);
        $priorBooks = StatementBooks::of($company, $before->startDate(), $before->endDate(), balances: false);
        $priorKnown = $priorBooks->problem === null && $priorBooks->currency === $books->currency;

        $current = $this->totals($company, $range, (string) $books->currency);
        $prior = $priorKnown ? $this->totals($company, $before, (string) $books->currency) : [];

        $now = $this->byAccount($company, $range);
        $then = $priorKnown ? $this->byAccount($company, $before) : [];

        $lines = [];

        foreach (self::sections() as $section => [$heading, $headingAr, $total, $label, $labelAr]) {
            $accounts = self::accountsOf($section, $now, $then);

            // Nearly every company has none, and is not shown an empty heading for them.
            if ($section === self::NOT_KNOWN && $accounts === []) {
                continue;
            }

            $lines[] = new StatementLine('heading:'.$section, StatementLine::HEADING, $heading, $headingAr);
            $listed = BigDecimal::zero();

            foreach ($accounts as $key => $account) {
                $amount = isset($now[$key]) ? self::signed($now[$key]) : BigDecimal::zero();
                $listed = $listed->plus($amount);
                $lines[] = Accounts::line($account, [
                    'amount' => $amount,
                    'prior' => $priorKnown ? (isset($then[$key]) ? self::signed($then[$key]) : BigDecimal::zero()) : null,
                ]);
            }

            $lines[] = self::total($total, $label, $labelAr, $current[$total], $prior[$total] ?? null);

            $stated = self::figure($current[$total]);

            if ($stated !== null && ! $stated->isEqualTo($listed)) {
                $lines[] = new StatementLine(
                    'difference:'.$section, StatementLine::TOTAL,
                    'Not accounted for by the accounts above', 'غير مفسَّر بالحسابات أعلاه',
                    ['amount' => $stated->minus($listed), 'prior' => null],
                );
            }

            if ($section === 'cost_of_sales') {
                $lines[] = self::total('gross_profit', ...self::GROSS, metric: $current['gross_profit'], prior: $prior['gross_profit'] ?? null);
            }
        }

        $lines[] = self::total('net_profit', ...self::NET, metric: $current['net_profit'], prior: $prior['net_profit'] ?? null);

        $lines[] = new StatementLine(
            'compared_with', StatementLine::MEMO,
            'Compared with '.PeriodName::between($before->startDate(), $before->endDate(), 'en', within: true),
            'المقارنة مع '.PeriodName::between($before->startDate(), $before->endDate(), 'ar', within: true),
            note: $priorKnown ? null : ($priorBooks->problem['en'] ?? 'The books were kept in another currency then.'),
            noteAr: $priorKnown ? null : ($priorBooks->problem['ar'] ?? 'كانت الدفاتر ممسوكة بعملة أخرى حينها.'),
        );

        return $books->drawn('profit_and_loss', $from, $to, self::COLUMNS, $lines);
    }

    /**
     * The span to stand beside this one: the same number of whole months where the span is made of
     * whole months, and otherwise as many days ending the day before.
     *
     * Thirty days before a thirty-day November is mostly October and a day of September, and nobody
     * reading a statement would call that the month before.
     */
    public static function comparable(DateRange $range): DateRange
    {
        $start = CarbonImmutable::parse($range->startDate());
        $end = CarbonImmutable::parse($range->endDate());

        if ($start->day !== 1 || ! $end->isSameDay($end->endOfMonth())) {
            return $range->previous();
        }

        $months = ($end->year - $start->year) * 12 + $end->month - $start->month + 1;

        return DateRange::of($start->subMonthsNoOverflow($months)->toDateString(), $start->subDay()->toDateString());
    }

    /** @return array<string, Metric> */
    private function totals(Company $company, DateRange $range, string $currency): array
    {
        $context = MetricContext::from($this->companies, $range, $currency)->withCompanies([(int) $company->id]);

        return [
            'revenue' => $this->metrics->ledgerRevenue($context),
            'cost_of_sales' => $this->metrics->costOfSales($context),
            'gross_profit' => $this->metrics->grossProfit($context),
            'operating_expenses' => $this->metrics->operatingExpenses($context),
            'unclassified_expenses' => $this->metrics->unclassifiedExpenses($context),
            'net_profit' => $this->metrics->netProfit($context),
        ];
    }

    /** @return array<string, AccountBalance> */
    private function byAccount(Company $company, DateRange $range): array
    {
        $accounts = [];

        foreach ($this->ledger->accounts((int) $company->id, $range->startDate(), $range->endDate()) as $account) {
            if (Accounts::isResult($account) && $account->lines > 0) {
                $accounts[$account->accountOdooId.'|'.$account->code.'|'.$account->type] = $account;
            }
        }

        return $accounts;
    }

    /**
     * The accounts of one section in either span, in chart order.
     *
     * @param  array<string, AccountBalance>  $now
     * @param  array<string, AccountBalance>  $then
     * @return array<string, AccountBalance>
     */
    private static function accountsOf(string $section, array $now, array $then): array
    {
        $both = array_filter(
            $now + $then,
            static fn (AccountBalance $account): bool => self::sectionOf($account) === $section,
        );

        uasort($both, static fn (AccountBalance $a, AccountBalance $b): int => [$a->code, $a->accountOdooId] <=> [$b->code, $b->accountOdooId]);

        return $both;
    }

    private static function sectionOf(AccountBalance $account): string
    {
        return match (true) {
            $account->group === 'income' => 'income',
            in_array($account->type, AccountingEntryLine::COGS_TYPES, true) => 'cost_of_sales',
            $account->type === null => self::NOT_KNOWN,
            default => 'operating_expenses',
        };
    }

    /** Income reads credit less debit, a cost debit less credit, so both print positive. */
    private static function signed(AccountBalance $account): BigDecimal
    {
        return $account->group === 'income' ? $account->movement()->negated() : $account->movement();
    }

    private static function figure(Metric $metric): ?BigDecimal
    {
        return $metric->money()?->amount;
    }

    /**
     * One of the finance screen's figures, with the reason where there is none, or what it rests on
     * where it is an estimate.
     *
     * The words are the figure's own. Where only the span before is missing its figure or has an
     * estimate for one, the note says it is that one, so it is not read as being about the number
     * beside it.
     */
    private static function total(string $key, string $label, string $labelAr, Metric $metric, ?Metric $prior): StatementLine
    {
        [$ofPrior, $said] = match (true) {
            ! $metric->isAvailable() => [false, self::why($metric)],
            $prior !== null && ! $prior->isAvailable() => [true, self::why($prior)],
            $metric->isEstimated() => [false, self::why($metric)],
            $prior?->isEstimated() === true => [true, self::why($prior)],
            default => [false, null],
        };

        return new StatementLine(
            $key,
            StatementLine::TOTAL,
            $label,
            $labelAr,
            ['amount' => self::figure($metric), 'prior' => $prior === null ? null : self::figure($prior)],
            note: $said === null ? null : ($ofPrior ? 'Period before: ' : '').$said['en'],
            noteAr: $said === null ? null : ($ofPrior ? 'الفترة السابقة: ' : '').$said['ar'],
            isEstimate: $metric->isEstimated(),
        );
    }

    /** @return array{en: string, ar: string} */
    private static function why(Metric $metric): array
    {
        $said = $metric->jsonSerialize();

        return $metric->isEstimated()
            ? ['en' => (string) $metric->basis, 'ar' => (string) ($metric->basisAr ?? $metric->basis)]
            : ['en' => (string) $said['detail'], 'ar' => (string) $said['detail_ar']];
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    private static function sections(): array
    {
        return [
            'income' => ['Income', 'الإيرادات', 'revenue', 'Total income', 'إجمالي الإيرادات'],
            'cost_of_sales' => ['Cost of sales', 'تكلفة المبيعات', 'cost_of_sales', 'Total cost of sales', 'إجمالي تكلفة المبيعات'],
            'operating_expenses' => ['Operating expenses', 'المصروفات التشغيلية', 'operating_expenses', 'Total operating expenses', 'إجمالي المصروفات التشغيلية'],
            self::NOT_KNOWN => ['Expenses of a kind not known', 'مصروفات غير معروفة الصنف', 'unclassified_expenses', 'Total expenses of a kind not known', 'إجمالي المصروفات غير معروفة الصنف'],
        ];
    }
}
