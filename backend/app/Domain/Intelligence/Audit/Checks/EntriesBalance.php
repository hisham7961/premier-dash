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
use Illuminate\Support\Facades\DB;

/**
 * Double entry, tested rather than assumed.
 *
 * Every posted move's debits must equal its credits. In Odoo they always do — the posting
 * routine refuses otherwise — which is exactly why this check is worth running here: a
 * difference in the mirror cannot mean the books are wrong, so it means *this* copy of them
 * is. Half a move's lines arrived and half did not, or a line was removed in Odoo and the
 * removal has not been mirrored. Either way every figure that reads those accounts over that
 * period is wrong by the difference, and nothing else in the application would say so.
 */
final class EntriesBalance extends CompanyCheck
{
    /** Below the smallest unit of a three-decimal currency, so rounding can never trip it. */
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'entries_balance';
    }

    public function title(): array
    {
        return self::said('Journal entries balance', 'توازن القيود المحاسبية');
    }

    public function method(): array
    {
        return self::said(
            'Every posted move in the period is grouped by its own Odoo identifier and its '
                .'debits are compared with its credits in company currency. A difference above '
                .'0.0005 is reported with the move reference and the amount.',
            'تُجمَّع سطور كل قيد مُرحَّل في المدة حسب معرّفه في أودو، ثم تُقارَن مدينه بدائنه '
                .'بعملة الشركة. أي فرق يتجاوز 0.0005 يُذكَر مع رقم القيد والمبلغ.',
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
            'Open the entry in Odoo. If it balances there, this platform holds only part of it: run a full synchronisation of the journal lines. If it does not balance there either, take it to your accountant before the period is closed.',
            'افتح القيد في أودو. فإن كان متوازناً هناك فالمنصة تحتفظ بجزء منه فقط: شغّل مزامنة كاملة لسطور القيود. وإن لم يكن متوازناً هناك أيضاً فاعرضه على محاسبك قبل إقفال الفترة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('ledger_lines')) {
            return CheckResult::notChecked(self::said(
                'The ledger has never been synchronised, so the entries cannot be balanced.',
                'لم يُزامَن دفتر الأستاذ قط، فلا يمكن التحقق من توازن القيود.',
            ), CheckResult::NEVER_SYNCHRONISED);
        }

        $lines = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')->where('l.move_state', 'posted');

        $examined = (clone $lines)->distinct()->count('l.move_odoo_id');

        if ($examined === 0) {
            return CheckResult::nothingToExamine(self::said(
                'No journal entry was posted in this period.',
                'لم يُرحَّل أي قيد محاسبي في هذه الفترة.',
            ));
        }

        $moves = (clone $lines)
            ->selectRaw('null::bigint as record_id, l.move_odoo_id as odoo_id')
            ->selectRaw('min(l.move_name) as reference, min(l.date) as on_date')
            ->selectRaw('sum(l.debit::numeric) - sum(l.credit::numeric) as amount')
            ->selectRaw('min(l.company_currency_code) as currency, min(l.invoice_id) as invoice_id')
            ->selectRaw('sum(l.debit::numeric) as debits, sum(l.credit::numeric) as credits')
            ->groupBy('l.move_odoo_id')
            ->havingRaw('abs(sum(l.debit::numeric) - sum(l.credit::numeric)) > ?', [self::TOLERANCE]);

        $affected = DB::query()->fromSub(clone $moves, 'unbalanced')->count();

        return (new Suspects($books))
            ->add('debits_differ_from_credits', 'journal_entry', self::said(
                'The debits of this entry do not equal its credits.',
                'مدين هذا القيد لا يساوي دائنه.',
            ), $moves, static fn (object $row): array => [
                'difference' => (string) $row->amount,
                'values' => [
                    Fact::money('Debits', 'المدين', $row->debits, (string) $row->currency),
                    Fact::money('Credits', 'الدائن', $row->credits, (string) $row->currency),
                ],
                'link' => Link::invoice($row->invoice_id),
            ])
            ->result($examined, ['unbalanced_entries' => $affected, 'posted_entries' => $examined]);
    }
}
