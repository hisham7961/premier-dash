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
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Numbers a journal should have used and nothing holds.
 *
 * Documents and other entries share a journal's numbering, so the two tables are read as one list;
 * reading either alone would find a gap wherever the other kind took a number. A draft and a
 * cancelled document still hold theirs. A number is therefore missing only when no record of any
 * kind carries it, and where this platform once held one that Odoo has since deleted it says so,
 * because that is the difference between a number nobody used and a document somebody removed.
 *
 * What comes before the first number held is not reported. A business may start at 1,001.
 *
 * A series with a gap every few documents has one cause and not a hundred, so it is one finding.
 * Listing each of its gaps would bury the single number missing from the series beside it.
 */
final class DocumentNumbering extends CompanyCheck
{
    /** Fewer than this many numbers sharing a prefix is a name that ends in a digit, not a series. */
    private const SERIES = 3;

    /** More gaps than this, before more than one document in `BROKEN_ONE_IN`, and the series is reported once. */
    private const BROKEN_GAPS = 5;

    private const BROKEN_ONE_IN = 10;

    public function key(): string
    {
        return 'document_numbering';
    }

    public function title(): array
    {
        return self::said('Document numbers follow on', 'تسلسل أرقام المستندات');
    }

    public function method(): array
    {
        return self::said(
            'Invoices, bills, credit notes and journal entries are read as one list for each journal and each prefix, in the order of their numbers, drafts and cancelled ones included. A number that no record holds between two that are held is reported against the document after it, and so is a number that two posted records share. A series with more than '.self::BROKEN_GAPS.' gaps, and one before more than a document in '.self::BROKEN_ONE_IN.', is reported once as a whole. A prefix with fewer than '.self::SERIES.' numbers is not treated as a series.',
            'تُقرأ فواتير البيع والشراء والإشعارات الدائنة والقيود قائمةً واحدة لكل دفتر يومية ولكل بادئة بترتيب أرقامها، بما فيها المسوّدات والملغاة. ويُذكَر كل رقم لا يحمله سجل بين رقمين محمولين، منسوباً إلى المستند الذي يليه، وكذلك كل رقم يحمله سجلان مُرحَّلان. أما التسلسل الذي تزيد فجواته على '.self::BROKEN_GAPS.' وتسبق الفجوة أكثر من مستند واحد من كل '.self::BROKEN_ONE_IN.' فيُذكَر مرة واحدة كاملاً. ولا تُعامَل بادئة لها أقل من '.self::SERIES.' أرقام معاملة التسلسل.',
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
            'Search Odoo for the missing number, cancelled and archived records included. If nobody can say what it was, write down why, beside the period it falls in: a tax authority that asks about the gap will ask for that note.',
            'ابحث في أودو عن الرقم الناقص، بما في ذلك السجلات الملغاة والمؤرشفة. وإن لم يستطع أحد بيان ما كان فدوِّن السبب بجوار الفترة التي يقع فيها: فالجهة الضريبية التي تسأل عن الفجوة ستسأل عن ذلك التدوين.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices', 'accounting_entries')) {
            return self::unread(
                'Documents and journal entries share their numbering, and one of the two has never been synchronised.',
                'تشترك المستندات والقيود في الترقيم، ولم يُزامَن أحدهما قط.',
            );
        }

        if (! $books->holdsAll('invoices', 'accounting_entries')) {
            return self::stillReading();
        }

        $ordered = $this->ordered($books);
        $inPeriod = static fn (): Builder => DB::query()->fromSub(clone $ordered, 'o')
            ->whereBetween('o.on_date', [$books->from(), $books->to()]);

        $examined = $inPeriod()->count();
        $named = $this->named($books);

        if ($named === 0) {
            return self::nothing(
                'No numbered document is dated in this period.',
                'لا يوجد في هذه الفترة مستند مرقَّم.',
            );
        }

        if ($examined === 0) {
            return self::nothing(
                'The documents of this period do not belong to any series of '.self::SERIES.' numbers or more, so nothing can be missing beside them.',
                'لا تنتمي مستندات هذه الفترة إلى أي تسلسل من '.self::SERIES.' أرقام فأكثر، فلا يمكن أن ينقص بجوارها شيء.',
            );
        }

        $outside = self::unjudged(
            max(0, $named - $examined),
            'Documents whose number belongs to no series of '.self::SERIES.' or more, so nothing can be missing beside them.',
            'مستندات لا ينتمي رقمها إلى تسلسل من '.self::SERIES.' أرقام فأكثر، فلا يمكن أن ينقص بجوارها شيء.',
        );

        return (new Suspects($books))
            ->add('numbers_missing', 'number', self::said(
                'No record holds the numbers between this document and the one before it.',
                'لا يحمل أي سجل الأرقام الواقعة بين هذا المستند والذي قبله.',
            ), $inPeriod()
                ->whereRaw('o.number - o.previous_number > 1')
                ->whereRaw('not o.broken')
                ->selectRaw('o.record_id, o.odoo_id, o.name as reference, o.on_date, null::numeric as amount, null::varchar as currency')
                ->selectRaw('o.journal_odoo_id, o.previous_name, o.kind, (o.number - o.previous_number - 1)::bigint as missing')
                ->selectRaw("o.prefix || lpad((o.previous_number + 1)::text, o.width, '0') as first_missing")
                ->selectRaw("o.prefix || lpad((o.number - 1)::text, o.width, '0') as last_missing")
                ->selectSub(DB::query()->fromSub($this->numbered($books), 'gone')
                    ->whereNotNull('gone.removed_at')
                    ->whereColumn('gone.journal_odoo_id', 'o.journal_odoo_id')
                    ->whereColumn('gone.prefix', 'o.prefix')
                    ->whereRaw('gone.number > o.previous_number and gone.number < o.number')
                    ->selectRaw('count(*)'), 'deleted'),
                static fn (object $row): array => [
                    'values' => [
                        Fact::count('Numbers missing', 'أرقام ناقصة', $row->missing),
                        Fact::text('From', 'من', $row->first_missing),
                        Fact::text('To', 'إلى', $row->last_missing),
                        Fact::text('Document before the gap', 'المستند قبل الفجوة', $row->previous_name),
                        ...((int) $row->deleted === 0 ? [] : [Fact::count(
                            'Of these, held here once and since deleted in Odoo',
                            'منها ما كان محفوظاً هنا ثم حُذف من أودو', $row->deleted,
                        )]),
                    ],
                    'missing' => (int) $row->missing,
                    'identity' => implode('|', ['numbers_missing', $row->journal_odoo_id, $row->first_missing, $row->last_missing]),
                    'link' => $row->kind === 'invoice' ? Link::invoice($row->record_id) : null,
                ])
            ->add('series_often_broken', 'series', self::said(
                'Numbers are missing all the way through this series.',
                'تنقص أرقام على امتداد هذا التسلسل كله.',
            ), $inPeriod()
                ->whereRaw('o.broken and o.number - o.previous_number > 1')
                ->groupBy('o.journal_odoo_id', 'o.prefix', 'o.held', 'o.gaps', 'o.missing', 'o.first_number', 'o.last_number')
                ->selectRaw('null::bigint as record_id, null::bigint as odoo_id, o.prefix as reference, max(o.on_date) as on_date, null::numeric as amount, null::varchar as currency')
                ->selectRaw('o.journal_odoo_id, o.held, o.gaps, o.missing, o.first_number, o.last_number')
                ->selectRaw("string_agg(distinct to_char(o.on_date, 'YYYY-MM'), ',') as months"),
                static fn (object $row): array => [
                    'values' => [
                        Fact::count('Numbers missing', 'أرقام ناقصة', $row->missing),
                        Fact::count('Separate gaps', 'فجوات متفرقة', $row->gaps),
                        Fact::count('Numbers held', 'أرقام محمولة', $row->held),
                        Fact::text('First number', 'أول رقم', $row->first_number),
                        Fact::text('Last number', 'آخر رقم', $row->last_number),
                    ],
                    'identity' => implode('|', ['series_often_broken', $row->journal_odoo_id, $row->reference]),
                ], monthsAreListed: true)
            ->add('number_used_twice', 'number', self::said(
                'Two posted records in one journal carry this number.',
                'يحمل هذا الرقم سجلان مُرحَّلان في دفتر يومية واحد.',
            ), $inPeriod()
                ->whereRaw("o.number = o.previous_number and o.state = 'posted' and o.previous_state = 'posted'")
                ->selectRaw('o.record_id, o.odoo_id, o.name as reference, o.on_date, null::numeric as amount, null::varchar as currency, o.kind'),
                static fn (object $row): array => ['link' => $row->kind === 'invoice' ? Link::invoice($row->record_id) : null])
            ->result($examined, [
                'numbered_documents_examined' => $examined,
                'series_examined' => $inPeriod()->distinct()->count(DB::raw('(o.journal_odoo_id, o.prefix)')),
            ], [$outside]);
    }

    /**
     * Every record that still exists and belongs to a series, beside the one before it and what is
     * known of the whole series. The series is measured from its first number to its last, whatever
     * the period, so a document is judged the same way whichever month is being asked about.
     */
    private function ordered(CompanyBooks $books): Builder
    {
        $live = DB::query()->fromSub($this->numbered($books), 's')->whereNull('s.removed_at');

        $series = (clone $live)
            ->groupBy('s.journal_odoo_id', 's.prefix')
            ->havingRaw('count(distinct s.number) >= ?', [self::SERIES])
            ->havingRaw('bool_or(s.on_date between ? and ?)', [$books->from(), $books->to()])
            ->select('s.journal_odoo_id', 's.prefix');

        $window = 'over (partition by n.journal_odoo_id, n.prefix order by n.number, n.on_date, n.odoo_id)';
        $whole = 'over (partition by b.journal_odoo_id, b.prefix)';

        $beside = DB::query()->fromSub($this->numbered($books), 'n')
            ->joinSub($series, 'series', static fn ($join) => $join
                ->on('series.journal_odoo_id', '=', 'n.journal_odoo_id')
                ->on('series.prefix', '=', 'n.prefix'))
            ->whereNull('n.removed_at')
            ->select('n.*')
            ->selectRaw("lag(n.number) {$window} as previous_number")
            ->selectRaw("lag(n.name) {$window} as previous_name")
            ->selectRaw("lag(n.state) {$window} as previous_state");

        $measured = DB::query()->fromSub($beside, 'b')
            ->select('b.*')
            ->selectRaw("count(*) filter (where b.previous_number is distinct from b.number) {$whole} as held")
            ->selectRaw("count(*) filter (where b.number - b.previous_number > 1) {$whole} as gaps")
            ->selectRaw("coalesce(sum(b.number - b.previous_number - 1) filter (where b.number - b.previous_number > 1) {$whole}, 0) as missing")
            ->selectRaw('first_value(b.name) over (partition by b.journal_odoo_id, b.prefix order by b.number, b.on_date, b.odoo_id) as first_number')
            ->selectRaw('first_value(b.name) over (partition by b.journal_odoo_id, b.prefix order by b.number desc, b.on_date desc, b.odoo_id desc) as last_number');

        return DB::query()->fromSub($measured, 'm')
            ->select('m.*')
            ->selectRaw('(m.gaps > ? and m.gaps * ? > m.held) as broken', [self::BROKEN_GAPS, self::BROKEN_ONE_IN]);
    }

    /** Records of the period that carry a name at all, whether or not it belongs to a series. */
    private function named(CompanyBooks $books): int
    {
        $rows = static fn (string $table, string $date): int => $books->during($books->table($table, 'd'), DB::raw($date))
            ->whereNotNull('d.journal_odoo_id')
            ->whereRaw("d.name ~ '[0-9]'")
            ->count();

        return $rows('invoices', 'coalesce(d.date, d.invoice_date)') + $rows('accounting_entries', 'd.date');
    }

    /** Every record a journal numbered, deleted ones included, split into a prefix and a number. */
    private function numbered(CompanyBooks $books): Builder
    {
        $rows = static fn (string $table, string $date, string $kind): Builder => $books->everMirrored($table, 'd')
            ->whereNotNull('d.journal_odoo_id')
            ->whereRaw("d.name ~ '[0-9]$'")
            ->selectRaw("d.id as record_id, d.odoo_id, d.name, d.state, d.removed_at, d.journal_odoo_id, {$date} as on_date, '{$kind}'::text as kind")
            ->selectRaw("substring(d.name from '[0-9]+$')::numeric as number")
            ->selectRaw("length(substring(d.name from '[0-9]+$')) as width")
            ->selectRaw("left(d.name, length(d.name) - length(substring(d.name from '[0-9]+$'))) as prefix");

        return $rows('invoices', 'coalesce(d.date, d.invoice_date)', 'invoice')
            ->unionAll($rows('accounting_entries', 'd.date', 'entry'));
    }
}
