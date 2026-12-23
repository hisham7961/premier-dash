<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Audit\Checks\BankStatementAgreement;
use App\Domain\Money\Money;

/**
 * What the bank's own statements say each account of a company held at the end of every month of a
 * span, beside what the books say it held.
 *
 * Read by the rules of the check that holds the two against each other, so what a page shows here and
 * what that check found are one answer. An account without a statement is listed too and says so,
 * because an account nobody could compare is not one that agrees.
 */
final class StatementsBesideBooks
{
    /** Why the bank's side of an account is missing, in both languages. */
    private const WHY = [
        BankBalances::UNUSED => [
            'No statement of this account is entered in Odoo, and nothing was ever posted to it.',
            'لا كشف لهذا الحساب في أودو، ولم يُرحَّل إليه شيء قط.',
        ],
        BankBalances::NONE_EXPECTED => [
            'Nobody draws up a statement for this cash box in Odoo.',
            'لا يُعَدّ في أودو كشف لهذا الصندوق.',
        ],
        BankBalances::NO_ACCOUNT => [
            'Odoo names no account of the ledger for this journal, so there is no balance to compare a statement with.',
            'لا يحدّد أودو لهذا الدفتر حساباً في دفتر الأستاذ، فلا رصيد يُقارَن به الكشف.',
        ],
        BankBalances::SHARED => [
            'Two journals are kept on this account, so no one statement is about its balance.',
            'على هذا الحساب دفتران، فلا يوجد كشف واحد يخص رصيده.',
        ],
        BankBalances::HELD_IN_PART => [
            'This journal serves another company as well, or its lines came without their order, so its balance at the bank cannot be told here.',
            'يخدم هذا الدفتر شركة أخرى أيضاً، أو وصلت سطوره بلا ترتيبها، فلا يُعرف هنا رصيده لدى البنك.',
        ],
        BankBalances::SEVERAL_CURRENCIES => [
            'This account holds several currencies, so it has no one balance to compare.',
            'يحمل هذا الحساب أكثر من عملة، فليس له رصيد واحد يُقارَن.',
        ],
        BankBalances::WITHOUT_THE_BANK => [
            'Nothing from the bank is recorded in Odoo for this month.',
            'لا شيء مسجَّل من البنك في أودو عن هذا الشهر.',
        ],
        BankBalances::NOT_STATED => [
            'No statement in Odoo says what the account held on this day.',
            'لا يذكر أي كشف في أودو ما كان في الحساب في هذا اليوم.',
        ],
    ];

    /**
     * Where no statement of any account can be read, there is one reason for all of them and no rows.
     *
     * @return array{
     *     state: string, reason_code: ?string, reason: ?string, reason_ar: ?string,
     *     rows: list<array{journal: int, on_date: string, bank: Metric, books: Metric, difference: Metric, arose: ?Metric}>
     * }
     */
    public static function of(int $companyId, string $from, string $to): array
    {
        [$books] = CompanyBooks::inScope(new AuditScope([$companyId], DateRange::of($from, $to), booksAlone: true));
        $until = BankStatementAgreement::heldUntil($books);

        if ($until instanceof CheckResult) {
            return [
                'state' => 'unavailable',
                'reason_code' => $until->code === CheckResult::NEVER_SYNCHRONISED ? Unavailable::NEVER_SYNCED : Unavailable::DATA_NOT_AVAILABLE,
                'reason' => $until->said['en'] ?? null,
                'reason_ar' => $until->said['ar'] ?? null,
                'rows' => [],
            ];
        }

        $accounts = BankBalances::of($books, $until, BankStatementAgreement::isStated($books))
            ->atMonthEnds(BankStatementAgreement::monthEnds($books, $until));
        $rows = array_map(self::apart(...), $accounts['aside']);

        foreach (collect($accounts['months'])->groupBy('journal_odoo_id') as $days) {
            // Without a statement in any month the account says so once, and not month after month.
            $silent = $days->every(static fn (object $day): bool => ! $day->recorded);

            foreach ($silent ? [$days->last()] : $days as $day) {
                $rows[] = self::beside($day, $silent);
            }
        }

        return ['state' => 'ok', 'reason_code' => null, 'reason' => null, 'reason_ar' => null, 'rows' => $rows];
    }

    /** @return array{journal: int, on_date: string, bank: Metric, books: Metric, difference: Metric, arose: ?Metric} */
    private static function beside(object $day, bool $silent): array
    {
        $standing = BankBalances::standing($day);
        $books = $day->books === null
            ? self::missing(BankBalances::SEVERAL_CURRENCIES)
            : Metric::ok(Money::of($day->books, $day->kept_in));

        if ($standing !== BankBalances::COMPARED) {
            $why = $silent
                ? Metric::missing(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'No statement of this account is entered in Odoo for this period.',
                    'لا كشف لهذا الحساب في أودو عن هذه الفترة.',
                )
                : self::missing($standing);

            return self::row($day, $why, $books, $why);
        }

        return self::row(
            $day,
            Metric::ok(Money::of($day->bank, $day->kept_in)),
            $books,
            Metric::ok(Money::of($day->difference, $day->kept_in)),
            $day->arose === null ? null : Metric::ok(Money::of($day->arose, $day->kept_in)),
        );
    }

    /** @return array{journal: int, on_date: string, bank: Metric, books: Metric, difference: Metric, arose: ?Metric} */
    private static function apart(object $account): array
    {
        $why = self::missing($account->why);

        return self::row($account, $why, $account->books === null ? $why : Metric::ok(Money::of($account->books, $account->kept_in)), $why);
    }

    /** @return array{journal: int, on_date: string, bank: Metric, books: Metric, difference: Metric, arose: ?Metric} */
    private static function row(object $of, Metric $bank, Metric $books, Metric $difference, ?Metric $arose = null): array
    {
        return [
            'journal' => $of->journal_odoo_id,
            'on_date' => $of->on_date,
            'bank' => $bank,
            'books' => $books,
            'difference' => $difference,
            'arose' => $arose,
        ];
    }

    private static function missing(string $why): Metric
    {
        [$en, $ar] = self::WHY[$why];

        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $en, $ar);
    }
}
