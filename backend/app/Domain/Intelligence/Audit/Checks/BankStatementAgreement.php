<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BankBalances;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * The books against the bank's own record, for one company, journal by journal and month by month.
 *
 * Odoo writes an entry for every line of a statement, so the two sides are not two sources of the
 * same payment: what this asks is whether somebody said what the bank's line was, and whether the
 * account ends each month with what the bank says it holds.
 *
 * Only months that have ended and were read afterwards are judged. In the running month a line that
 * nobody has matched is work in progress.
 *
 * Who paid and what the line says are not copied from Odoo, so a line is named by its entry.
 */
final class BankStatementAgreement extends CompanyCheck
{
    /** Open, and less of it than the bank recorded. In the line's other currency where it has one. */
    private const MATCHED_IN_PART = '(abs(b.amount_residual::numeric) > 0 and abs(b.amount_residual::numeric)
        < abs((case when b.foreign_currency_code is null then b.amount else coalesce(b.amount_currency, b.amount) end)::numeric))';

    public function key(): string
    {
        return 'bank_statement_agreement';
    }

    public function title(): array
    {
        return self::said('Books agree with the bank statement', 'اتفاق الدفاتر مع كشف البنك');
    }

    public function method(): array
    {
        return self::said(
            'For every month that has ended, what the bank recorded in Odoo is compared with the books. This reports lines of a statement that are not matched or only in part, statements that do not add up or do not continue the one before, accounts whose balance at the end of the month is not the bank\'s, and months in which an account moved with nothing recorded from the bank. Card accounts and cash boxes are read the same way.',
            'لكل شهر انتهى يُقارَن ما سجّله البنك في أودو بالدفاتر. وتُذكَر سطور الكشوف التي لم تُطابَق أو طوبقت جزئياً، والكشوف التي لا يستقيم مجموعها أو لا تتابع ما قبلها، والحسابات التي يختلف رصيدها في نهاية الشهر عن رصيد البنك، والأشهر التي تحرّك فيها حساب ولا شيء مسجَّل فيها من البنك. وتُقرأ حسابات البطاقات والصناديق النقدية بالطريقة نفسها.',
        );
    }

    public function severity(): string
    {
        return Insight::URGENT;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Match the open lines in the bank reconciliation in Odoo. Where a balance differs, begin with the month in which the difference arose, look there for an entry the bank never had or a statement that was not entered, and correct it in Odoo.',
            'طابق السطور المفتوحة في التسوية البنكية في أودو. وحيث يختلف رصيد فابدأ بالشهر الذي نشأ فيه الفرق، وابحث فيه عن قيد لم يمر بالبنك أو كشف لم يُدخَل، وصحّحه في أودو.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_BANK_BALANCES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        $until = self::heldUntil($books);

        return $until instanceof CheckResult ? $until : $this->compare($books, $until, self::isStated($books));
    }

    /**
     * The last day these books can be held against the bank's own record on, or why they cannot be.
     *
     * Asked as well by whoever shows the two side by side, so that a page and this check never say two
     * things about one account.
     */
    public static function heldUntil(CompanyBooks $books): string|CheckResult
    {
        $obstacle = $books->obstacleTo('account.bank.statement.line');

        if ($obstacle !== null || ! $books->hasRead('bank_statement_lines')) {
            $why = self::whyNotHeld($obstacle, 'Bank statements', 'كشوف البنك');

            return CheckResult::notChecked(self::said(
                $why['en'].', so the books were not compared with what the bank recorded.',
                $why['ar'].'، فلم تُقارَن الدفاتر بما سجّله البنك.',
            ), CheckResult::SOURCE_NOT_HELD);
        }

        if (! $books->hasRead('journals', 'accounting_entries', 'ledger_lines')) {
            return self::unread(
                'The ledger or its journals have never been synchronised, so there is nothing to compare the bank with.',
                'لم يُزامَن دفتر الأستاذ أو دفاتر يومياته قط، فلا يوجد ما يُقارَن به ما سجّله البنك.',
            );
        }

        // Where only the lines are offered, these are read alone.
        $needed = ['journals', 'accounting_entries', 'ledger_lines', 'bank_statement_lines', ...(self::isStated($books) ? ['bank_statements'] : [])];

        if (! $books->holdsAll(...$needed)) {
            return self::stillReading();
        }

        if (! $books->everMirrored('journals', 'j')->whereIn('j.type', BankBalances::JOURNALS)->exists()) {
            return self::nothing(
                'This company keeps no bank, card or cash journal in Odoo.',
                'ليس لهذه الشركة في أودو دفتر بنك أو بطاقة أو صندوق.',
            );
        }

        if (! $books->table('bank_statement_lines', 'b')->exists()) {
            return CheckResult::notChecked(self::said(
                'Nobody has entered a bank statement in Odoo for this company, so the books were not compared with what the bank recorded.',
                'لم يُدخِل أحد كشف حساب بنكي في أودو لهذه الشركة، فلم تُقارَن الدفاتر بما سجّله البنك.',
            ), CheckResult::SOURCE_NOT_HELD);
        }

        // The last day of the month before the one the books were last read in.
        $until = CarbonImmutable::parse($books->readOn(...$needed))->startOfMonth()->subDay()->toDateString();

        if ($books->from() > $until) {
            return self::nothing(
                'No month of this period has ended yet, and the books are compared with the bank at the end of a month.',
                'لم ينتهِ أي شهر من هذه الفترة بعد، والدفاتر تُقارَن بالبنك في نهاية الشهر.',
            );
        }

        return $until;
    }

    /** Whether Odoo offers the statements themselves, which say what the bank held, or only their lines. */
    public static function isStated(CompanyBooks $books): bool
    {
        return $books->obstacleTo('account.bank.statement') === null;
    }

    private function compare(CompanyBooks $books, string $until, bool $stated): CheckResult
    {
        $lines = self::lines($books);
        $judged = (clone $lines)->where('b.date', '<=', $until)->where('e.state', 'posted');
        $read = (clone $judged)->count();

        $balances = BankBalances::of($books, $until, $stated);
        $statements = $balances->statements->filter(static fn (object $one): bool => $one->on_date >= $books->from()
            && $one->on_date <= min($books->to(), $until));
        $accounts = $balances->atMonthEnds(self::monthEnds($books, $until));
        [$compared, $differ, $silent, $quiet, $unstated] = self::sorted($books, $accounts['months']);

        $examined = $read + $statements->count() + count($compared) + count($silent);

        if ($examined === 0) {
            return self::nothing(
                'In this period there is no line from the bank and no month end that could be compared with the books.',
                'لا يوجد في هذه الفترة سطر من البنك ولا نهاية شهر يمكن مقارنتها بالدفاتر.',
            );
        }

        return (new Suspects($books))
            ->add('statement_line_not_matched', 'statement_line', self::said(
                'This line of a statement is not matched with anything in the books.',
                'هذا السطر من كشف الحساب لم يُطابَق بأي شيء في الدفاتر.',
            ), self::rows($books, (clone $judged)->where('b.is_reconciled', false)
                ->whereRaw('not coalesce('.self::MATCHED_IN_PART.', false)')), self::describe())
            ->add('statement_line_matched_in_part', 'statement_line', self::said(
                'This line of a statement is matched in part, and the rest is still open.',
                'هذا السطر من كشف الحساب طوبق جزئياً، وما زال الباقي مفتوحاً.',
            ), self::rows($books, (clone $judged)->where('b.is_reconciled', false)->whereRaw(self::MATCHED_IN_PART), stillOpen: true), self::describe())
            ->addListed('statement_does_not_add_up', 'statement', self::said(
                'The lines of this statement do not come to the closing balance it states.',
                'لا يصل مجموع سطور هذا الكشف إلى الرصيد الختامي المذكور فيه.',
            ), self::apart($books, $statements, 'computed_balance', 'stated_balance'), static fn (object $row): array => ['values' => [
                Fact::text('Journal', 'الدفتر', $row->journal),
                Fact::money('Closing balance it states', 'الرصيد الختامي المذكور فيه', $row->stated_balance, $row->currency),
                Fact::money('What its lines come to', 'ما تصل إليه سطوره', $row->computed_balance, $row->currency),
            ]])
            ->addListed('statement_does_not_continue', 'statement', self::said(
                'This statement does not begin with the balance the one before it ended with.',
                'لا يبدأ هذا الكشف بالرصيد الذي انتهى به الكشف الذي قبله.',
            ), self::apart($books, $statements, 'closed_before', 'opening_balance'), static fn (object $row): array => ['values' => [
                Fact::text('Journal', 'الدفتر', $row->journal),
                Fact::money('Opening balance', 'الرصيد الافتتاحي', $row->opening_balance, $row->currency),
                Fact::money('Closing balance of the one before', 'الرصيد الختامي للكشف السابق', $row->closed_before, $row->currency),
            ]])
            // A balance is not a flow. The same difference stands at every month end after the one it
            // arose in, so these rows carry no amount for anybody to add up.
            ->addListed('balance_differs_from_bank', 'account_month', self::said(
                'At the end of this month the books and the bank do not show the same balance.',
                'في نهاية هذا الشهر لا يتساوى الرصيد في الدفاتر والرصيد لدى البنك.',
            ), $differ, static fn (object $row): array => ['values' => Fact::held([
                Fact::text('Journal', 'الدفتر', $row->journal),
                Fact::money('Balance according to the bank', 'الرصيد حسب البنك', $row->bank, $row->kept_in),
                Fact::money('Balance in the books', 'الرصيد في الدفاتر', $row->books, $row->kept_in),
                Fact::money('Difference', 'الفرق', $row->difference, $row->kept_in),
                Fact::money('Of which arose in this month', 'منه ما نشأ في هذا الشهر', $row->arose, $row->kept_in),
            ])])
            ->addListed('month_without_the_bank', 'account_month', self::said(
                'The account moved in the books in this month, and nothing from the bank is recorded for it.',
                'تحرّك الحساب في الدفاتر هذا الشهر، ولا شيء مسجَّل من البنك عنه.',
            ), $silent, static fn (object $row): array => ['values' => Fact::held([
                Fact::text('Journal', 'الدفتر', $row->journal),
                Fact::count('Ledger lines in the month', 'سطور دفتر الأستاذ في الشهر', $row->moved),
                Fact::money('Balance in the books', 'الرصيد في الدفاتر', $row->books, $row->kept_in),
            ])])
            ->result($examined, [
                'lines_examined' => $read,
                'statements_examined' => $statements->count(),
                'month_ends_compared' => count($compared),
                ...self::table($books, $compared),
            ], [
                self::unjudged(
                    (clone $lines)->where('b.date', '>', $until)->count(),
                    'Lines of a month that had not ended when Odoo was last read. They may still be being matched.',
                    'سطور من شهر لم يكن قد انتهى عند آخر قراءة لأودو، وقد لا تزال قيد المطابقة.',
                ),
                self::unjudged(
                    (clone $lines)->where('b.date', '<=', $until)->whereRaw("e.state is distinct from 'posted'")->count(),
                    'Lines whose journal entry is not posted in Odoo or is not here, so they stand for nothing in the books yet.',
                    'سطور لم يُرحَّل قيدها في أودو أو ليس موجوداً هنا، فلا أثر لها في الدفاتر بعد.',
                ),
                self::unjudged(
                    (clone $judged)->where('b.is_reconciled', true)->whereRaw('b.amount_residual::numeric <> 0')->count(),
                    'Lines that are matched and still marked in Odoo to be looked at by somebody.',
                    'سطور طوبقت وما زالت معلَّمة في أودو ليراجعها أحد.',
                ),
                self::unjudged(
                    $accounts['not_comparable'],
                    'Accounts whose balance could not be compared: no journal is kept on the account or two are, the journal serves another company as well, its lines came without their order, or the account holds several currencies.',
                    'حسابات تعذّرت مقارنة رصيدها: لا دفتر على الحساب أو عليه دفتران، أو يخدم الدفتر شركة أخرى أيضاً، أو وصلت سطوره بلا ترتيبها، أو يحمل الحساب أكثر من عملة.',
                ),
                self::unjudged(
                    self::withoutTheirOrder($books, $until, $stated),
                    'Statements that came without their order, so they were not added up and not held against the one before.',
                    'كشوف وصلت بلا ترتيبها، فلم يُتحقَّق من مجموعها ولا من متابعتها لما قبلها.',
                ),
                self::unjudged(
                    $unstated,
                    'Month ends for which no statement in Odoo says what the account held.',
                    'نهايات أشهر لا يذكر أي كشف في أودو ما كان في الحساب عندها.',
                ),
                self::unjudged(
                    $quiet,
                    'Months in which an account held a balance, nothing moved and nothing from the bank is recorded.',
                    'أشهر كان في الحساب فيها رصيد ولم يتحرّك شيء ولا شيء مسجَّل من البنك.',
                ),
                self::leftOut(
                    ! $stated,
                    'This Odoo account offers the lines of the statements and not the balances they state, so no balance was compared.',
                    'يعرض حساب أودو هذا سطور الكشوف ولا يعرض الأرصدة المذكورة فيها، فلم يُقارَن أي رصيد.',
                ),
            ]);
    }

    /** Statements of the period that Odoo gave no place among the others, as it gives none up to version 15. */
    private static function withoutTheirOrder(CompanyBooks $books, string $until, bool $stated): int
    {
        return $stated
            ? $books->during($books->table('bank_statements', 's')->whereNull('s.order_key'), 's.date')->where('s.date', '<=', $until)->count()
            : 0;
    }

    /** The lines dated in the period, with the journal and the entry of each. */
    private static function lines(CompanyBooks $books): Builder
    {
        return $books->during($books->table('bank_statement_lines', 'b'), 'b.date')
            ->leftJoin('journals as j', static fn (JoinClause $join) => $join
                ->on('j.odoo_id', '=', 'b.journal_odoo_id')
                ->on('j.odoo_connection_id', '=', 'b.odoo_connection_id'))
            ->leftJoin('accounting_entries as e', static fn (JoinClause $join) => $join
                ->on('e.odoo_id', '=', 'b.entry_odoo_id')
                ->on('e.odoo_connection_id', '=', 'b.odoo_connection_id')
                ->whereNull('e.removed_at'));
    }

    private static function rows(CompanyBooks $books, Builder $lines, bool $stillOpen = false): Builder
    {
        return $lines
            ->selectRaw("b.id as record_id, b.odoo_id, b.date as on_date, coalesce(e.name, j.code || ' ' || b.date) as reference")
            ->selectRaw($stillOpen
                ? 'b.amount_residual as amount, coalesce(b.foreign_currency_code, b.currency_code, j.currency_code, ?) as currency'
                : 'b.amount as amount, coalesce(b.currency_code, j.currency_code, ?) as currency', [$books->currency])
            ->selectRaw('b.amount as recorded, coalesce(b.currency_code, j.currency_code, ?) as kept_in', [$books->currency])
            ->selectRaw('coalesce(j.code, b.journal_odoo_id::text) as journal, b.amount_currency, b.foreign_currency_code');
    }

    private static function describe(): Closure
    {
        return static fn (object $row): array => ['values' => Fact::held([
            Fact::text('Journal', 'الدفتر', $row->journal),
            str_starts_with((string) $row->recorded, '-')
                ? Fact::words('Direction', 'الاتجاه', 'Money out', 'مبلغ صادر')
                : Fact::words('Direction', 'الاتجاه', 'Money in', 'مبلغ وارد'),
            Fact::money('Recorded by the bank', 'سجّله البنك', ltrim((string) $row->recorded, '-'), $row->kept_in),
            Fact::money(
                'In the other currency', 'بالعملة الأخرى',
                $row->foreign_currency_code === null || $row->amount_currency === null ? null : ltrim((string) $row->amount_currency, '-'),
                $row->foreign_currency_code,
            ),
        ])];
    }

    /**
     * The statements on which two balances are not the same, each with the difference as its amount.
     *
     * @param  Collection<int, object>  $statements
     * @return list<object>
     */
    private static function apart(CompanyBooks $books, Collection $statements, string $one, string $other): array
    {
        $units = [];
        $apart = [];

        foreach ($statements as $statement) {
            if ($statement->{$one} === null || $statement->{$other} === null) {
                continue;
            }

            $difference = BigDecimal::of((string) $statement->{$one})->minus((string) $statement->{$other})->abs();
            $units[$statement->currency] ??= $books->smallestUnit($statement->currency);

            if ($difference->isGreaterThanOrEqualTo($units[$statement->currency])) {
                $row = clone $statement;
                $row->amount = (string) $difference;
                $row->reference = trim($statement->journal.' '.$statement->on_date);
                $apart[] = $row;
            }
        }

        return $apart;
    }

    /** @return list<string> the last day of each month of the period that is judged, as `2026-03-31` */
    public static function monthEnds(CompanyBooks $books, string $until): array
    {
        $ends = array_map(
            static fn (string $month): string => CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(),
            $books->months(),
        );

        return array_values(array_filter($ends, static fn (string $day): bool => $day <= min($until, $books->to())));
    }

    /**
     * What each month end comes to: compared, and of those the ones that differ; moved without the
     * bank; held a balance and neither moved nor has anything from the bank; without a stated balance.
     *
     * @param  list<object>  $months
     * @return array{0: list<object>, 1: list<object>, 2: list<object>, 3: int, 4: int}
     */
    private static function sorted(CompanyBooks $books, array $months): array
    {
        $units = [];
        [$compared, $differ, $silent, $quiet, $unstated] = [[], [], [], 0, 0];

        foreach ($months as $month) {
            $held = $month->books !== null && ! BigDecimal::of($month->books)->isZero();
            $standing = BankBalances::standing($month);

            if ($standing === BankBalances::WITHOUT_THE_BANK) {
                if ($month->moved > 0) {
                    $silent[] = $month;
                } elseif ($held) {
                    $quiet++;
                }
            } elseif ($standing === BankBalances::SEVERAL_CURRENCIES) {
                // Counted already, with the accounts that have no one balance.
                continue;
            } elseif ($standing === BankBalances::NOT_STATED) {
                $unstated += $month->moved > 0 || $held ? 1 : 0;
            } else {
                $compared[] = $month;
                $units[$month->kept_in] ??= $books->smallestUnit($month->kept_in);

                if (BigDecimal::of($month->difference)->abs()->isGreaterThanOrEqualTo($units[$month->kept_in])) {
                    $differ[] = $month;
                }
            }
        }

        return [$compared, $differ, $silent, $quiet, $unstated];
    }

    /**
     * The last comparison of each account. One table has one currency, so it is of the accounts kept in
     * the company's own.
     *
     * @param  list<object>  $compared
     * @return array<string, mixed>
     */
    private static function table(CompanyBooks $books, array $compared): array
    {
        $last = [];

        foreach ($compared as $month) {
            if ($month->kept_in === $books->currency) {
                $last[$month->journal] = (array) $month;
            }
        }

        return $last === [] ? [] : FigureTable::of(
            'Each account in '.$books->currency.' at the last month end compared',
            'كل حساب بعملة '.$books->currency.' في آخر نهاية شهر قورنت',
            $books->currency,
            [
                ['journal', 'Journal', 'الدفتر', Fact::TEXT],
                ['on_date', 'On', 'في', Fact::DATE],
                ['bank', 'According to the bank', 'حسب البنك'],
                ['books', 'In the books', 'في الدفاتر'],
                ['difference', 'Difference', 'الفرق'],
            ],
            array_values($last),
        );
    }
}
