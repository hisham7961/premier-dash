<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;

/**
 * What one approved penalty rule charges for one lateness.
 *
 * {@see PenaltySchedule} reads the rule and does the arithmetic, as it does for the risk register, so
 * that the two can never put different prices on one delay. What is added here is which amounts the
 * rule is put to: a tax paid in two parts was late twice, each for its own days.
 *
 * Every figure is an estimate. Whether an authority will charge any of it is the authority's to say.
 */
final class LatenessCharge
{
    private const BASIS = 'What an approved rule charges for the days counted here. No authority has charged it.';

    private const BASIS_AR = 'ما تنص عليه قاعدة معتمدة عن الأيام المحسوبة هنا، ولم تطالب به أي جهة.';

    /** @return array{figure: Metric, counted: list<array<string, mixed>>, reached_the_cap: string} */
    public static function of(PenaltySchedule $schedule, Lateness $late): array
    {
        $put = self::whatItIsPutTo($schedule, $late);

        if ($put instanceof Metric) {
            return ['figure' => $put, 'counted' => [], 'reached_the_cap' => 'no'];
        }

        $counted = [];
        $low = $high = null;

        foreach ($put as $one) {
            [$charged] = $schedule->charge($one['amount'], $late->since, $one['until'], null);

            if ($charged === null) {
                return ['figure' => self::notPriced(), 'counted' => [], 'reached_the_cap' => 'no'];
            }

            $low = $low === null ? $charged['low'] : $low->plus($charged['low']);
            $high = $high === null ? $charged['high'] : $high->plus($charged['high']);
            $counted[] = [
                'on' => $one['amount'] === null ? null : self::as($late->due, $one['amount']),
                'late_from' => $late->since->toDateString(),
                'late_until' => $one['until']->toDateString(),
                'days_late' => (int) $late->since->diffInDays($one['until']),
                'paid_since' => $one['paid_since'],
                'periods' => $charged['working']['periods'],
                'reached_the_cap' => $charged['working']['reached_the_cap'],
                'charge' => self::estimate($charged['low'], $charged['high']),
            ];
        }

        $capped = array_values(array_unique(array_column($counted, 'reached_the_cap')));

        return [
            // Nothing was due, so a share of it is nothing. That is an answer and not a gap.
            'figure' => $low === null || $high === null
                ? self::estimate(Money::zero((string) $late->due->money()?->currency), Money::zero((string) $late->due->money()?->currency))
                : self::estimate($low, $high),
            'counted' => $counted,
            'reached_the_cap' => count($capped) === 1 ? $capped[0] : ($capped === [] ? 'no' : 'on_part_of_it'),
        ];
    }

    /**
     * The amounts, each with the days it was late, or why the rule cannot be put to anything here.
     *
     * @return list<array{amount: ?Money, until: CarbonImmutable, paid_since: bool}>|Metric
     */
    private static function whatItIsPutTo(PenaltySchedule $schedule, Lateness $late): array|Metric
    {
        if ($schedule->needsACount()) {
            return self::notHere(
                'This rule charges for each time something happened, and how often it did is not on record here.',
                'تفرض هذه القاعدة مبلغاً عن كل مرة وقع فيها الأمر، وعدد المرات غير مسجَّل هنا.',
            );
        }

        // Whether anything was paid late is not known, and a charge for it would say that it was.
        if ($late->breach === RuleOutcome::LATE_PAYMENT && $late->late instanceof Metric) {
            return $late->late;
        }

        if (! $schedule->needsABase()) {
            return [['amount' => null, 'until' => $late->until, 'paid_since' => ! $late->goesOn]];
        }

        return match ($schedule->chargedOn) {
            'unpaid_tax' => self::onWhatWasNotPaid($late),
            'tax_due' => self::onTheWholeTax($late),
            null => self::notHere(
                'This rule states a percentage and does not say of what.', 'تذكر هذه القاعدة نسبة مئوية ولا تقول من أي مبلغ.',
            ),
            default => self::notHere(
                'This rule takes a percentage of '.$schedule->terms()['charged_on_label'].', which is not known here.',
                'تأخذ هذه القاعدة نسبة من '.$schedule->terms()['charged_on_label_ar'].'، وهذا غير معروف هنا.',
            ),
        };
    }

    /** @return list<array{amount: Money, until: CarbonImmutable, paid_since: bool}>|Metric */
    private static function onWhatWasNotPaid(Lateness $late): array|Metric
    {
        if ($late->late instanceof Metric) {
            return $late->late;
        }

        // A return is late once, on all that was unpaid on its day. Money is late part by part.
        if ($late->breach === RuleOutcome::LATE_FILING) {
            $unpaid = array_reduce($late->late, static fn (?Money $sum, array $part): Money => $sum === null ? $part['amount'] : $sum->plus($part['amount']));

            return $unpaid === null ? [] : [['amount' => $unpaid, 'until' => $late->until, 'paid_since' => ! $late->goesOn]];
        }

        return array_map(static fn (array $part): array => [
            'amount' => $part['amount'], 'until' => $part['until'], 'paid_since' => ! $part['unpaid'],
        ], $late->late);
    }

    /** @return list<array{amount: Money, until: CarbonImmutable, paid_since: bool}>|Metric */
    private static function onTheWholeTax(Lateness $late): array|Metric
    {
        $due = $late->due->money();

        return match (true) {
            $due === null => $late->due,
            ! $due->isPositive() => [],
            default => [['amount' => $due, 'until' => $late->until, 'paid_since' => ! $late->goesOn]],
        };
    }

    private static function estimate(Money $low, Money $high): Metric
    {
        return $low->compareTo($high) === 0
            ? Metric::estimated($low, self::BASIS, [], self::BASIS_AR)
            : Metric::range($low, $high, self::BASIS, [], self::BASIS_AR);
    }

    /** An amount of a tax that was itself worked out is an estimate too, and says so. */
    private static function as(Metric $due, Money $amount): Metric
    {
        return $due->state === Metric::OK ? Metric::ok($amount) : Metric::estimated($amount, (string) $due->basis, [], $due->basisAr);
    }

    private static function notHere(string $why, string $whyAr): Metric
    {
        return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, $why, [], $whyAr);
    }

    private static function notPriced(): Metric
    {
        return self::notHere('This rule cannot be put to what is on record here.', 'لا يمكن تطبيق هذه القاعدة على ما هو مسجَّل هنا.');
    }
}
