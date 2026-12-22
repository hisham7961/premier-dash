<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\EntryAccounts;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Entries worth a second look for how they were made, not for what they come to.
 *
 * Three rules, each stated and each decidable from what is held. Every one of them has an innocent
 * explanation, so a finding here is a question to whoever posted the entry.
 *
 * **Recorded long after its date.** Odoo does not give this copy the day an entry was typed. It
 * numbers every document and entry from one sequence, though, and the day a document was typed is
 * held. An entry numbered after a document typed on 14 May cannot itself have been typed before 14
 * May. What is dated before the first of those days was loaded when the books were opened, and says
 * nothing about anybody's habits.
 */
final class UnusualEntries extends CompanyCheck
{
    /** A month closes a few weeks after it ends. Beyond this, the date and the typing are apart. */
    private const LATE_DAYS = 31;

    private const ROUND = 1000;

    /** A round amount is worth a look only among the largest: above this share of the year's entries. */
    private const LARGEST_PERCENT = 90;

    /** Fewer entries than this in a year have no "largest" worth the name. */
    private const ENOUGH = 20;

    /** More documents out of order than this, and record numbers say nothing about when. */
    private const OUT_OF_ORDER_PERCENT = 1;

    public function key(): string
    {
        return 'unusual_entries';
    }

    public function title(): array
    {
        return self::said('Unusual accounting entries', 'قيود محاسبية غير معتادة');
    }

    public function method(): array
    {
        return self::said(
            'Three rules are applied to what was posted in the period. An entry typed by hand into a journal that only invoices and bills should fill. A miscellaneous entry or a customer invoice recorded more than '.self::LATE_DAYS.' days after the date it carries. A miscellaneous entry for a whole number of thousands that is larger than '.self::LARGEST_PERCENT.'% of the entries of the year before it, unless the same amount was already posted in that year.',
            'تُطبَّق ثلاث قواعد على ما رُحِّل في المدة. قيد أُدخل يدوياً في دفتر يومية لا ينبغي أن تملأه إلا الفواتير. وقيد متنوع أو فاتورة عميل سُجِّلا بعد التاريخ الذي يحملانه بأكثر من '.self::LATE_DAYS.' يوماً. وقيد متنوع بعدد صحيح من الآلاف يفوق '.self::LARGEST_PERCENT.'% من قيود السنة التي تسبقه، ما لم يكن المبلغ نفسه قد رُحِّل في تلك السنة.',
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
            'Ask whoever posted the entry what it records, and keep the answer and its document with the entry in Odoo. If the entry is wrong, reverse it there; do not edit it.',
            'اسأل من رحّل القيد عمّا يسجّله، واحفظ الجواب ومستنده مع القيد في أودو. وإن كان القيد خاطئاً فاعكسه هناك ولا تعدّله.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('accounting_entries', 'ledger_lines')) {
            return self::unread(
                'Journal entries or their lines have never been synchronised, so none of them can be looked at.',
                'لم تُزامَن القيود المحاسبية أو سطورها قط، فلا يمكن النظر في أي منها.',
            );
        }

        $entries = $books->during($books->table('accounting_entries', 'e'), 'e.date')->where('e.state', 'posted')->count();
        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')->whereIn('i.move_type', Invoice::CUSTOMER_TYPES)->count();

        if ($entries + $documents === 0) {
            return self::nothing('No entry was posted in this period.', 'لم يُرحَّل أي قيد في هذه الفترة.');
        }

        $inOrder = $this->numbersFollowTyping($books);
        $suspects = new Suspects($books);

        if ($inOrder) {
            $suspects->add('recorded_long_after_its_date', 'entry', self::said(
                'This entry was recorded more than '.self::LATE_DAYS.' days after the date it carries.',
                'سُجِّل هذا القيد بعد التاريخ الذي يحمله بأكثر من '.self::LATE_DAYS.' يوماً.',
            ), $this->recordedLate($books), self::entry('Recorded no earlier than', 'سُجِّل في موعد لا يسبق'));
        }

        return $suspects
            ->add('typed_into_a_document_journal', 'entry', self::said(
                'This entry was typed into a journal that invoices or bills normally fill.',
                'أُدخل هذا القيد في دفتر يومية تملؤه الفواتير عادةً.',
            ), $this->inDocumentJournals($books), self::entry())
            ->add('invoice_recorded_long_after_its_date', 'invoice', self::said(
                'This invoice was recorded more than '.self::LATE_DAYS.' days after the date it carries.',
                'سُجِّلت هذه الفاتورة بعد التاريخ الذي تحمله بأكثر من '.self::LATE_DAYS.' يوماً.',
            ), $this->invoicedLate($books), static fn (object $row): array => [
                'values' => [Fact::date('Recorded on', 'سُجِّلت في', $row->recorded_on)],
                'link' => Link::invoice($row->record_id),
            ])
            ->add('large_round_amount', 'entry', self::said(
                'This entry is for a whole number of thousands and is among the largest of its year.',
                'مبلغ هذا القيد عدد صحيح من الآلاف، وهو من أكبر قيود سنته.',
            ), $this->largeAndRound($books), self::entry())
            ->result($entries + $documents, [
                'entries_examined' => $entries,
                'customer_documents_examined' => $documents,
                'late_after_days' => self::LATE_DAYS,
            ], [
                self::unjudged(
                    $entries,
                    'Whether an entry was posted outside working hours is not judged: the time of posting is not copied from Odoo, and no working hours are recorded here.',
                    'لا يُحكَم على ترحيل القيد خارج ساعات العمل: فوقت الترحيل لا يُنسَخ من أودو، ولا توجد ساعات عمل مسجَّلة هنا.',
                ),
                self::unjudged(
                    $inOrder ? 0 : $entries,
                    'Whether an entry was recorded long after its date is not judged: nothing here says when one was typed, and the numbering of the records does not show it either.',
                    'لا يُحكَم على تأخر تسجيل القيد عن تاريخه: فلا شيء هنا يقول متى أُدخل، وترقيم السجلات لا يدل على ذلك أيضاً.',
                ),
            ]);
    }

    private function inDocumentJournals(CompanyBooks $books): Builder
    {
        return $this->withAccounts($books, $books->during($books->table('accounting_entries', 'e'), 'e.date')
            ->join('journals as j', static fn ($join) => $join
                ->on('j.odoo_id', '=', 'e.journal_odoo_id')
                ->on('j.odoo_connection_id', '=', 'e.odoo_connection_id'))
            ->where('e.state', 'posted')
            ->whereIn('j.type', ['sale', 'purchase'])
            ->selectRaw('null::date as recorded_on'));
    }

    /**
     * Are the records of this company numbered in the order they were typed in?
     *
     * A document numbered after one that was typed on a later day is out of order. A handful is two
     * people saving at midnight; more than that is a database put together from another one.
     */
    private function numbersFollowTyping(CompanyBooks $books): bool
    {
        $typed = $books->everMirrored('invoices', 'i')
            ->whereNotNull('i.odoo_create_date')
            ->selectRaw(BusinessTime::localDate('i.odoo_create_date').' as typed_on')
            ->selectRaw('max('.BusinessTime::localDate('i.odoo_create_date').') over (order by i.odoo_id rows between unbounded preceding and 1 preceding) as before');

        return (bool) DB::query()->fromSub($typed, 't')
            ->selectRaw('count(*) > 0 and count(*) filter (where t.before > t.typed_on) * 100 <= count(*) * '.self::OUT_OF_ORDER_PERCENT.' as in_order')
            ->value('in_order');
    }

    /** Entries numbered after a document whose day of typing is known and is long past their date. */
    private function recordedLate(CompanyBooks $books): Builder
    {
        $typed = BusinessTime::localDate('i.odoo_create_date');

        $sequence = $books->everMirrored('invoices', 'i')
            ->whereNotNull('i.odoo_create_date')
            ->selectRaw("i.odoo_id, {$typed} as typed_on, null::bigint as entry_id")
            ->unionAll($books->everMirrored('accounting_entries', 'e')->selectRaw('e.odoo_id, null::date, e.id'));

        $proved = DB::query()->fromSub($sequence, 's')
            ->selectRaw('s.entry_id, max(s.typed_on) over (order by s.odoo_id rows between unbounded preceding and 1 preceding) as recorded_on');

        return $this->withAccounts($books, $books->during($books->table('accounting_entries', 'e'), 'e.date')
            ->joinSub($proved, 'proof', 'proof.entry_id', '=', 'e.id')
            ->join('journals as j', static fn ($join) => $join
                ->on('j.odoo_id', '=', 'e.journal_odoo_id')
                ->on('j.odoo_connection_id', '=', 'e.odoo_connection_id'))
            // A bank entry carries the date the bank moved the money, whenever it was imported.
            ->where('j.type', 'general')
            ->where('e.state', 'posted')
            ->whereRaw('proof.recorded_on - e.date > '.self::LATE_DAYS)
            ->whereRaw('e.date >= ('.$this->openedOn($books)->toRawSql().')')
            ->selectRaw('proof.recorded_on'));
    }

    private function invoicedLate(CompanyBooks $books): Builder
    {
        $typed = BusinessTime::localDate('i.odoo_create_date');

        return $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', Invoice::CUSTOMER_TYPES)
            ->whereRaw("{$typed} - i.invoice_date > ".self::LATE_DAYS)
            ->whereRaw('i.invoice_date >= ('.$this->openedOn($books)->toRawSql().')')
            ->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
            ->selectRaw("i.amount_total as amount, i.currency_code as currency, {$typed} as recorded_on");
    }

    /** The first day anybody typed a document into this company's books. */
    private function openedOn(CompanyBooks $books): Builder
    {
        return $books->everMirrored('invoices', 'first')
            ->whereNotNull('first.odoo_create_date')
            ->selectRaw('min('.BusinessTime::localDate('first.odoo_create_date').')');
    }

    private function largeAndRound(CompanyBooks $books): Builder
    {
        $totals = static fn (): Builder => $books->table('accounting_entry_lines', 'l')
            ->where('l.move_state', 'posted')
            ->where('l.move_type', 'entry')
            ->where('l.journal_type', 'general')
            ->groupBy('l.move_odoo_id')
            ->havingRaw('sum(l.debit::numeric) > 0')
            ->selectRaw('l.move_odoo_id, min(l.date) as date, sum(l.debit::numeric) as total');

        $year = DB::query()->fromSub($totals(), 't')
            ->whereRaw('t.date between mine.date - 365 and mine.date and t.move_odoo_id <> mine.move_odoo_id');

        return $this->withAccounts($books, $books->during($books->table('accounting_entries', 'e'), 'e.date')
            ->joinSub($totals(), 'mine', 'mine.move_odoo_id', '=', 'e.odoo_id')
            ->where('e.state', 'posted')
            ->whereRaw('mine.total % '.self::ROUND.' = 0')
            ->whereNotExists((clone $year)->selectRaw('1')->whereRaw('t.total = mine.total'))
            ->whereRaw('('.(clone $year)->selectRaw(
                'count(*) >= '.self::ENOUGH.' and count(*) filter (where t.total < mine.total) * 100 > count(*) * '.self::LARGEST_PERCENT,
            )->toRawSql().')')
            ->selectRaw('null::date as recorded_on'));
    }

    /**
     * The entry, its total, and which parts of the ledger that total would open.
     *
     * The amount is not a column of the finding: it is a value behind the permissions its accounts
     * ask for, because the entry may be the month's salaries.
     */
    private function withAccounts(CompanyBooks $books, Builder $entries): Builder
    {
        $accounts = $books->table('accounting_entry_lines', 'l')
            ->leftJoin('expense_account_categories as c', static fn ($join) => $join
                ->on('c.company_id', '=', 'l.company_id')
                ->on('c.accounting_account_id', '=', 'l.accounting_account_id'))
            ->groupBy('l.move_odoo_id')
            ->selectRaw('l.move_odoo_id, sum(l.debit::numeric) as total, max(l.company_currency_code) as money')
            ->selectRaw('string_agg(distinct '.EntryAccounts::segment('l', 'c').", ',') as segments");

        return $entries
            ->leftJoinSub($accounts, 'inside', 'inside.move_odoo_id', '=', 'e.odoo_id')
            ->leftJoin('journals as book', static fn ($join) => $join
                ->on('book.odoo_id', '=', 'e.journal_odoo_id')
                ->on('book.odoo_connection_id', '=', 'e.odoo_connection_id'))
            ->selectRaw('e.id as record_id, e.odoo_id, e.name as reference, e.date as on_date, null::numeric as amount, null::varchar as currency')
            ->selectRaw('book.name as journal, inside.total, inside.money, inside.segments');
    }

    private static function entry(?string $recorded = null, ?string $recordedAr = null): \Closure
    {
        return static fn (object $row): array => ['values' => Fact::held([
            Fact::text('Journal', 'دفتر اليومية', $row->journal),
            ...($recorded === null ? [] : [Fact::date($recorded, (string) $recordedAr, $row->recorded_on)]),
            Fact::behind(Fact::money('Amount', 'المبلغ', $row->total, $row->money), ...EntryAccounts::needs($row->segments)),
        ])];
    }
}
