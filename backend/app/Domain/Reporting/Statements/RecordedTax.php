<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What one company's books recorded about tax over a span, as five separate figures.
 *
 * Every one of them is read from what Odoo posted. None applies a rule or says what the law asks
 * for: that is the modelled side, and it is worked out somewhere else.
 *
 * The accounts that hold tax are not guessed from a name or a code. They are the accounts Odoo
 * posted the documents' own tax lines to.
 */
final class RecordedTax
{
    /** Tax on the sales documents posted in the span, credit notes taken off. */
    public const CHARGED = 'charged';

    /** The part of that which customers had settled by the last day. */
    public const COLLECTED = 'collected';

    /** Tax on the purchase documents posted in the span. */
    public const RECOVERABLE = 'recoverable';

    /** What left the bank or the cash box against the tax accounts. */
    public const PAID = 'paid';

    /** What the tax accounts still held on the last day. */
    public const OUTSTANDING = 'outstanding';

    /** @var list<string> */
    public const FIGURES = [self::CHARGED, self::COLLECTED, self::RECOVERABLE, self::PAID, self::OUTSTANDING];

    /**
     * @return array{
     *     currency: ?string,
     *     figures: array<string, Metric>,
     *     accounts: list<array{account: int, code: ?string, name: ?string, balance: string}>
     * }
     */
    public function of(Company $company, string $from, string $to): array
    {
        $books = StatementBooks::of($company, $from, $to, balances: false);

        if ($books->problem !== null) {
            return [
                'currency' => null,
                'figures' => array_fill_keys(self::FIGURES, $books->unavailable()),
                'accounts' => [],
            ];
        }

        $currency = (string) $books->currency;
        $accounts = $this->accounts($company, $to);
        $wholeLife = StatementBooks::of($company, $from, $to, balances: true);
        $short = self::documentsMissing($company, $from);

        return [
            'currency' => $currency,
            'figures' => [
                self::CHARGED => $short ?? $this->onDocuments($company, $from, $to, Invoice::CUSTOMER_TYPES, $currency),
                self::COLLECTED => $short ?? $this->collected($company, $from, $to, $currency),
                self::RECOVERABLE => $short ?? $this->onDocuments($company, $from, $to, Invoice::SUPPLIER_TYPES, $currency),
                self::PAID => $this->paid($company, array_keys($accounts), $from, $to, $currency),
                self::OUTSTANDING => match (true) {
                    $accounts === [] => self::noTaxAccount(),
                    $wholeLife->problem !== null => $wholeLife->unavailable(),
                    default => Metric::ok(Money::of(self::total($accounts), $currency), ['accounts' => count($accounts)]),
                },
            ],
            'accounts' => $wholeLife->problem === null ? array_values($accounts) : [],
        ];
    }

    /**
     * The refusal, where the documents have not been read back to the day the span starts.
     *
     * The ledger and the documents are two steps of a reading, and one can be finished while the
     * other is still on its way back.
     */
    public static function documentsMissing(Company $company, string $from): ?Metric
    {
        $heldFrom = HistoricalCoverage::readBackTo(['invoices', 'invoice_taxes'], [(int) $company->id]);

        if ($heldFrom === null || ! CarbonImmutable::parse($from, BusinessTime::zone())->startOfDay()->lessThan($heldFrom)) {
            return null;
        }

        $day = $heldFrom->toDateString();

        return Metric::unavailable(
            Unavailable::BEFORE_COVERAGE,
            'The tax on this company\'s documents has only been read back to '.PeriodName::day($day, 'en').', so part of this period is missing.',
            ['held_from' => $day],
            'لم تُقرأ الضريبة على مستندات هذه الشركة إلا رجوعاً إلى '.PeriodName::day($day, 'ar').'، فجزء من هذه الفترة ناقص.',
        );
    }

    /**
     * The refusal, where a document says it charged tax and none of its tax lines is held.
     *
     * Tax lines arrive in a sync step of their own, which can fail while the documents land. What
     * is held then adds up to less than was charged, and to nought where nothing arrived.
     *
     * @param  list<string>  $types
     */
    public static function linesMissing(Company $company, string $from, string $to, array $types): ?Metric
    {
        $documents = DB::table('invoices as i')
            ->where('i.company_id', $company->id)
            ->whereNull('i.removed_at')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', $types)
            ->whereBetween('i.invoice_date', [$from, $to])
            ->where('i.amount_tax', '!=', 0)
            ->whereNotExists(static fn ($lines) => $lines
                ->from('invoice_taxes as t')
                ->whereColumn('t.invoice_id', 'i.id')
                ->whereNull('t.removed_at'))
            ->count();

        return $documents === 0 ? null : Metric::unavailable(
            Unavailable::TAX_LINES_NOT_MIRRORED,
            'Documents of this period that charged tax and whose tax lines are missing: '.$documents.'.',
            ['documents' => $documents],
            'مستندات هذه الفترة التي حُمِّلت ضريبة وسطورها الضريبية ناقصة: '.$documents.'.',
        );
    }

    /** @param  list<string>  $types */
    private function onDocuments(Company $company, string $from, string $to, array $types, string $currency): Metric
    {
        if (! Freshness::hasEverSynced(['invoice_taxes'], [(int) $company->id])) {
            return self::taxesNeverRead();
        }

        $short = self::linesMissing($company, $from, $to, $types);

        if ($short !== null) {
            return $short;
        }

        $rows = $this->taxLines($company, $from, $to, $types)
            ->selectRaw('coalesce(t.company_currency_code, t.currency_code) as code')
            ->selectRaw('sum(t.tax_amount_company * t.sign) as amount, count(distinct t.invoice_id) as documents')
            ->groupBy('code')
            ->get();

        $amount = BigDecimal::zero();
        $documents = 0;

        foreach ($rows as $row) {
            if (strtoupper((string) $row->code) !== $currency) {
                return Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    'Part of this tax is recorded in '.$row->code.' and these books are kept in '.$currency.'.',
                    [],
                    'جزء من هذه الضريبة مسجَّل بعملة '.$row->code.' والدفاتر ممسوكة بعملة '.$currency.'.',
                );
            }

            $amount = $amount->plus((string) $row->amount);
            $documents += (int) $row->documents;
        }

        return Metric::ok(Money::of($amount, $currency), ['documents' => $documents]);
    }

    /**
     * Each document's tax in the proportion its receivable had been settled by the last day.
     *
     * A share and not a record: Odoo matches a payment to a document, never to the tax inside it.
     * So it is an estimate, and says how it was reached.
     */
    private function collected(Company $company, string $from, string $to, string $currency): Metric
    {
        foreach (['invoice_taxes', 'reconciliations'] as $step) {
            if (! Freshness::hasEverSynced([$step], [(int) $company->id])) {
                return $step === 'invoice_taxes' ? self::taxesNeverRead() : Metric::unavailable(
                    Unavailable::NEVER_SYNCED,
                    'Which invoices have been paid has never been read from Odoo.',
                    [],
                    'لم تُقرأ من أودو قط الفواتير التي سُدِّدت.',
                );
            }
        }

        $short = self::linesMissing($company, $from, $to, Invoice::CUSTOMER_TYPES);

        if ($short !== null) {
            return $short;
        }

        $asOf = "'".CarbonImmutable::parse($to)->toDateString()."'::date";
        $residual = AccountingEntryLine::residualAsOfSql($asOf, AccountingEntryLine::RECONCILED_ALIAS);

        $receivable = AccountingEntryLine::joinReconciledUpTo(DB::table('accounting_entry_lines'), $asOf, companyIds: [(int) $company->id])
            ->where('accounting_entry_lines.company_id', $company->id)
            ->where('accounting_entry_lines.move_state', 'posted')
            ->whereNull('accounting_entry_lines.removed_at')
            ->where('accounting_entry_lines.account_type', AccountingEntryLine::RECEIVABLE_TYPE)
            ->whereNotNull('accounting_entry_lines.invoice_id')
            ->groupBy('accounting_entry_lines.invoice_id')
            ->selectRaw('accounting_entry_lines.invoice_id, sum(accounting_entry_lines.balance) as owed, sum('.$residual.') as open');

        $documents = $this->taxLines($company, $from, $to, Invoice::CUSTOMER_TYPES)
            ->leftJoinSub($receivable, 'r', 'r.invoice_id', '=', 't.invoice_id')
            ->groupBy('t.invoice_id', 'r.owed', 'r.open')
            ->orderBy('t.invoice_id')
            ->selectRaw('t.invoice_id, sum(t.tax_amount_company * t.sign) as tax, r.owed, r.open')
            ->cursor();

        $collected = BigDecimal::zero();
        $unknown = 0;

        foreach ($documents as $document) {
            $owed = $document->owed === null ? null : BigDecimal::of((string) $document->owed);

            if ($owed === null || $owed->isZero()) {
                $unknown++;

                continue;
            }

            $collected = $collected->plus(
                BigDecimal::of((string) $document->tax)
                    ->multipliedBy($owed->minus((string) $document->open))
                    ->dividedBy($owed, 6, RoundingMode::HalfUp),
            );
        }

        return Metric::estimated(
            Money::of($collected, $currency),
            'Each invoice\'s tax, in the share of it that had been paid by '.PeriodName::day($to, 'en').'.'
                .($unknown > 0 ? ' Documents with nothing owed on them in the ledger are left out: '.$unknown.'.' : ''),
            ['documents_left_out' => $unknown],
            'ضريبة كل فاتورة بقدر ما سُدِّد منها حتى '.PeriodName::day($to, 'ar').'.'
                .($unknown > 0 ? ' واستُبعدت المستندات التي لا يظهر عليها مستحق في دفتر الأستاذ، وعددها '.$unknown.'.' : ''),
        );
    }

    /** @param  list<int>  $accounts */
    private function paid(Company $company, array $accounts, string $from, string $to, string $currency): Metric
    {
        if ($accounts === []) {
            return self::noTaxAccount();
        }

        $row = DB::table('accounting_entry_lines as l')
            ->where('l.company_id', $company->id)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereNull('l.invoice_id')
            ->whereIn('l.account_odoo_id', $accounts)
            ->where('l.date', '<=', $to)
            ->leftJoinSub(
                // Once per entry, so an entry with two bank lines does not count its tax line twice.
                DB::table('accounting_entry_lines')
                    ->where('company_id', $company->id)
                    ->whereNull('removed_at')
                    ->whereIn('account_type', AccountingEntryLine::LIQUIDITY_TYPES)
                    ->distinct()
                    ->select('odoo_connection_id', 'move_odoo_id'),
                'c',
                static fn ($join) => $join->on('c.odoo_connection_id', '=', 'l.odoo_connection_id')->on('c.move_odoo_id', '=', 'l.move_odoo_id'),
            )
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where c.move_odoo_id is not null and l.date >= ?), 0) as paid', [$from])
            ->selectRaw('count(distinct l.move_odoo_id) filter (where c.move_odoo_id is null) as other_entries')
            ->first();

        $others = (int) ($row->other_entries ?? 0);

        if ($others > 0) {
            // Once a closing entry has carried the balance to another account, the payment is made
            // from there, and a nought here would say that nothing was paid.
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Entries that are neither documents nor payments have moved the tax accounts ('.$others.'), so what was paid to an authority cannot be told from them.',
                ['other_entries' => $others],
                'حرّكت حسابات الضريبة قيودٌ ليست مستندات ولا مدفوعات، وعددها '.$others.'، فلا يُعرف منها ما دُفع إلى الجهة الضريبية.',
            );
        }

        return Metric::ok(Money::of((string) ($row->paid ?? '0'), $currency));
    }

    /**
     * The accounts the documents' tax lines were posted to, with what each held on the last day.
     *
     * @return array<int, array{account: int, code: ?string, name: ?string, balance: string}>
     */
    private function accounts(Company $company, string $to): array
    {
        $held = DB::table('accounting_entry_lines as l')
            ->join('invoice_taxes as t', static fn ($join) => $join
                ->on('t.odoo_connection_id', '=', 'l.odoo_connection_id')
                ->on('t.odoo_id', '=', 'l.odoo_id'))
            ->where('l.company_id', $company->id)
            ->whereNull('l.removed_at')
            ->whereNotNull('l.account_odoo_id')
            ->distinct()
            ->pluck('l.account_odoo_id')
            ->all();

        if ($held === []) {
            return [];
        }

        $accounts = [];

        $rows = DB::table('accounting_entry_lines as l')
            ->leftJoin('accounting_accounts as a', static fn ($join) => $join
                ->on('a.odoo_connection_id', '=', 'l.odoo_connection_id')
                ->on('a.odoo_id', '=', 'l.account_odoo_id'))
            ->where('l.company_id', $company->id)
            ->where('l.move_state', 'posted')
            ->whereNull('l.removed_at')
            ->whereIn('l.account_odoo_id', $held)
            ->where('l.date', '<=', $to)
            ->groupBy('l.account_odoo_id')
            ->orderByRaw('min(coalesce(a.code, l.account_code))')
            ->selectRaw('l.account_odoo_id as account, min(coalesce(a.code, l.account_code)) as code, min(a.name) as name')
            ->selectRaw('sum(l.credit - l.debit) as balance')
            ->get();

        foreach ($rows as $row) {
            $accounts[(int) $row->account] = [
                'account' => (int) $row->account,
                'code' => $row->code,
                'name' => $row->name,
                'balance' => (string) BigDecimal::of((string) $row->balance),
            ];
        }

        return $accounts;
    }

    /** @param  list<string>  $types */
    private function taxLines(Company $company, string $from, string $to, array $types): Builder
    {
        return DB::table('invoice_taxes as t')
            ->where('t.company_id', $company->id)
            ->whereNull('t.removed_at')
            ->whereIn('t.move_type', $types)
            ->where('t.move_state', 'posted')
            ->whereBetween('t.invoice_date', [$from, $to]);
    }

    /** @param  array<int, array{balance: string}>  $accounts */
    private static function total(array $accounts): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($accounts as $account) {
            $total = $total->plus($account['balance']);
        }

        return $total;
    }

    private static function taxesNeverRead(): Metric
    {
        return Metric::unavailable(
            Unavailable::NEVER_SYNCED,
            'The tax on this company\'s documents has never been read from Odoo.',
            [],
            'لم تُقرأ من أودو قط الضريبة المسجَّلة على مستندات هذه الشركة.',
        );
    }

    private static function noTaxAccount(): Metric
    {
        return Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'No document in these books carries tax, so no account is known to hold it.',
            [],
            'لا يحمل أي مستند في هذه الدفاتر ضريبة، فلا يُعرف حساب مخصَّص لها.',
        );
    }
}
