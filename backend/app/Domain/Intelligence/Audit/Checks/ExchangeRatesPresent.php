<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Money\CurrencyConverter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Days on which a foreign-currency document was posted and no rate governs.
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
            'en' => 'Every distinct company, currency and posting date on which a document was '
                .'issued in a currency other than its company\'s is put to the application\'s own '
                .'converter. A day the converter would refuse is reported with the number of '
                .'documents that fall on it.',
            'ar' => 'يُعرَض على محوِّل العملات في التطبيق كل تركيب مختلف من شركة وعملة وتاريخ '
                .'تُرحَّل فيه مستندات بعملة غير عملة شركتها. ويُذكَر كل يوم يرفضه المحوِّل مع عدد '
                .'المستندات الواقعة فيه.',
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

        if ($days->isEmpty()) {
            return CheckResult::notChecked([
                'en' => 'No document in this period was issued in a currency other than its '
                    .'company\'s, so no rate was needed.',
                'ar' => 'لم يصدر في هذه المدة مستند بعملة غير عملة شركته، فلم تلزم أسعار صرف.',
            ]);
        }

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

        if ($missing === []) {
            return CheckResult::clean($days->count());
        }

        return CheckResult::found(
            examined: $days->count(),
            affected: count($missing),
            evidence: array_slice($missing, 0, $scope->evidenceLimit),
            evidenceCapped: count($missing) > $scope->evidenceLimit || $capped,
            figures: [
                'days_without_a_rate' => count($missing),
                'documents_affected' => $documents,
                'days_examined' => $days->count(),
            ],
        );
    }
}
