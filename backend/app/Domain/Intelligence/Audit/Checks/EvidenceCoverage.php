<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Audit\ArchivedPapers;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\FigureTable;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;

/**
 * How many posted documents have a paper behind them, how many have none, and of how many nobody
 * can say.
 *
 * Three counts and never a share: a share would read as a mark, and a document nobody could ask
 * about would have to be put on one side of it.
 *
 * All that is copied from Odoo is that somebody attached a file, and when. What the file is called
 * and what is in it stay there, so a file that proves nothing counts here like one that does.
 */
final class EvidenceCoverage extends CompanyCheck
{
    public const KEY = 'evidence_coverage';

    public function __construct(private readonly ArchivedPapers $archive) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): array
    {
        return self::said('Documents have their evidence attached', 'إرفاق الأدلة بالمستندات');
    }

    public function method(): array
    {
        return self::said(
            'Every invoice, bill, credit note, refund and receipt posted in the period is counted once: with a file attached to it in Odoo, without one, or not assessable. A paper given from the archive of this platform when it was asked for counts as well. The print Odoo itself makes of an invoice does not. Only that a file is there is read, never what it is called or what is in it.',
            'يُعَدّ كل ما رُحِّل في الفترة من فواتير وإشعارات ومستردات وإيصالات مرة واحدة: ما أُرفق به ملف في أودو، وما لم يُرفق به شيء، وما لا يمكن تقييمه. وتُحتسَب كذلك الورقة التي قُدّمت من أرشيف هذه المنصة حين طُلبت. ولا تُحتسَب النسخة التي يطبعها أودو نفسه من الفاتورة. ولا يُقرأ إلا وجود الملف، لا اسمه ولا ما فيه.',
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
            'Attach the paper to the document in Odoo, beginning with the bills of suppliers. A paper kept on this platform counts as well: ask for the finding to be put right, and finish that task with it. Where a file was there and is gone, find out who took it away and why.',
            'أرفق الورقة بالمستند في أودو، وابدأ بفواتير الموردين. وتُحتسَب كذلك ورقة محفوظة في هذه المنصة: اطلب تصحيح النتيجة، ثم أنجز المهمة بها. وحيث كان هناك ملف ولم يعد موجوداً فاعرف من أزاله ولماذا.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices')) {
            return self::unread(
                'Documents have never been synchronised, so there is no list to assess.',
                'لم تُزامَن المستندات قط، فلا توجد قائمة يمكن تقييمها.',
            );
        }

        $posted = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES]);
        $documents = (clone $posted)->count();

        if ($documents === 0) {
            return self::nothing('No document was posted in this period.', 'لم يُرحَّل أي مستند في هذه الفترة.');
        }

        $obstacle = $books->obstacleTo('ir.attachment');

        if ($obstacle !== null || ! $books->hasRead('document_papers')) {
            $why = self::whyNotHeld($obstacle, 'Attached files', 'الملفات المرفقة');

            return self::unknown($documents, CheckResult::SOURCE_NOT_HELD, $why['en'], $why['ar']);
        }

        if (! $books->holdsAll('document_papers')) {
            return self::unknown(
                $documents,
                CheckResult::OUTSIDE_COVERAGE,
                'The list of attached files is still being read for the first time',
                'ما زالت قائمة الملفات المرفقة تُقرأ للمرة الأولى',
            );
        }

        return $this->count($books, $posted, $documents);
    }

    private function count(CompanyBooks $books, Builder $posted, int $documents): CheckResult
    {
        $bare = (clone $posted)
            ->whereNotExists($books->table('document_papers', 'p')->whereColumn('p.document_odoo_id', 'i.odoo_id')->selectRaw('1'))
            ->whereNotIn('i.odoo_id', $this->archive->of($books->companyId));

        // A document that came here after the files were last read whole may have had one that was
        // passed over because the document was not here yet.
        $asked = $books->readWholeAt('document_papers');
        $without = (clone $bare)->where('i.created_at', '<=', $asked);
        $missing = self::byMonth($without);
        $open = self::byMonth((clone $bare)->where('i.created_at', '>', $asked));
        $assessed = $documents - array_sum($open);

        if ($assessed === 0) {
            return self::unknown(
                $documents,
                CheckResult::OUTSIDE_COVERAGE,
                'All of them came here after the list of attached files was last read in full',
                'وصلت كلها إلى هنا بعد آخر قراءة كاملة لقائمة الملفات المرفقة',
            );
        }

        return (new Suspects($books))
            ->add('supplier_document_without_a_paper', 'invoice', self::said(
                'This document from a supplier has no file attached to it.',
                'هذا المستند من مورّد ولا ملف مرفق به.',
            ), self::rows($books, (clone $without)->whereIn('i.move_type', Invoice::SUPPLIER_TYPES)), self::describe())
            ->add('customer_document_without_a_paper', 'invoice', self::said(
                'This document to a customer has no file attached to it.',
                'هذا المستند إلى عميل ولا ملف مرفق به.',
            ), self::rows($books, (clone $without)->whereIn('i.move_type', Invoice::CUSTOMER_TYPES)), self::describe())
            ->result($assessed, [
                ...self::counts($documents, $assessed - array_sum($missing), array_sum($missing), array_sum($open)),
                ...self::table(self::byMonth($posted), $missing, $open),
            ], [
                self::unjudged(
                    array_sum($open),
                    'Documents that came here after the list of attached files was last read in full, with no file known so far. The next full reading answers for them.',
                    'مستندات وصلت إلى هنا بعد آخر قراءة كاملة لقائمة الملفات المرفقة، ولا يُعرَف لها ملف حتى الآن. والقراءة الكاملة التالية تجيب عنها.',
                ),
            ]);
    }

    /** @return array<string, int> month => documents, in order */
    private static function byMonth(Builder $documents): array
    {
        return (clone $documents)
            ->selectRaw("to_char(i.invoice_date, 'YYYY-MM') as month, count(*) as documents")
            ->groupByRaw('1')
            ->orderByRaw('1')
            ->pluck('documents', 'month')
            ->map(static fn (mixed $documents): int => (int) $documents)
            ->all();
    }

    /**
     * The three counts of every month that has documents.
     *
     * @param  array<string, int>  $posted
     * @param  array<string, int>  $missing
     * @param  array<string, int>  $open
     * @return array<string, mixed>
     */
    private static function table(array $posted, array $missing, array $open): array
    {
        return FigureTable::of(
            'Documents posted, by whether a file is attached',
            'المستندات المُرحَّلة بحسب وجود ملف مرفق',
            null,
            [
                FigureTable::month(),
                ['posted', 'Posted', 'المُرحَّل', Fact::COUNT],
                ['with', 'With a file', 'له ملف مرفق', Fact::COUNT],
                ['without', 'Without one', 'بلا ملف', Fact::COUNT],
                ['open', 'Not assessable', 'لا يمكن تقييمه', Fact::COUNT],
            ],
            array_map(static fn (string $month, int $all): array => [
                'month' => $month,
                'posted' => $all,
                'with' => $all - ($missing[$month] ?? 0) - ($open[$month] ?? 0),
                'without' => $missing[$month] ?? 0,
                'open' => $open[$month] ?? 0,
            ], array_keys($posted), array_values($posted)),
        );
    }

    /** With what became of a file that was attached and is no longer there. */
    private static function rows(CompanyBooks $books, Builder $documents): Builder
    {
        $taken = $books->everMirrored('document_papers', 'g')
            ->whereNotNull('g.removed_at')
            ->whereColumn('g.document_odoo_id', 'i.odoo_id')
            ->orderByDesc('g.removed_at')
            ->limit(1)
            ->select(['g.kept_since', 'g.removed_at as gone_since']);

        return $documents
            ->leftJoinLateral($taken, 't')
            ->select([
                'i.id as record_id', 'i.odoo_id', 'i.name as reference', 'i.invoice_date as on_date',
                'i.amount_total as amount', 'i.currency_code as currency', 'i.partner_odoo_id as party_odoo_id',
                't.kept_since', 't.gone_since',
            ]);
    }

    private static function describe(): Closure
    {
        $day = static fn (?string $moment): ?string => $moment === null ? null : BusinessTime::dayOf(CarbonImmutable::parse($moment));

        return static fn (object $row): array => ['link' => Link::invoice($row->record_id), 'values' => Fact::held([
            Fact::date('A file was attached to it on', 'أُرفق به ملف في', $day($row->kept_since)),
            Fact::date('That file is no longer in Odoo since', 'لم يعد ذلك الملف في أودو منذ', $day($row->gone_since)),
        ])];
    }

    /** Nobody can say anything of any of them, which is not that none has a paper. */
    private static function unknown(int $documents, string $code, string $why, string $whyAr): CheckResult
    {
        return CheckResult::notChecked(self::said(
            'Documents posted in this period: '.number_format($documents).'. '.$why.', so it is not known which of them have their paper.',
            'المستندات المُرحَّلة في هذه الفترة: '.number_format($documents).'. '.$whyAr.'، فلا يُعرَف أيها له ملف مرفق.',
        ), $code, self::counts($documents, null, null, $documents));
    }

    /** @return array<string, ?int> */
    private static function counts(int $documents, ?int $with, ?int $without, int $open): array
    {
        return [
            'documents_examined' => $documents,
            'documents_with_evidence' => $with,
            'documents_without_evidence' => $without,
            'documents_not_assessable' => $open,
        ];
    }
}
