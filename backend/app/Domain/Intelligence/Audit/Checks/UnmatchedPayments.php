<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\AccountingEntryLine;
use App\Models\Payment;
use Illuminate\Database\Query\Builder;

/**
 * Money that moved with nothing in the books saying what for.
 *
 * A payment is supported by the document it settles. One matched to nothing at all is reported; one
 * matched in part is ordinary business, credit somebody still holds, and is only counted. So is one
 * recorded in the last few days, because matching is the step that comes after recording.
 */
final class UnmatchedPayments extends CompanyCheck
{
    /** Days a payment may wait to be matched before it is worth asking about. */
    private const NEW_FOR_DAYS = 7;

    public function key(): string
    {
        return 'unmatched_payments';
    }

    public function title(): array
    {
        return self::said('Payments with nothing behind them', 'دفعات لا يسندها مستند');
    }

    public function method(): array
    {
        return self::said(
            'Every settled payment in the period is looked up in the matching Odoo records between payments and documents. One that names no party, or that is matched to no document at all, is reported. Payments matched in part, payments of the last '.self::NEW_FOR_DAYS.' days and transfers between the company\'s own accounts are not.',
            'يُبحَث عن كل دفعة مسدَّدة في المدة ضمن ما يسجّله أودو من مطابقات بين الدفعات والمستندات. وتُذكَر الدفعة التي لا تسمّي طرفاً أو لم تُطابَق بأي مستند. ولا تُذكَر الدفعات المطابَقة جزئياً ولا دفعات آخر '.self::NEW_FOR_DAYS.' أيام ولا التحويلات بين حسابات الشركة نفسها.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the payment in Odoo and match it with the invoice or bill it settles. Where there is none, attach what the money was for, or record the document that is missing.',
            'افتح الدفعة في أودو وطابقها مع الفاتورة التي تسددها. فإن لم توجد فأرفق ما يبيّن سبب المبلغ، أو سجّل المستند الناقص.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('payments', 'reconciliations', 'ledger_lines')) {
            return self::unread(
                'Payments, their ledger lines and the matching between them are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى الدفعات وسطورها في دفتر الأستاذ والمطابقات بينها، ولم يُزامَن أحدها قط.',
            );
        }

        if (! $books->holdsAll('payments', 'reconciliations', 'ledger_lines')) {
            return self::stillReading();
        }

        $settled = $books->during($books->table('payments', 'p'), 'p.date')
            ->whereIn('p.state', Payment::SETTLED_STATES)
            ->whereRaw('p.is_internal_transfer is not true');
        $examined = (clone $settled)->count();

        if ($examined === 0) {
            return self::nothing(
                'No payment other than transfers between the company\'s own accounts was settled in this period.',
                'لم تُسدَّد في هذه الفترة دفعة غير التحويلات بين حسابات الشركة نفسها.',
            );
        }

        $new = "p.date > '{$books->today()}'::date - ".self::NEW_FOR_DAYS;
        $open = (clone $settled)->whereNotNull('p.partner_odoo_id')->whereRaw('p.is_reconciled is not true');
        $unmatched = (clone $open)->whereNotNull('p.move_odoo_id')->whereNotExists($this->matches($books));
        $old = (clone $unmatched)->whereRaw("not ({$new})");

        return (new Suspects($books))
            ->add('no_party', 'payment', self::said(
                'This payment names nobody it was paid to or received from.',
                'لا تسمّي هذه الدفعة من دُفعت له أو قُبضت منه.',
            ), self::rows((clone $settled)->whereNull('p.partner_odoo_id')), self::describe())
            ->add('unmatched_without_reference', 'payment', self::said(
                'This payment is matched to no document and carries no note of what it was for.',
                'هذه الدفعة غير مطابَقة بأي مستند ولا تحمل ملاحظة تبيّن سببها.',
            ), self::rows((clone $old)->whereRaw("btrim(coalesce(p.memo, '')) = ''")), self::describe())
            ->add('unmatched', 'payment', self::said(
                'This payment is matched to no document.',
                'هذه الدفعة غير مطابَقة بأي مستند.',
            ), self::rows((clone $old)->whereRaw("btrim(coalesce(p.memo, '')) <> ''")), self::describe())
            ->result($examined, [
                'payments_examined' => $examined,
                'matched_in_part' => (clone $open)->whereExists($this->matches($books))->count(),
            ], [
                self::unjudged(
                    (clone $open)->whereExists($this->matches($books))->count(),
                    'Payments matched in part. What is left is credit the other party still holds.',
                    'دفعات مطابَقة جزئياً. وما بقي منها رصيد ما زال للطرف الآخر.',
                ),
                self::unjudged(
                    (clone $unmatched)->whereRaw($new)->count(),
                    'Payments of the last '.self::NEW_FOR_DAYS.' days that are not matched yet.',
                    'دفعات من آخر '.self::NEW_FOR_DAYS.' أيام لم تُطابَق بعد.',
                ),
                self::unjudged(
                    (clone $open)->whereNull('p.move_odoo_id')->count(),
                    'Payments Odoo posted no journal entry for, so what they settled is not recorded in this copy.',
                    'دفعات لم يُرحِّل أودو لها قيداً، فلا يظهر في هذه النسخة ما سددته.',
                ),
            ]);
    }

    /** What Odoo matched any customer or supplier line of this payment with. */
    private function matches(CompanyBooks $books): Builder
    {
        return $books->table('accounting_entry_lines', 'l')
            ->join('accounting_reconciliations as r', static fn ($join) => $join
                ->on('r.odoo_connection_id', '=', 'l.odoo_connection_id')
                ->on(static fn ($either) => $either
                    ->on('r.debit_move_line_odoo_id', '=', 'l.odoo_id')
                    ->orOn('r.credit_move_line_odoo_id', '=', 'l.odoo_id')))
            ->whereNull('r.removed_at')
            ->whereIn('l.account_type', [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE])
            ->whereColumn('l.move_odoo_id', 'p.move_odoo_id')
            ->selectRaw('1');
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('p.id as record_id, p.odoo_id, p.partner_odoo_id as party_odoo_id, p.name as reference, p.date as on_date')
            ->selectRaw("p.amount, p.currency_code as currency, p.payment_type, nullif(btrim(coalesce(p.memo, '')), '') as memo");
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => Fact::held([
                $row->payment_type === 'outbound'
                    ? Fact::words('Direction', 'الاتجاه', 'Paid out', 'مدفوعة')
                    : Fact::words('Direction', 'الاتجاه', 'Received', 'مقبوضة'),
                Fact::text('Note on the payment', 'ملاحظة الدفعة', $row->memo),
            ]),
            'link' => Link::payment($row->record_id),
        ];
    }
}
