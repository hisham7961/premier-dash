<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\MoneyAnomalies;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What stands out in the movements of a bank: twice the same, a fee nobody knew, one nobody explains, a balance the
 * movements do not come to, an amount far from the usual. Each asks for a look and concludes nothing.
 */
final class MoneyAnomalies
{
    public const TWICE = 'twice';

    public const FEE_NEW = 'fee_new';

    public const FEE_HIGHER = 'fee_higher';

    public const RATE_HIGHER = 'rate_higher';

    public const UNEXPLAINED = 'unexplained';

    public const GAP = 'gap';

    public const UNUSUAL = 'unusual';

    /** The most pressing first: what is missing makes every other figure doubtful. */
    public const KINDS = [self::GAP, self::TWICE, self::UNEXPLAINED, self::FEE_NEW, self::FEE_HIGHER, self::RATE_HIGHER, self::UNUSUAL];

    /** So long a movement may wait before anybody wonders. */
    public const DAYS_TO_EXPLAIN = 7;

    /** Fewer say nothing of what is usual. */
    public const LEAST_TO_KNOW_THE_USUAL = 20;

    public const LEAST_FEES = 5;

    public const LEAST_PAYMENTS = 30;

    /** So many times the usual distance from the middle. */
    private const FAR = 8;

    /** Days before the new ones that say what is usual. */
    public const LOOKS_BACK = 90;

    /**
     * @param  list<Moved>  $movements  of the days asked for and of `LOOKS_BACK` days before them
     * @param  list<BalanceStep>  $steps
     * @param  list<FeeRate>  $rates
     * @return list<Question>
     */
    public static function in(array $movements, array $steps, array $rates, string $from, string $today): array
    {
        $new = array_values(array_filter($movements, static fn (Moved $one): bool => $one->day >= $from));
        $found = [...self::gaps($steps), ...self::twice($new), ...self::unexplained($new, $today), ...self::fees($movements, $from), ...self::rates($rates), ...self::unusual($movements, $from)];
        $order = array_flip(self::KINDS);
        usort($found, static fn (Question $one, Question $other): int => [$order[$one->kind], $other->day, $one->key] <=> [$order[$other->kind], $one->day, $other->key]);

        return $found;
    }

    /**
     * The closing balances of an account one after the other, with what was moved in between.
     *
     * @param  list<array{source: int, day: string, amount: Money}>  $closing  in any order
     * @param  list<Moved>  $movements  everything that was booked, what was taken back with it
     * @return list<BalanceStep>
     */
    public static function steps(array $closing, array $movements): array
    {
        $by = [];

        foreach ($closing as $one) {
            $by[$one['source'].$one['amount']->currency][$one['day']] = $one;
        }

        $moved = self::ofEachAccount($movements);
        $steps = [];

        foreach ($by as $account => $balances) {
            ksort($balances);
            $balances = array_values($balances);
            $its = $moved[$account] ?? [];
            usort($its, static fn (Moved $one, Moved $other): int => $one->day <=> $other->day);
            $at = 0;

            foreach ($balances as $next => $one) {
                $sum = Money::zero($one['amount']->currency);

                for (; $at < count($its) && $its[$at]->day <= $one['day']; $at++) {
                    $sum = $sum->plus($its[$at]->amount);
                }

                if ($next > 0) {
                    $steps[] = new BalanceStep($one['source'], $balances[$next - 1]['day'], $one['day'], $balances[$next - 1]['amount'], $one['amount'], $sum);
                }
            }
        }

        return $steps;
    }

    /**
     * @param  list<BalanceStep>  $steps
     * @return list<Question>
     */
    private static function gaps(array $steps): array
    {
        $found = [];

        foreach ($steps as $one) {
            $missing = $one->after->minus($one->before)->minus($one->moved);

            if (! $missing->isZero()) {
                $found[] = new Question(self::GAP, "gap:{$one->source}:{$one->after->currency}:{$one->from}:{$one->to}", $one->source, $one->to, Metric::ok($missing), with: ['from' => $one->from, 'to' => $one->to]);
            }
        }

        return $found;
    }

    /**
     * @param  list<Moved>  $movements
     * @return list<Question>
     */
    private static function twice(array $movements): array
    {
        $same = [];

        foreach ($movements as $one) {
            // Without the other side two equal amounts on one day are two sales as easily as one told twice.
            if ($one->side !== null) {
                $same[implode('|', [$one->source, $one->day, $one->amount->currency, $one->amount->toDecimalString(), $one->side])][] = $one;
            }
        }

        return array_values(array_map(static fn (array $some): Question => new Question(
            self::TWICE, 'twice:'.min(array_column($some, 'id')), $some[0]->source, $some[0]->day, Metric::ok($some[0]->amount), array_column($some, 'id'), ['n' => count($some)],
        ), array_filter($same, static fn (array $some): bool => count($some) > 1)));
    }

    /**
     * @param  list<Moved>  $movements
     * @return list<Question>
     */
    private static function unexplained(array $movements, string $today): array
    {
        $until = CarbonImmutable::parse($today)->subDays(self::DAYS_TO_EXPLAIN)->toDateString();

        return array_values(array_map(static fn (Moved $one): Question => new Question(
            self::UNEXPLAINED, 'unexplained:'.$one->id, $one->source, $one->day, Metric::ok($one->amount), [$one->id], ['days' => (int) CarbonImmutable::parse($one->day)->diffInDays(CarbonImmutable::parse($today))],
        ), array_filter($movements, static fn (Moved $one): bool => ! $one->isExplained && $one->day <= $until)));
    }

    /**
     * @param  list<Moved>  $movements
     * @return list<Question>
     */
    private static function fees(array $movements, string $from): array
    {
        $found = [];

        foreach (self::ofEachAccount($movements) as $some) {
            $fees = array_values(array_filter($some, static fn (Moved $one): bool => $one->kind === 'fee' && $one->amount->isNegative()));
            $before = array_values(array_filter($fees, static fn (Moved $one): bool => $one->day < $from));
            $new = array_values(array_filter($fees, static fn (Moved $one): bool => $one->day >= $from));
            $wasTold = count(array_filter($some, static fn (Moved $one): bool => $one->day < $from));

            if ($new === []) {
                continue;
            }

            if ($before === []) {
                // An account nobody read before has no fee that is new.
                if ($wasTold >= self::LEAST_TO_KNOW_THE_USUAL) {
                    $found[] = new Question(self::FEE_NEW, 'fee_new:'.$new[0]->id, $new[0]->source, $new[0]->day, Metric::ok($new[0]->amount->abs()), [$new[0]->id], ['days' => self::LOOKS_BACK]);
                }

                continue;
            }

            if (count($before) < self::LEAST_FEES) {
                continue;
            }

            $highest = array_reduce($before, static fn (Money $most, Moved $one): Money => $one->amount->abs()->compareTo($most) > 0 ? $one->amount->abs() : $most, Money::zero($before[0]->amount->currency));

            foreach ($new as $one) {
                if ($one->amount->abs()->compareTo($highest) > 0) {
                    $found[] = new Question(self::FEE_HIGHER, 'fee_higher:'.$one->id, $one->source, $one->day, Metric::ok($one->amount->abs()), [$one->id], ['n' => count($before), 'most' => $highest->rounded()->toDecimalString().' '.$highest->currency]);
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<FeeRate>  $rates
     * @return list<Question>
     */
    private static function rates(array $rates): array
    {
        $found = [];

        foreach ($rates as $one) {
            if ($one->now->decimal() === null || $one->before->decimal() === null || min($one->payments, $one->paymentsBefore) < self::LEAST_PAYMENTS) {
                continue;
            }

            // A tenth more than before and at least a tenth of a point: less than that is the mix of cards.
            $before = BigDecimal::of($one->before->decimal());
            $more = BigDecimal::of($one->now->decimal())->minus($before);

            if ($more->isGreaterThanOrEqualTo('0.1') && $more->multipliedBy(10)->isGreaterThanOrEqualTo($before)) {
                $found[] = new Question(self::RATE_HIGHER, 'rate_higher:'.$one->source.':'.$one->day, $one->source, $one->day, null, with: [
                    'now' => (string) BigDecimal::of($one->now->decimal())->strippedOfTrailingZeros(), 'before' => (string) $before->strippedOfTrailingZeros(), 'n' => $one->payments,
                ]);
            }
        }

        return $found;
    }

    /**
     * @param  list<Moved>  $movements
     * @return list<Question>
     */
    private static function unusual(array $movements, string $from): array
    {
        $found = [];

        foreach ([static fn (Moved $one): bool => $one->amount->isPositive(), static fn (Moved $one): bool => $one->amount->isNegative()] as $isThisWay) {
            foreach (self::ofEachAccount(array_values(array_filter($movements, $isThisWay))) as $some) {
                $before = array_values(array_filter($some, static fn (Moved $one): bool => $one->day < $from));

                if (count($before) < self::LEAST_TO_KNOW_THE_USUAL) {
                    continue;
                }

                $middle = self::middle(array_map(static fn (Moved $one): BigDecimal => $one->amount->amount->abs(), $before));
                $away = self::middle(array_map(static fn (Moved $one): BigDecimal => $one->amount->amount->abs()->minus($middle)->abs(), $before));
                // Where all are alike nothing is far from anything: then it has to be several times as much.
                $most = $away->isZero() ? $middle->multipliedBy(self::FAR) : $middle->plus($away->multipliedBy(self::FAR));

                foreach ($some as $one) {
                    if ($one->day >= $from && $one->amount->amount->abs()->isGreaterThan($most)) {
                        $found[] = new Question(self::UNUSUAL, 'unusual:'.$one->id, $one->source, $one->day, Metric::ok($one->amount), [$one->id], ['n' => count($before), 'usual' => Money::of($middle, $one->amount->currency)->rounded()->toDecimalString().' '.$one->amount->currency]);
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<Moved>  $movements
     * @return array<string, non-empty-list<Moved>>
     */
    private static function ofEachAccount(array $movements): array
    {
        $by = [];

        foreach ($movements as $one) {
            $by[$one->source.$one->amount->currency][] = $one;
        }

        return $by;
    }

    /** @param  non-empty-list<BigDecimal>  $amounts */
    private static function middle(array $amounts): BigDecimal
    {
        usort($amounts, static fn (BigDecimal $one, BigDecimal $other): int => $one->compareTo($other));

        return $amounts[intdiv(count($amounts), 2)];
    }
}
