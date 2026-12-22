<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Money\CurrencyConverter;
use App\Models\Company;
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
final class ExchangeRatesPresent implements LedgerCheck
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
        return ['en' => 'Exchange rates cover the period', 'ar' => 'تغطية أسعار الصرف للمدة'];
    }

    public function method(): array
    {
        return [
            'en' => 'Both conversion legs are put to the application\'s own converter. First, every '
                .'distinct company, currency and posting date on which a document was issued in a '
                .'currency other than its company\'s; a day the converter would refuse is reported '
                .'with the number of documents that fall on it. Second, unless the books are being '
                .'checked on their own, each company\'s book currency against each currency a '
                .'reader reports in, at the end of every month of this period — the leg every '
                .'ledger figure travels even when no document needed the first.',
            'ar' => 'تُعرَض مرحلتا التحويل كلتاهما على محوِّل العملات في التطبيق. أولاً كل تركيب '
                .'مختلف من شركة وعملة وتاريخ تُرحَّل فيه مستندات بعملة غير عملة شركتها، ويُذكَر كل '
                .'يوم يرفضه المحوِّل مع عدد المستندات الواقعة فيه. وثانياً، ما لم تكن الدفاتر تُفحص '
                .'وحدها، عملة دفاتر كل شركة في مقابل كل عملة يُبلَّغ بها، في نهاية كل شهر من هذه '
                .'المدة — وهي المرحلة التي يمر بها كل رقم في دفتر الأستاذ ولو لم يحتج أي مستند إلى '
                .'المرحلة الأولى.',
        ];
    }

    public function severity(): string
    {
        return Insight::URGENT;
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    public function examine(AuditScope $scope): CheckResult
    {
        $days = DB::table('invoices')
            ->selectRaw('company_id, currency_code, company_currency_code, invoice_date, count(*) as documents')
            ->whereIn('company_id', $scope->companyIds)
            ->where('state', 'posted')
            ->whereNull('removed_at')
            ->whereNotNull('invoice_date')
            ->whereColumn('currency_code', '!=', 'company_currency_code')
            ->whereBetween('invoice_date', [$scope->range->startDate(), $scope->range->endDate()])
            ->groupBy('company_id', 'currency_code', 'company_currency_code', 'invoice_date')
            ->orderBy('invoice_date')
            ->limit(self::MAX_DAYS + 1)
            ->get();

        $capped = $days->count() > self::MAX_DAYS;
        $days = $days->take(self::MAX_DAYS);

        $missing = [];
        $documents = 0;

        foreach ($days as $day) {
            $on = CarbonImmutable::parse((string) $day->invoice_date);

            if ($this->converter->canConvert(
                (string) $day->currency_code,
                (string) $day->company_currency_code,
                $on,
                (int) $day->company_id,
            )) {
                continue;
            }

            $documents += (int) $day->documents;
            $missing[] = [
                'kind' => 'rate',
                'reference' => $day->currency_code.' → '.$day->company_currency_code,
                'company_id' => (int) $day->company_id,
                'date' => (string) $day->invoice_date,
                'documents' => (int) $day->documents,
            ];
        }

        // Leg 2, whether or not any document needed leg 1. Skipped only where the question is about
        // the books and not about reading them in another currency.
        $reporting = $scope->booksAlone ? ['missing' => [], 'examined' => 0] : $this->bookToReporting($scope);
        $missing = [...$missing, ...$reporting['missing']];
        $examined = $days->count() + $reporting['examined'];

        if ($examined === 0) {
            return CheckResult::nothingToCheck([
                'en' => 'No document in this period was issued in a currency other than its '
                    .'company\'s, and no company in scope keeps its books in a currency other than '
                    .'the ones read in, so no rate was needed on either leg.',
                'ar' => 'لم يصدر في هذه المدة مستند بعملة غير عملة شركته، ولا شركة ضمن النطاق تمسك '
                    .'دفاترها بعملة غير العملات المقروء بها، فلم تلزم أسعار صرف في أي من المرحلتين.',
            ]);
        }

        if ($missing === []) {
            return CheckResult::clean($examined);
        }

        return CheckResult::found(
            examined: $examined,
            affected: count($missing),
            evidence: array_slice($missing, 0, $scope->evidenceLimit),
            evidenceCapped: count($missing) > $scope->evidenceLimit || $capped,
            figures: [
                'days_without_a_rate' => count($missing),
                'documents_affected' => $documents,
                'days_examined' => $examined,
                'book_to_reporting_without_a_rate' => count($reporting['missing']),
            ],
        );
    }

    /**
     * Leg 2: each company's books against each currency a reader reports in.
     *
     * Probed at the end of every month of the period rather than on every day of it. A rate is a
     * step function carried forward inside a tolerance window, so a month whose last day resolves
     * has a rate governing the whole of it, and the last day is the hardest day in the month to
     * satisfy. Five years of two companies in two reporting currencies is 240 probes against the
     * 3,650 a per-day sweep would make, answered from rate series the converter has already loaded.
     *
     * @return array{missing: list<array<string, mixed>>, examined: int}
     */
    private function bookToReporting(AuditScope $scope): array
    {
        $currencies = $this->reportingCurrencies();

        $companies = Company::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $scope->companyIds)
            ->get(['id', 'currency_code']);

        $missing = [];
        $examined = 0;

        foreach ($companies as $company) {
            $book = strtoupper((string) $company->currency_code);

            if ($book === '') {
                continue;
            }

            foreach ($currencies as $reporting) {
                if ($reporting === $book) {
                    continue;
                }

                foreach ($this->monthEnds($scope) as $on) {
                    $examined++;

                    if ($this->converter->canConvert($book, $reporting, $on, (int) $company->id)) {
                        continue;
                    }

                    $missing[] = [
                        'kind' => 'rate',
                        'reference' => $book.' → '.$reporting,
                        'company_id' => (int) $company->id,
                        'date' => $on->toDateString(),
                        'documents' => 0,
                        'leg' => 'book_to_reporting',
                    ];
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
    private function monthEnds(AuditScope $scope): array
    {
        $end = CarbonImmutable::parse($scope->range->endDate())->startOfDay();
        $cursor = CarbonImmutable::parse($scope->range->startDate())->startOfDay();
        $days = [];

        while ($cursor <= $end && count($days) < self::MAX_DAYS) {
            $monthEnd = $cursor->endOfMonth()->startOfDay();
            $days[] = $monthEnd > $end ? $end : $monthEnd;
            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $days;
    }
}
