<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\Definition\ReportCatalogue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The subscription report says where its monthly figure comes from, and it comes from Odoo.
 *
 * The methodology claimed the figure was "each contract normalised to a month using the mean
 * Gregorian month". `BillingPeriod::monthlyFrom()` does exactly that — and nothing in `app/`
 * calls it. Every published monthly amount is `sales_orders.recurring_monthly`, which is what
 * Odoo itself computed and the mirror copied, so the sentence described a conversion that never
 * ran. An owner reading it would have gone looking for a 30.44-day month in a figure that has
 * no such thing in it, and would have concluded a weekly contract had been converted when it
 * had not.
 *
 * The companion to this is `tests/Unit/Subscriptions/BillingPeriodNormalisationTest`, which
 * fails if either normalisation method ever gains an application caller. Between them: the
 * sentence says what happens, and the code cannot start doing something else without a test
 * going red.
 */
final class SubscriptionReportMethodologyTest extends TestCase
{
    #[Test]
    public function the_subscription_report_credits_odoo_with_the_monthly_figure(): void
    {
        $report = ReportCatalogue::get('subscription_revenue');

        self::assertNotNull($report->methodology);
        self::assertStringContainsString('as Odoo itself computes it', (string) $report->methodology);
        self::assertStringContainsString('not derived here', (string) $report->methodology);

        // The claim that was false, in both languages.
        self::assertStringNotContainsString('Gregorian', (string) $report->methodology);
        self::assertStringNotContainsString('متوسط الشهر الميلادي', (string) $report->methodologyAr);

        // And the limit that is real: a weekly cycle has no exact monthly equivalent, so the
        // reader is pointed at the dimension that says which cycle a row is on.
        self::assertStringContainsString('grouping by billing cycle', (string) $report->methodology);
        self::assertStringContainsString('أودو نفسه', (string) $report->methodologyAr);
        self::assertStringContainsString('دورة الفوترة', (string) $report->methodologyAr);
    }
}
