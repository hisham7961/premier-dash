<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Quality\Finding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Conversions in this period that no rate governs, on either of the two legs a figure travels.
 *
 * *"Do not treat missing rates as parity"* is the rule this protects, and the failure it
 * catches is quiet: a combined total silently drops the documents it could not convert, so the
 * figure is not wrong in a way that shows — it is merely smaller than the truth, and nothing
 * on the screen says which documents are missing from it.
 *
 * The question "is there a rate for this currency on this day" is asked of `CurrencyConverter`
 * and of nothing else. Reimplementing the rate rule in SQL here would be a second rate policy
 * sharing a name with the first, and a disagreement about money that neither side reports is
 * the worst failure this code could have. One distinct (currency, company, day) is asked once.
 *
 * ## Both legs, because a figure makes two conversions
 *
 * A document issued in a currency other than its company's converts twice: into the company's
 * books, and from the books into the currency the reader reads in. This check examined only the
 * first, and so did `Quality\Checks\MissingCurrencyRates`, which meant a company booking in AED,
 * trading only in AED and read in KWD had every finance figure withheld while both diagnostics
 * reported that no rate was needed. A company can need the second leg with no foreign document at
 * all, which is why the second arm reads the companies in scope rather than the documents.
 */
final class ExchangeRatesPresent extends CompanyCheck
{
    /**
     * Distinct days asked of the converter in one run.
     *
     * Five years of two companies trading in four foreign currencies is about 7,300 questions,
     * each a lookup in a series the converter has already loaded. The cap exists so an audit
     * of an implausible scope degrades to "checked the first N days" rather than to a slow
     * request, and the result says which it was.
     */
    private const MAX_DAYS = 4000;

    public function __construct(private readonly CurrencyConverter $converter) {}

    public function key(): string
    {
        return 'exchange_rates_present';
    }

    public function title(): array
    {
        return self::said('Exchange rates cover the period', 'تغطية أسعار الصرف للمدة');
    }

    public function method(): array
    {
        return self::said(
            'Both conversion legs are put to the application\'s own converter. First, every '
                .'distinct currency and posting date on which a document was issued in a '
                .'currency other than its company\'s; a day the converter would refuse is reported '
                .'with the number of documents that fall on it. Second, unless the books are being '
                .'checked on their own, each company\'s own book currency against each currency a '
                .'reader reports in, at the end of every month of this period: the leg every ledger '
                .'figure travels even when no document needed the first.',
            'تُعرَض مرحلتا التحويل كلتاهما على محوِّل العملات في التطبيق. أولاً كل تركيب '
                .'مختلف من عملة وتاريخ تُرحَّل فيه مستندات بعملة غير عملة شركتها، ويُذكَر كل '
                .'يوم يرفضه المحوِّل مع عدد المستندات الواقعة فيه. وثانياً، ما لم تكن الدفاتر تُفحص '
                .'وحدها، عملة دفاتر كل شركة في مقابل كل عملة يُبلَّغ بها، في نهاية كل شهر من هذه '
                .'المدة: وهي المرحلة التي يمر بها كل رقم في دفتر الأستاذ ولو لم يحتج أي مستند إلى '
                .'المرحلة الأولى.',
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
            'Enter the missing rate in Odoo, under the currency and the date shown, and let the rates synchronise. No parity rate is assumed meanwhile: figures that need this rate are withheld.',
            'أدخل السعر الناقص في أودو تحت العملة والتاريخ المذكورين، ثم دع أسعار الصرف تتزامن. ولا يُفترَض سعر تعادل في الأثناء: فالأرقام التي تحتاج هذا السعر محجوبة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        $days = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->selectRaw('i.currency_code, i.company_currency_code, i.invoice_date, count(*) as documents')
            ->where('i.state', 'posted')
            ->whereColumn('i.currency_code', '!=', 'i.company_currency_code')
            ->groupBy('i.currency_code', 'i.company_currency_code', 'i.invoice_date')
            ->orderBy('i.invoice_date')
            ->limit(self::MAX_DAYS + 1)
            ->get();

        $beyond = $days->count() > self::MAX_DAYS;
        $days = $days->take(self::MAX_DAYS);

        $missing = [];
        $documents = 0;

        foreach ($days as $day) {
            if ($this->converter->canConvert(
                (string) $day->currency_code,
                (string) $day->company_currency_code,
                CarbonImmutable::parse((string) $day->invoice_date),
                $books->companyId,
            )) {
                continue;
            }

            $documents += (int) $day->documents;
            $missing[] = self::gap(
                (string) $day->currency_code, (string) $day->company_currency_code,
                (string) $day->invoice_date, (int) $day->documents,
            );
        }

        // Leg 2, whether or not any document needed leg 1. Skipped only where the question is about
        // the books and not about reading them in another currency.
        $reporting = $books->booksAlone ? ['missing' => [], 'examined' => 0] : $this->bookToReporting($books);
        $examined = $days->count() + $reporting['examined'];

        if ($examined === 0) {
            return CheckResult::nothingToExamine(self::said(
                'No document in this period was issued in a currency other than its '
                    .'company\'s, and the company keeps its books in the currency they are '
                    .'read in, so no rate was needed on either leg.',
                'لم يصدر في هذه المدة مستند بعملة غير عملة شركته، والشركة تمسك دفاترها '
                    .'بالعملة المقروء بها، فلم تلزم أسعار صرف في أي من المرحلتين.',
            ));
        }

        $describe = static fn (object $row): array => [
            'documents' => $row->documents,
            'values' => $row->documents === 0
                ? []
                : [Fact::count('Documents on that day', 'مستندات ذلك اليوم', $row->documents)],
            'identity' => $row->condition.'|'.$row->reference.'|'.substr((string) $row->on_date, 0, 10),
            ...($row->documents === 0 ? ['leg' => 'book_to_reporting'] : []),
        ];

        return (new Suspects($books))
            ->addListed('no_rate_for_a_document', 'rate', self::said(
                'Documents were issued in this currency on a day no exchange rate covers.',
                'صدرت مستندات بهذه العملة في يوم لا يغطيه سعر صرف.',
            ), $missing, $describe)
            ->addListed('no_rate_for_reporting', 'rate', self::said(
                'The books cannot be converted into this reporting currency at the end of this month.',
                'لا يمكن تحويل الدفاتر إلى عملة التقرير هذه في نهاية هذا الشهر.',
            ), $reporting['missing'], $describe)
            ->result($examined, [
                'days_without_a_rate' => count($missing) + count($reporting['missing']),
                'documents_affected' => $documents,
                'days_examined' => $examined,
                'book_to_reporting_without_a_rate' => count($reporting['missing']),
            ], $beyond ? [[
                'count' => null,
                'en' => 'This period has more currency days than one run examines. The earliest '.self::MAX_DAYS.' were examined; choose a shorter period to reach the rest.',
                'ar' => 'في هذه المدة أيام عملات أكثر مما يفحصه تشغيل واحد. فُحِصت أول '.self::MAX_DAYS.' منها، فاختر فترة أقصر لبلوغ الباقي.',
            ]] : []);
    }

    /** One currency pair on one day with no rate, in the shape every finding is built from. */
    private static function gap(string $from, string $to, string $date, int $documents): object
    {
        return (object) [
            'record_id' => null,
            'odoo_id' => null,
            'reference' => $from.'/'.$to,
            'on_date' => $date,
            'amount' => null,
            'currency' => null,
            'documents' => $documents,
            'condition' => $documents === 0 ? 'no_rate_for_reporting' : 'no_rate_for_a_document',
        ];
    }

    /**
     * Leg 2: the company's books against each currency a reader reports in.
     *
     * Probed at the end of every month of the period rather than on every day of it. A rate is a
     * step function carried forward inside a tolerance window, so a month whose last day resolves
     * has a rate governing the whole of it, and the last day is the hardest day in the month to
     * satisfy. Five years of two companies in two reporting currencies is 240 probes against the
     * 3,650 a per-day sweep would make, answered from rate series the converter has already loaded.
     *
     * @return array{missing: list<object>, examined: int}
     */
    private function bookToReporting(CompanyBooks $books): array
    {
        $missing = [];
        $examined = 0;

        if ($books->currency === '') {
            return ['missing' => [], 'examined' => 0];
        }

        foreach ($this->reportingCurrencies() as $reporting) {
            if ($reporting === $books->currency) {
                continue;
            }

            foreach ($this->monthEnds($books) as $on) {
                $examined++;

                if (! $this->converter->canConvert($books->currency, $reporting, $on, $books->companyId)) {
                    $missing[] = self::gap($books->currency, $reporting, $on->toDateString(), 0);
                }
            }
        }

        return ['missing' => $missing, 'examined' => $examined];
    }

    /**
     * The currencies a reader actually reports in: the installation default plus every distinct
     * value a user has chosen. Not every mirrored currency — a pair nobody reads in is not a
     * missing rate, it is a currency nobody uses.
     *
     * @return list<string>
     */
    private function reportingCurrencies(): array
    {
        $chosen = DB::table('users')
            ->whereNotNull('reporting_currency')
            ->distinct()
            ->pluck('reporting_currency')
            ->all();

        $codes = [
            strtoupper((string) config('premier.default_reporting_currency', 'KWD')),
            ...array_map(static fn ($code): string => strtoupper((string) $code), $chosen),
        ];

        return array_values(array_filter(array_unique($codes), static fn (string $c): bool => $c !== ''));
    }

    /**
     * The last day of every month the period touches, with the period's own end as the last one.
     *
     * @return list<CarbonImmutable>
     */
    private function monthEnds(CompanyBooks $books): array
    {
        $end = CarbonImmutable::parse($books->to())->startOfDay();
        $cursor = CarbonImmutable::parse($books->from())->startOfDay();
        $days = [];

        while ($cursor <= $end && count($days) < self::MAX_DAYS) {
            $monthEnd = $cursor->endOfMonth()->startOfDay();
            $days[] = $monthEnd > $end ? $end : $monthEnd;
            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $days;
    }
}
