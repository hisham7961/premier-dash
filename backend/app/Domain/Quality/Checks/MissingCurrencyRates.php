<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Months in which documents were written in a currency no rate covers.
 *
 * This platform converts every amount at the date of the transaction that produced it, through its
 * own company's base currency, and refuses rather than converting when no rate is within the
 * tolerance. That refusal is correct and it is also invisible: the figure comes back `unavailable`
 * with `missing_exchange_rate`, and an owner who sees one blank tile has no way to learn that it is
 * four months of one currency rather than a bug.
 *
 * So this names the months. Documents are grouped by company, currency and month, and a month is a
 * finding where the mirror holds no rate for that currency against that company's base within the
 * configured tolerance of any day in it.
 *
 * **Per month rather than per document.** A thousand invoices in one month with no rate are one
 * fact, and listing them individually would make the page unreadable while telling a reader nothing
 * the month does not.
 *
 * **A company's own currency needs no rate**, and is excluded rather than reported as covered: a
 * figure already in the base currency is never converted, so there is no rate for it to be missing.
 */
final class MissingCurrencyRates extends MirrorCheck
{
    /** Months reported individually; beyond this the tail is counted. */
    private const MONTHS = 10;

    public function key(): string
    {
        return 'missing_currency_rates';
    }

    public function dataset(): string
    {
        return 'exchange rates';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'collections', 'purchase_cost', 'inventory_value'];
    }

    protected function label(): string
    {
        return 'Missing currency rates';
    }

    protected function labelAr(): string
    {
        return 'أسعار صرف ناقصة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Add the missing rates in Odoo for the months named, then re-run the currency '
                .'rate step. Nothing is estimated meanwhile: a figure with no rate on its own date '
                .'is reported unavailable rather than converted at whatever rate happens to be '
                .'nearest.',
            'ar' => 'أضف الأسعار الناقصة في أودو للأشهر المذكورة، ثم أعد تشغيل خطوة أسعار الصرف. ولا '
                .'شيء يُقدَّر في الأثناء: فالرقم الذي لا سعر لتاريخه يُعرض غير متاح لا محوَّلاً بأي '
                .'سعر يصادف أن يكون الأقرب.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $tolerance = max(1, (int) config('premier.fx_rate_tolerance_days', 31));

        // Documents in a currency that is not their company's own, by month. Sales orders and
        // invoices between them cover every money figure a conversion can reach.
        $used = DB::query()
            ->fromSub(
                DB::table('sales_orders as o')
                    ->join('companies as c', 'c.id', '=', 'o.company_id')
                    ->whereIn('o.company_id', $scope->companyIds)
                    ->whereNull('o.removed_at')
                    ->whereColumn('o.currency_code', '!=', 'c.currency_code')
                    ->selectRaw("o.company_id, c.currency_code as base, o.currency_code as code, to_char(date_trunc('month', o.date_order), 'YYYY-MM') as month, count(*) as documents")
                    ->groupBy('o.company_id', 'c.currency_code', 'o.currency_code', DB::raw("date_trunc('month', o.date_order)"))
                    ->unionAll(
                        DB::table('invoices as i')
                            ->join('companies as c', 'c.id', '=', 'i.company_id')
                            ->whereIn('i.company_id', $scope->companyIds)
                            ->whereNull('i.removed_at')
                            ->whereNotNull('i.invoice_date')
                            ->whereColumn('i.currency_code', '!=', 'c.currency_code')
                            ->selectRaw("i.company_id, c.currency_code as base, i.currency_code as code, to_char(date_trunc('month', i.invoice_date), 'YYYY-MM') as month, count(*) as documents")
                            ->groupBy('i.company_id', 'c.currency_code', 'i.currency_code', DB::raw("date_trunc('month', i.invoice_date)"))
                    ),
                'u'
            )
            ->selectRaw('company_id, base, code, month, sum(documents) as documents')
            ->groupBy('company_id', 'base', 'code', 'month')
            ->orderBy('month')
            ->get();

        if ($used->isEmpty()) {
            return [$this->clean(
                [
                    'en' => 'Every document in scope is in its own company\'s currency, so no '
                        .'conversion is needed and no rate can be missing.',
                    'ar' => 'كل مستند ضمن النطاق بعملة شركته، فلا تحويل مطلوباً ولا سعر يمكن أن ينقص.',
                ],
                ['documents_needing_conversion' => 0],
                $this->mirrorWrittenAt($scope->connectionIds()),
            )];
        }

        /*
         * Coverage for every month at once.
         *
         * This loop used to ask the database once per row — one `exists()` per company, currency
         * pair and month. On the §48 benchmark that was 288 round trips for a single reading of
         * this check, and it grows with the history: a company billing in two currencies for five
         * years asks 120 times before it can say whether anything is missing. Each query was fast
         * and there were simply too many of them.
         *
         * One query now reads the rate dates that could cover any of these months, and the
         * covering is worked out here. A rate dated `d` covers month `M` when
         * `monthStart(M) - tolerance <= d <= monthEnd(M)` — the same test as before, read from the
         * other end: starting at `d`'s own month and walking forward while a month's start is
         * still within the tolerance of `d`.
         */
        $monthKeys = array_keys(array_flip(array_map(
            static fn (object $row): string => (string) $row->month,
            $used->all(),
        )));
        sort($monthKeys);

        $windowStart = date('Y-m-d', strtotime($monthKeys[0].'-01 -'.$tolerance.' days'));
        $windowEnd = date('Y-m-t', strtotime(end($monthKeys).'-01'));

        $rates = DB::table('currency_rates')
            ->whereIn('currency_code', array_values(array_unique(array_map(
                static fn (object $row): string => (string) $row->code,
                $used->all(),
            ))))
            ->whereIn('base_currency_code', array_values(array_unique(array_map(
                static fn (object $row): string => (string) $row->base,
                $used->all(),
            ))))
            ->whereBetween('rate_date', [$windowStart, $windowEnd])
            ->distinct()
            ->get(['currency_code', 'base_currency_code', 'rate_date']);

        // The two `whereIn`s above are a cross product of the codes and the bases, which is a
        // superset of the pairs actually used. Harmless: the key below is the pair itself, so a
        // rate for a combination nobody billed in covers nothing.
        /** @var array<string, true> $covers */
        $covers = [];

        foreach ($rates as $rate) {
            $date = substr((string) $rate->rate_date, 0, 10);
            $reach = strtotime($date.' +'.$tolerance.' days');
            $cursor = strtotime(substr($date, 0, 7).'-01');

            while ($cursor !== false && $cursor <= $reach) {
                $covers[$rate->currency_code.'|'.$rate->base_currency_code.'|'.date('Y-m', $cursor)] = true;
                $cursor = strtotime(date('Y-m-01', $cursor).' +1 month');
            }
        }

        $uncovered = [];

        foreach ($used as $row) {
            if (! isset($covers[$row->code.'|'.$row->base.'|'.$row->month])) {
                $uncovered[] = $row;
            }
        }

        if ($uncovered === []) {
            return [$this->clean(
                [
                    'en' => 'Every month in which a document was written in another currency has a '
                        .'rate within '.$tolerance.' days of it.',
                    'ar' => 'كل شهر كُتب فيه مستند بعملة أخرى له سعر ضمن '.$tolerance.' يوماً منه.',
                ],
                ['months_checked' => $used->count(), 'tolerance_days' => $tolerance],
                $this->mirrorWrittenAt($scope->connectionIds()),
            )];
        }

        $findings = [];

        foreach (array_slice($uncovered, 0, self::MONTHS) as $row) {
            $company = (int) $row->company_id;
            $connectionId = $scope->connectionOf($company);
            $documents = (int) $row->documents;

            $findings[] = $this->confirmed(
                Finding::HIGH,
                [
                    'en' => 'No '.$row->code.' rate covers '.$row->month,
                    'ar' => 'لا سعر لـ'.$row->code.' يغطّي '.$row->month,
                ],
                [
                    'en' => $documents.' document'.($documents === 1 ? '' : 's').' that month are in '
                        .$row->code.' and this company reports in '.$row->base.'. The mirror holds '
                        .'no rate between them within '.$tolerance.' days of that month, so every '
                        .'figure over those documents is reported unavailable rather than converted '
                        .'at a rate nobody recorded.',
                    'ar' => $documents.' مستنداً في ذلك الشهر بعملة '.$row->code.' وهذه الشركة تُبلّغ '
                        .'بـ'.$row->base.'. ولا تحوي المرآة سعراً بينهما ضمن '.$tolerance.' يوماً من '
                        .'ذلك الشهر، فكل رقم على تلك المستندات يُعرض غير متاح لا محوَّلاً بسعر لم '
                        .'يسجّله أحد.',
                ],
                [
                    'month' => $row->month,
                    'currency' => $row->code,
                    'base_currency' => $row->base,
                    'documents' => $documents,
                    'tolerance_days' => $tolerance,
                ],
                $connectionId,
                $scope->connectionName($connectionId),
                $company,
                $scope->companyName($company),
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        if (count($uncovered) > self::MONTHS) {
            $rest = array_slice($uncovered, self::MONTHS);
            $findings[] = $this->warning(
                Finding::MEDIUM,
                [
                    'en' => count($rest).' further months have no rate either',
                    'ar' => 'و'.count($rest).' شهراً آخر بلا سعر أيضاً',
                ],
                [
                    'en' => 'The '.self::MONTHS.' earliest are listed above. Between them these '
                        .'months hold '.array_sum(array_map(static fn ($r): int => (int) $r->documents, $rest))
                        .' further documents whose figures cannot be converted.',
                    'ar' => 'أقدم '.self::MONTHS.' مذكورة أعلاه. وتحوي هذه الأشهر بينها '
                        .array_sum(array_map(static fn ($r): int => (int) $r->documents, $rest))
                        .' مستنداً آخر لا يمكن تحويل أرقامها.',
                ],
                ['further_months' => count($rest)],
            );
        }

        return $findings;
    }
}
