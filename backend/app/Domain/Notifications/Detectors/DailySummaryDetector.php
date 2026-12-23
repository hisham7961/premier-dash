<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\User;

/**
 * Yesterday, in one line, once each morning.
 *
 * Per person, in their own reporting currency and across their own companies, with each
 * figure coming from the same metric the dashboard uses — permission guard included. A
 * figure the reader may not see is not in their summary, and a figure that is unavailable is
 * left out rather than rendered as zero: "sales 0" and "sales unknown" are different
 * statements, and only one of them is ever true by accident.
 *
 * If nothing can be said, nothing is sent. An empty summary every morning teaches people to
 * ignore the channel.
 */
final class DailySummaryDetector implements Detector
{
    use MoneyPhrase;

    public function __construct(
        private readonly SalesMetrics $sales,
        private readonly FinanceMetrics $finance,
    ) {}

    public function type(): string
    {
        return NotificationTypes::DAILY_SUMMARY;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $users = User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission(Permissions::DASHBOARD_VIEW));

        foreach ($users as $user) {
            $candidate = $this->forUser($user, $window);

            if ($candidate !== null) {
                yield $candidate;
            }
        }
    }

    private function forUser(User $user, DetectionWindow $window): ?Candidate
    {
        // Resolved per person, exactly as a request would. The engine resets it afterwards.
        /*
         * Both steps, and the second one alone is not the same thing.
         *
         * `resolve($user)` with no ids returns EVERY company the person may see and never asks
         * `mayCombine()` — so a reader holding companies in two Odoo accounts, and no
         * `reports.view_combined`, was served a combined figure spanning both in a notification
         * they never asked for. §58's "never combine companies by default" in one line, and
         * worse than the interactive path: there is no click to decline.
         *
         * `ScopeSelection::resolve()` is where §7 lives — the remembered choice if it is still
         * authorised, one company otherwise. `DeliverScheduledReports` already does exactly this,
         * for exactly this reason, and these detectors did not.
         */
        $companies = app(CompanyContext::class)->resolve(
            $user,
            app(ScopeSelection::class)->resolve($user, null),
        );

        if ($companies->isEmpty() || $window->restsOnHalfReadBooks($companies->ids())) {
            return null;
        }

        $yesterday = $window->businessToday()->subDay();
        $context = MetricContext::from(
            $companies,
            DateRange::of($yesterday, $yesterday, 'yesterday'),
        );

        $orders = $this->sales->confirmedOrderValue($context);
        $orderCount = $this->sales->confirmedOrderCount($context);
        $invoiced = $this->finance->netInvoicedSales($context);
        $collected = $this->finance->collections($context);

        $lines = [];
        $linesAr = [];
        $data = [
            'date' => $yesterday->toDateString(),
            'currency' => $context->reportingCurrency,
        ];

        if ($orders->isAvailable() && ($money = $orders->money()) !== null) {
            $phrase = $this->phrase($money->toDecimalString(), $money->currency);
            $count = $orderCount->isAvailable() ? (int) $orderCount->decimal() : null;
            $counted = $count !== null ? ' '.self::isolated("({$count})") : '';
            $lines[] = "Orders {$phrase}{$counted}";
            $linesAr[] = "الطلبات {$phrase}{$counted}";
            $data['confirmed_orders'] = $money->toDecimalString();
            $data['confirmed_order_count'] = $count;
        }

        if ($invoiced->isAvailable() && ($money = $invoiced->money()) !== null) {
            $phrase = $this->phrase($money->toDecimalString(), $money->currency);
            $lines[] = "invoiced {$phrase}";
            $linesAr[] = "المبيعات المفوترة {$phrase}";
            $data['net_invoiced_sales'] = $money->toDecimalString();
        }

        if ($collected->isAvailable() && ($money = $collected->money()) !== null) {
            $phrase = $this->phrase($money->toDecimalString(), $money->currency);
            $lines[] = "collected {$phrase}";
            $linesAr[] = "المحصّل {$phrase}";
            $data['collections'] = $money->toDecimalString();
        }

        if ($lines === []) {
            return null;
        }

        return new Candidate(
            type: $this->type(),
            companyId: null,
            dedupeKey: "daily_summary:{$yesterday->toDateString()}",
            severity: 'info',
            title: 'Yesterday: '.PeriodName::day($yesterday->toDateString(), 'en'),
            titleAr: 'ملخص أمس: '.PeriodName::day($yesterday->toDateString(), 'ar'),
            body: implode(', ', $lines).'.',
            bodyAr: implode('، ', $linesAr).'.',
            data: $data,
            deepLink: '/',
            onlyForUserId: (int) $user->id,
            ageExempt: true,
            announceOnFirstRun: true,
            readFrom: $companies->ids(),
        );
    }
}
