<?php

declare(strict_types=1);

namespace Tests\Unit\Subscriptions;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Nothing the owner reads is normalised by `BillingPeriod`, and the documents must not say it is.
 *
 * `BillingPeriod::monthlyFrom()` and `annualFrom()` restate an amount per month and per year using
 * the mean Gregorian month, and `BillingPeriodTest` proves the arithmetic in eighty-odd
 * assertions. What they do not do is produce a published figure: `recurring_revenue` and
 * `annual_recurring_revenue` are `SUM(f.recurring_monthly)` — Odoo's own monthly amount, read from
 * the record — and nothing in `app/` calls either method.
 *
 * That gap is why `subscription_revenue`'s methodology, printed under the figures in the Reports
 * Centre, could say the platform performed arithmetic it never performed. The methodology text and
 * the metric expression live in different files and nothing compared them, and the real and more
 * important caveat — that for a weekly or a daily cycle there IS no exact monthly equivalent and
 * the amount is whatever Odoo's field says — was stated nowhere a reader of the report would see.
 *
 * So this is a sentry on the fact the methodology now states. If a caller appears in `app/`, the
 * platform HAS started deriving a monthly figure somewhere, and the methodology, the registry's
 * own comment and `BillingPeriod`'s docblock all have to be re-read against it. A source scan and
 * not an architecture-test indirection: the question is literally "does this string occur in the
 * application", and the answer should be visible in the failure message.
 */
final class BillingPeriodNormalisationTest extends TestCase
{
    /** @return list<string> */
    private function callersIn(string $method): array
    {
        $root = dirname(__DIR__, 3).'/app';
        $found = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            if (str_contains($contents, $method.'(')) {
                $found[] = str_replace($root.'/', '', $file->getPathname());
            }
        }

        sort($found);

        return $found;
    }

    #[Test]
    public function no_published_figure_is_derived_from_a_billing_cycle(): void
    {
        foreach (['monthlyFrom', 'annualFrom'] as $method) {
            $callers = array_values(array_filter(
                $this->callersIn('->'.$method),
                static fn (string $path): bool => $path !== 'Domain/Business/Subscriptions/BillingPeriod.php',
            ));

            self::assertSame(
                [],
                $callers,
                "BillingPeriod::{$method}() now has an application caller. The recurring-revenue "
                .'figures are Odoo\'s own monthly amount, read and not derived, and three places '
                .'say so in those words: the `subscription_revenue` report methodology, '
                .'MetricRegistry\'s comment above `recurring_revenue`, and BillingPeriod\'s own '
                .'docblock. If something now derives a monthly figure, all three are wrong.',
            );
        }
    }

    /**
     * The one thing this class does put in front of a reader: which cycles restate exactly.
     *
     * `isExactInMonths()` and `monthsPerCycle()` DO reach production, through
     * `BillingPeriod::toArray()`, which is what the coverage payload's `periods` entries carry.
     * Asserted so that the distinction the methodology now draws — convention published as a
     * property of the cycle, not as a caveat on each amount — keeps a caller.
     */
    #[Test]
    public function the_convention_travels_on_the_period_payload(): void
    {
        self::assertNotSame(
            [],
            $this->callersIn('->toArray'),
            'BillingPeriod::toArray() is how `exact` and `months_per_cycle` reach a client',
        );
    }
}
