<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOrder;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * How much one piece of work may take: the least of what the platform lets anything take, what the terms of the
 * employee say, what the work it came from has, and what was asked for. Nobody asks for more than the least.
 */
final class OrderLimits
{
    /** Counted ones. Money has a currency beside it. */
    public const COUNTED = ['tokens', 'seconds', 'pages', 'children', 'attempts'];

    /**
     * @param  array<string, mixed>  $asked  the counted ones, and `money` with `currency`
     * @return array{0: array<string, int|string>, 1: list<string>}
     */
    public static function within(array $asked, ?WorkforceDeploymentVersion $version, ?WorkforceOrder $parent): array
    {
        $problems = array_map(static fn (string $key): string => 'limit_not_known:'.$key, array_diff(array_keys(array_filter($asked, static fn (mixed $one): bool => $one !== null)), [...self::COUNTED, 'money', 'currency']));
        $limits = [];

        foreach (self::COUNTED as $key) {
            $wanted = $asked[$key] ?? null;
            $ceilings = array_filter([config('premier.workforce.ceilings')[$key] ?? null, $version?->terms['limits'][$key] ?? null, $parent?->limits[$key] ?? null], is_numeric(...));
            $most = $ceilings === [] ? null : (int) min($ceilings);

            if ($wanted !== null && (! is_int($wanted) || $wanted < ($key === 'children' ? 0 : 1))) {
                $problems[] = 'limit_is_no_number:'.$key;
            } elseif ($wanted !== null && $most !== null && $wanted > $most) {
                $problems[] = 'limit_is_above_the_highest:'.$key;
            }

            $limits[$key] = $wanted ?? $most;
        }

        [$money, $moreProblems] = self::money($asked, $version, $parent);

        return [array_filter($limits + $money, static fn (mixed $one): bool => $one !== null), array_values([...$problems, ...$moreProblems])];
    }

    /** @return array{0: array<string, string>, 1: list<string>} */
    private static function money(array $asked, ?WorkforceDeploymentVersion $version, ?WorkforceOrder $parent): array
    {
        $ceilings = array_values(array_filter([
            [$version?->terms['budget']['run'] ?? null, $version?->terms['budget']['currency'] ?? null],
            [$parent?->limits['money'] ?? null, $parent?->limits['currency'] ?? null],
        ], static fn (array $one): bool => $one[0] !== null && $one[1] !== null));

        try {
            $wanted = ($asked['money'] ?? null) === null ? null : BigDecimal::of((string) $asked['money']);
        } catch (MathException) {
            return [[], ['limit_is_no_number:money']];
        }

        $currency = $wanted === null ? ($ceilings[0][1] ?? null) : ($asked['currency'] ?? null);

        if ($wanted !== null && ($wanted->isNegative() || ! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1)) {
            return [[], ['limit_is_no_number:money']];
        }

        // Two currencies are not compared: what is not known to be less may be more.
        if (array_any($ceilings, static fn (array $one): bool => $one[1] !== $currency)) {
            return [[], ['limit_in_another_currency']];
        }

        $most = array_reduce($ceilings, static fn (?BigDecimal $least, array $one): BigDecimal => $least === null || BigDecimal::of((string) $one[0])->isLessThan($least) ? BigDecimal::of((string) $one[0]) : $least);

        if ($wanted !== null && $most !== null && $wanted->isGreaterThan($most)) {
            return [[], ['limit_is_above_the_highest:money']];
        }

        $sum = $wanted ?? $most;

        return [$sum === null ? [] : ['money' => (string) $sum, 'currency' => (string) $currency], []];
    }
}
