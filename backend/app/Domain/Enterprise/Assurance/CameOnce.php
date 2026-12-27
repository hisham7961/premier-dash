<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use Brick\Math\BigDecimal;

/**
 * Counts what came in of several cases and leaks so that no payment is in it twice. Pure: amounts in, amounts out.
 *
 * What is of one sale counts as much as the largest of those that tell of it. A payout holds many sales and does not say of
 * which of them its missing part was: of it counts what is more than came in of those sales already.
 */
final class CameOnce
{
    /**
     * @param  array<int|string, array{by: array<string, string>, came: string, sales: list<string>}>  $of  in one currency; `by` where it is known what came in of each sale
     * @return array<int|string, string> how much of each counts
     */
    public static function among(array $of): array
    {
        $taken = $wide = $counts = [];
        $isWide = static fn (array $one): bool => $one['by'] === [] && count($one['sales']) > 1;

        foreach ($of as $at => $one) {
            if ($isWide($one)) {
                continue;
            }

            $counts[$at] = BigDecimal::zero();

            foreach ($one['by'] !== [] ? $one['by'] : [$one['sales'][0] ?? 'only:'.$at => $one['came']] as $sale => $came) {
                $before = $taken[$sale] ?? BigDecimal::zero();
                $taken[$sale] = BigDecimal::max($before, $came);
                $counts[$at] = $counts[$at]->plus($taken[$sale])->minus($before);
            }
        }

        foreach (array_filter($of, $isWide) as $at => $one) {
            $sales = array_flip($one['sales']);
            $left = array_reduce(array_intersect_key($taken, $sales), static fn (BigDecimal $left, BigDecimal $its): BigDecimal => $left->minus($its), BigDecimal::of($one['came']));

            foreach ($wide as [$theirs, $came]) {
                $left = array_intersect_key($theirs, $sales) === [] ? $left : $left->minus($came);
            }

            $counts[$at] = BigDecimal::max(BigDecimal::zero(), $left);
            $wide[] = [$sales, $counts[$at]];
        }

        return array_map(static fn (BigDecimal $one): string => (string) $one->toScale(6), $counts);
    }
}
