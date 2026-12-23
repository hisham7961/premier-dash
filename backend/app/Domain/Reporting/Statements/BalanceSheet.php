<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\Company;
use Brick\Math\BigDecimal;

/**
 * What one company owned, owed and was worth at the end of a day.
 *
 * Assets read debit less credit; liabilities and equity read credit less debit, which is the way
 * round a balance sheet is printed. Odoo posts no closing entries, so what the income and expense
 * accounts come to is part of equity here, split at the first day of the span: what the business had
 * made before it, and what it made in it.
 *
 * Every account is somewhere on the page. One whose type has no place is in a section of its own
 * with the reason, and is part of the arithmetic, so the page can say what it does to the total.
 */
final class BalanceSheet
{
    public const COLUMNS = ['amount'];

    private const CLAIMS = ['Total liabilities and equity', 'إجمالي الالتزامات وحقوق الملكية'];

    public function __construct(private readonly LedgerBalances $ledger) {}

    /**
     * The lines it can have whatever the company, in the order they are printed and by the key each
     * is found under. An account is one company's own, so none is among them.
     *
     * @return array<string, array{0: string, 1: string}> key => [label, label in Arabic]
     */
    public static function lines(): array
    {
        $lines = [];

        foreach ([Accounts::ASSETS, Accounts::LIABILITIES, Accounts::EQUITY] as $side) {
            foreach (Accounts::balanceTypes() as $type => [$of, $label, $labelAr]) {
                if ($of === $side) {
                    $lines['type:'.$type] = [$label, $labelAr];
                }
            }

            $lines += $side === Accounts::EQUITY ? self::results() : [];
            $lines['total:'.$side] = self::totalOf($side);
        }

        return $lines + ['total:liabilities_and_equity' => self::CLAIMS];
    }

    public function for(Company $company, string $from, string $to): Statement
    {
        $books = StatementBooks::of($company, $from, $to, balances: true);

        if ($books->problem !== null) {
            return $books->withheld('balance_sheet', $from, $to, self::COLUMNS);
        }

        /** @var array<string, list<AccountBalance>> $byType */
        $byType = [];
        $unclassified = [];
        $offBalance = BigDecimal::zero();
        $before = BigDecimal::zero();
        $during = BigDecimal::zero();

        foreach ($this->ledger->accounts((int) $company->id, $from, $to) as $account) {
            if ($account->isEmpty()) {
                continue;
            }

            if (Accounts::isResult($account)) {
                $before = $before->minus($account->opening);
                $during = $during->minus($account->movement());
            } elseif ($account->type === Accounts::OFF_BALANCE) {
                $offBalance = $offBalance->plus($account->closing);
            } elseif (isset(Accounts::balanceTypes()[$account->type ?? ''])) {
                $byType[(string) $account->type][] = $account;
            } elseif (! $account->closing->isZero()) {
                $unclassified[] = $account;
            }
        }

        $lines = [];
        $totals = [];

        foreach ([Accounts::ASSETS, Accounts::LIABILITIES, Accounts::EQUITY] as $side) {
            [$heading, $headingAr] = self::sideNames($side);
            $lines[] = new StatementLine($side, StatementLine::HEADING, $heading, $headingAr);
            $total = BigDecimal::zero();

            foreach (Accounts::balanceTypes() as $type => [$of, $label, $labelAr]) {
                if ($of !== $side || ! isset($byType[$type])) {
                    continue;
                }

                $subtotal = BigDecimal::zero();

                foreach ($byType[$type] as $account) {
                    $amount = $side === Accounts::ASSETS ? $account->closing : $account->closing->negated();
                    $subtotal = $subtotal->plus($amount);

                    if (! $amount->isZero()) {
                        $lines[] = Accounts::line($account, ['amount' => $amount]);
                    }
                }

                $lines[] = new StatementLine('type:'.$type, StatementLine::TOTAL, $label, $labelAr, ['amount' => $subtotal]);
                $total = $total->plus($subtotal);
            }

            if ($side === Accounts::EQUITY) {
                foreach (['result_before' => $before, 'result_of_period' => $during] as $key => $result) {
                    $lines[] = new StatementLine($key, StatementLine::ACCOUNT, ...self::results()[$key], amounts: ['amount' => $result]);
                    $total = $total->plus($result);
                }
            }

            $totals[$side] = $total;
            $lines[] = new StatementLine('total:'.$side, StatementLine::TOTAL, ...self::totalOf($side), amounts: ['amount' => $total]);
        }

        $claims = $totals[Accounts::LIABILITIES]->plus($totals[Accounts::EQUITY]);
        $lines[] = new StatementLine('total:liabilities_and_equity', StatementLine::TOTAL, ...self::CLAIMS, amounts: ['amount' => $claims]);

        $unplaced = BigDecimal::zero();

        if ($unclassified !== []) {
            $lines[] = new StatementLine('unclassified', StatementLine::HEADING, 'Not classified', 'غير مصنَّفة');

            foreach ($unclassified as $account) {
                $why = Accounts::whyUnclassified($account);
                $lines[] = Accounts::line($account, ['amount' => $account->closing], $why['en'], $why['ar']);
                $unplaced = $unplaced->plus($account->closing);
            }

            $lines[] = new StatementLine(
                'total:unclassified', StatementLine::TOTAL, 'Total not classified', 'إجمالي غير المصنَّفة',
                ['amount' => $unplaced],
                note: 'Debit less credit. These accounts belong on one side or the other, and the two sides differ by what they hold until Odoo says which.',
                noteAr: 'المدين ناقص الدائن. تنتمي هذه الحسابات إلى أحد الجانبين، ويبقى الفرق بينهما بقدر ما فيها إلى أن يحدّد أودو أيهما.',
            );
        }

        if (! $offBalance->isZero()) {
            $lines[] = new StatementLine(
                'off_balance', StatementLine::TOTAL, 'Accounts kept off the balance sheet', 'حسابات خارج الميزانية', ['amount' => $offBalance],
                note: 'Odoo keeps these beside the balance sheet. They should come to nothing.',
                noteAr: 'يحتفظ أودو بهذه الحسابات خارج الميزانية، ويجب أن يكون مجموعها صفراً.',
            );
        }

        $difference = $totals[Accounts::ASSETS]->minus($claims)->plus($unplaced)->plus($offBalance);

        if (! $difference->isZero()) {
            $lines[] = new StatementLine(
                'difference', StatementLine::TOTAL, 'Books out of balance by', 'الدفاتر غير متوازنة بمقدار', ['amount' => $difference],
                note: 'Some posted entries do not balance. They are named by the ledger checks of the closing page.',
                noteAr: 'بعض القيود المرحَّلة غير متوازنة، وتسمّيها فحوص دفتر الأستاذ في صفحة الإقفال.',
            );
        }

        return $books->drawn('balance_sheet', $from, $to, self::COLUMNS, $lines);
    }

    /** @return array<string, array{0: string, 1: string}> what the income and expense accounts came to, before the span and in it */
    private static function results(): array
    {
        return [
            'result_before' => ['Profit or loss of the periods before, not distributed', 'أرباح أو خسائر الفترات السابقة غير الموزعة'],
            'result_of_period' => ['Profit or loss of this period', 'أرباح أو خسائر هذه الفترة'],
        ];
    }

    /** @return array{0: string, 1: string} */
    private static function totalOf(string $side): array
    {
        [$heading, $headingAr] = self::sideNames($side);

        return ['Total '.strtolower($heading), 'إجمالي '.$headingAr];
    }

    /** @return array{0: string, 1: string} */
    private static function sideNames(string $side): array
    {
        return match ($side) {
            Accounts::ASSETS => ['Assets', 'الأصول'],
            Accounts::LIABILITIES => ['Liabilities', 'الالتزامات'],
            default => ['Equity', 'حقوق الملكية'],
        };
    }
}
