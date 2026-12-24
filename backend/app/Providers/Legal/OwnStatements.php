<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\EntriesRead;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Domain\Reporting\Statements\BalanceSheet;
use App\Domain\Reporting\Statements\CashMovement;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Reporting\Statements\ProfitAndLoss;
use App\Domain\Reporting\Statements\Statement;
use App\Domain\Reporting\Statements\StatementLine;
use App\Domain\Reporting\Statements\TrialBalance;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/**
 * The statements of a company that is not on Odoo, out of the entries of its own books.
 *
 * An entry says which of five kinds its account is and nothing finer, so a cost of what was sold is not
 * told from any other expense, and no account is known to be a bank. A statement needs every month it
 * is about. Where nobody said anything of one it is not drawn, and it names the month.
 *
 * Here because a statement is the reporting module's and the entries are the legal one's.
 */
final class OwnStatements
{
    /** The line that says how far these books are known to be complete. It is not there once they are approved. */
    public const HOW_COMPLETE = 'how_complete';

    /** Assets hold debits, the other two credits. */
    private const SIDES = ['asset' => ['assets', 1], 'liability' => ['liabilities', -1], 'equity' => ['equity', -1]];

    public function of(string $kind, LegalEntity $entity, string $from, string $to): Statement
    {
        $columns = match ($kind) {
            FinancialStatements::TRIAL_BALANCE => TrialBalance::COLUMNS,
            FinancialStatements::BALANCE_SHEET => BalanceSheet::COLUMNS,
            FinancialStatements::PROFIT_AND_LOSS => ProfitAndLoss::COLUMNS,
            FinancialStatements::CASH_FLOW => CashMovement::COLUMNS,
            default => throw new \InvalidArgumentException("Unknown statement '{$kind}'."),
        };
        $currency = OwnBooks::currencyOf($entity);
        $first = OwnBooks::firstDay($entity);
        $why = $this->whyNot($kind, $entity, $currency, $first, $from, $to);

        return new Statement(
            $kind, Book::ofEntity($entity)->key(), $entity->displayName(), $currency, $from, $to, $columns,
            $why !== null ? [] : [...match ($kind) {
                FinancialStatements::TRIAL_BALANCE => $this->trialBalance($entity, (string) $first, $from, $to),
                FinancialStatements::BALANCE_SHEET => $this->balanceSheet($entity, (string) $first, $from, $to),
                default => $this->profitAndLoss($entity, (string) $currency, $from, $to),
            }, ...self::howComplete(OwnBooks::over($entity, $kind === FinancialStatements::BALANCE_SHEET ? (string) $first : $from, $to))],
            $why === null ? null : ['reason' => (string) $why->reason, 'en' => (string) $why->detail, 'ar' => (string) $why->detailAr],
        );
    }

    /** What these entries come to on one line of a statement, or why they do not say. */
    public static function figure(Statement $statement, string $line): Metric
    {
        $held = $statement->line($line);

        return match (true) {
            $statement->withheldBecause !== null => Metric::missing($statement->withheldBecause['reason'], $statement->withheldBecause['en'], $statement->withheldBecause['ar']),
            // A line these statements do not have splits the expenses by what they were for, or tells one kind of account from another.
            $held === null => OwnBooks::doNotSay(in_array($line, ['cost_of_sales', 'gross_profit'], true) ? OwnBooks::COSTS : OwnBooks::KINDS),
            // A statement of books nobody has approved as complete says so on itself, and so does a figure off it.
            ($open = $statement->line(self::HOW_COMPLETE)) !== null => Metric::estimated(
                Money::of((string) $held->amount('amount'), (string) $statement->currency), (string) $open->note, [], (string) $open->noteAr,
            ),
            default => Metric::ok(Money::of((string) $held->amount('amount'), (string) $statement->currency)),
        };
    }

    /** @return list<StatementLine> what has to be known before the lines above are taken for the last word */
    private static function howComplete(?EntriesRead $read): array
    {
        return $read === null || $read->isApproved() ? [] : [new StatementLine(
            self::HOW_COMPLETE, StatementLine::MEMO,
            (string) __('legal_books.completeness.states.'.$read->state(), [], 'en'), (string) __('legal_books.completeness.states.'.$read->state(), [], 'ar'),
            note: $read->saidOfTheState('en'), noteAr: $read->saidOfTheState('ar'),
        )];
    }

    private function whyNot(string $kind, LegalEntity $entity, ?string $currency, ?string $first, string $from, string $to): ?Metric
    {
        $read = OwnBooks::over($entity, $from, $to);

        if ($kind === FinancialStatements::CASH_FLOW) {
            return OwnBooks::doNotSay(OwnBooks::JOURNALS);
        }

        if ($read === null) {
            return EntityBooks::whyThereAreNone();
        }

        if ($currency === null || ! OwnBooks::areAllIn($entity, $currency, $to)) {
            return self::because(Unavailable::MISSING_EXCHANGE_RATE, 'one_currency');
        }

        if ($kind === FinancialStatements::PROFIT_AND_LOSS) {
            return $read->whyNoResult();
        }

        if ($first === null || $first > $to) {
            return self::because(Unavailable::MONTHS_WITHOUT_ENTRIES, 'nothing_by', ['day' => $to]);
        }

        // A balance is made of everything since the books began, and what went through an account only
        // of these days.
        $since = $kind === FinancialStatements::BALANCE_SHEET ? $this->sinceTheyBegan($entity, $first, $to) : $read;

        return $since === null || $since->hasSomethingInEveryMonth() ? null : $since->whyNotWhole();
    }

    private function sinceTheyBegan(LegalEntity $entity, string $first, string $to): ?EntriesRead
    {
        return OwnBooks::over($entity, $first, $to);
    }

    /** @return list<StatementLine> */
    private function trialBalance(LegalEntity $entity, string $first, string $from, string $to): array
    {
        $carried = $this->sinceTheyBegan($entity, $first, $to);
        $isCarried = $carried === null || $carried->hasSomethingInEveryMonth();
        $lines = [];
        $totals = array_fill_keys(TrialBalance::COLUMNS, BigDecimal::zero());

        foreach (OwnBooks::balances($entity, $from, $to) as $account) {
            $amounts = array_intersect_key($account, $totals);

            foreach ($amounts as $column => $amount) {
                $totals[$column] = $totals[$column]->plus($amount);
            }

            $lines[] = self::account($account, $isCarried ? $amounts : ['opening' => null, 'closing' => null] + $amounts);
        }

        $unequal = ! $totals['debit']->isEqualTo($totals['credit']) || ($isCarried && ! $totals['closing']->isZero());
        $lines[] = self::line('total', StatementLine::TOTAL, 'total', $isCarried ? $totals : ['opening' => null, 'closing' => null] + $totals);

        if ($unequal) {
            $over = $totals['debit']->minus($totals['credit']);
            $lines[] = self::line('difference', StatementLine::TOTAL, 'difference', [
                'opening' => $isCarried ? $totals['opening'] : null,
                'debit' => $over->isPositive() ? $over : null,
                'credit' => $over->isNegative() ? $over->negated() : null,
                'closing' => $isCarried ? $totals['closing'] : null,
            ], 'difference_note');
        }

        return [...$lines, ...($isCarried ? $this->since($entity, $first) : [new StatementLine(
            'carried', StatementLine::MEMO, self::say('carried_unknown', 'en'), self::say('carried_unknown', 'ar'),
            note: $carried->saidOfTheRest('en'), noteAr: $carried->saidOfTheRest('ar'),
        )]), $this->source()];
    }

    /** @return list<StatementLine> */
    private function balanceSheet(LegalEntity $entity, string $first, string $from, string $to): array
    {
        $accounts = OwnBooks::balances($entity, $from, $to);
        $lines = [];
        $totals = [];

        foreach (self::SIDES as $type => [$side, $sign]) {
            $lines[] = self::line($side, StatementLine::HEADING, $side);
            $total = BigDecimal::zero();

            foreach ($accounts as $account) {
                if ($account['type'] === $type && ! $account['closing']->isZero()) {
                    $amount = $account['closing']->multipliedBy($sign);
                    $total = $total->plus($amount);
                    $lines[] = self::account($account, ['amount' => $amount]);
                }
            }

            if ($type === 'equity') {
                // Income less expenses, which is what a credit less a debit is on both.
                $before = self::resultOf($accounts, static fn (array $one): BigDecimal => $one['opening']->negated());
                $during = self::resultOf($accounts, static fn (array $one): BigDecimal => $one['credit']->minus($one['debit']));
                $lines[] = self::line('result_before', StatementLine::ACCOUNT, 'result_before', ['amount' => $before]);
                $lines[] = self::line('result_of_period', StatementLine::ACCOUNT, 'result_of_period', ['amount' => $during]);
                $total = $total->plus($before)->plus($during);
            }

            $totals[$side] = $total;
            $lines[] = self::line('total:'.$side, StatementLine::TOTAL, 'total_'.$side, ['amount' => $total]);
        }

        $claims = $totals['liabilities']->plus($totals['equity']);
        $lines[] = self::line('total:liabilities_and_equity', StatementLine::TOTAL, 'claims', ['amount' => $claims]);
        $difference = $totals['assets']->minus($claims);

        if (! $difference->isZero()) {
            $lines[] = self::line('difference', StatementLine::TOTAL, 'difference', ['amount' => $difference], 'difference_note');
        }

        return [...$lines, ...$this->since($entity, $first), $this->source()];
    }

    /** @return list<StatementLine> */
    private function profitAndLoss(LegalEntity $entity, string $currency, string $from, string $to): array
    {
        $before = ProfitAndLoss::comparable(DateRange::of($from, $to));
        $prior = OwnBooks::over($entity, $before->startDate(), $before->endDate());
        $isKnown = $prior !== null && $prior->whyNoResult() === null && OwnBooks::areAllIn($entity, $currency, $before->endDate());

        $now = self::results(OwnBooks::balances($entity, $from, $to));
        $then = $isKnown ? self::results(OwnBooks::balances($entity, $before->startDate(), $before->endDate())) : [];
        $lines = [];
        $came = [];

        foreach (['income' => ['income', 1, 'revenue', 'total_income'], 'expense' => ['expenses', -1, 'expenses', 'total_expenses']] as $type => [$heading, $sign, $key, $total]) {
            $lines[] = self::line('heading:'.$heading, StatementLine::HEADING, $heading);
            $sums = ['amount' => BigDecimal::zero(), 'prior' => BigDecimal::zero()];

            foreach ($now + $then as $name => $account) {
                if ($account['type'] !== $type) {
                    continue;
                }

                $amounts = [];

                foreach (['amount' => $now[$name] ?? null, 'prior' => $then[$name] ?? null] as $column => $one) {
                    $amounts[$column] = $one === null ? BigDecimal::zero() : $one['credit']->minus($one['debit'])->multipliedBy($sign);
                    $sums[$column] = $sums[$column]->plus($amounts[$column]);
                }

                $lines[] = self::account($account, $isKnown ? $amounts : ['prior' => null] + $amounts);
            }

            $came[$type] = $sums;
            $lines[] = self::line($key, StatementLine::TOTAL, $total, $isKnown ? $sums : ['prior' => null] + $sums);
        }

        $lines[] = self::line('net_profit', StatementLine::TOTAL, 'net_profit', [
            'amount' => $came['income']['amount']->minus($came['expense']['amount']),
            'prior' => $isKnown ? $came['income']['prior']->minus($came['expense']['prior']) : null,
        ]);

        $period = static fn (string $locale): array => ['period' => PeriodName::between($before->startDate(), $before->endDate(), $locale, within: true)];

        return [...$lines, new StatementLine(
            'compared_with', StatementLine::MEMO, self::say('compared_with', 'en', $period('en')), self::say('compared_with', 'ar', $period('ar')),
            note: $isKnown ? null : self::say('not_compared', 'en'), noteAr: $isKnown ? null : self::say('not_compared', 'ar'),
        ), $this->source()];
    }

    // ---------------------------------------------------------------- lines

    /**
     * Where the books begin after the company did, or nobody said when that was: what came before them is
     * not in them unless somebody booked it.
     *
     * @return list<StatementLine>
     */
    private function since(LegalEntity $entity, string $first): array
    {
        $formed = $entity->formation_date?->toDateString();

        return $formed !== null && substr($formed, 0, 7) >= substr($first, 0, 7) ? [] : [new StatementLine(
            'since', StatementLine::MEMO,
            self::say('since', 'en', ['day' => PeriodName::day($first, 'en')]), self::say('since', 'ar', ['day' => PeriodName::day($first, 'ar')]),
            note: self::say('since_note', 'en'), noteAr: self::say('since_note', 'ar'),
        )];
    }

    private function source(): StatementLine
    {
        return self::line('source', StatementLine::MEMO, 'entries_only');
    }

    /** @param  array<string, mixed>  $account @param  array<string, BigDecimal|null>  $amounts */
    private static function account(array $account, array $amounts): StatementLine
    {
        return new StatementLine('account:'.$account['account'], StatementLine::ACCOUNT, $account['name'], $account['name'], $amounts, account: $account['code']);
    }

    /** @param  array<string, BigDecimal|null>  $amounts */
    private static function line(string $key, string $level, string $words, array $amounts = [], ?string $note = null): StatementLine
    {
        return new StatementLine(
            $key, $level, self::say($words, 'en'), self::say($words, 'ar'), $amounts,
            note: $note === null ? null : self::say($note, 'en'), noteAr: $note === null ? null : self::say($note, 'ar'),
        );
    }

    /**
     * The income and expense accounts something went through, by account.
     *
     * @param  list<array<string, mixed>>  $accounts
     * @return array<string, array<string, mixed>>
     */
    private static function results(array $accounts): array
    {
        return array_column(array_filter($accounts, static fn (array $one): bool => $one['lines'] > 0 && in_array($one['type'], ['income', 'expense'], true)), null, 'account');
    }

    /**
     * @param  list<array<string, mixed>>  $accounts
     * @param  callable(array<string, mixed>): BigDecimal  $of
     */
    private static function resultOf(array $accounts, callable $of): BigDecimal
    {
        return array_reduce(
            array_filter($accounts, static fn (array $one): bool => in_array($one['type'], ['income', 'expense'], true)),
            static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($of($one)),
            BigDecimal::zero(),
        );
    }

    /** @param  array<string, string>  $with */
    private static function because(string $reason, string $words, array $with = []): Metric
    {
        $named = static fn (string $locale): array => array_map(static fn (string $day): string => PeriodName::day($day, $locale), $with);

        return Metric::missing($reason, self::say($words, 'en', $named('en')), self::say($words, 'ar', $named('ar')));
    }

    /** @param  array<string, string>  $with */
    private static function say(string $words, string $locale, array $with = []): string
    {
        return (string) __('legal_books.statements.'.$words, $with, $locale);
    }
}
