<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Operations\Rented;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;

/** The same tool is paid in more than one place. Whether that is meant, somebody who uses it says. */
final class PaidTwice extends OverACompany
{
    protected const USUAL = ['at_most' => '3'];

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $all = Rented::of([(int) $company->id]);

        if ($all === []) {
            return self::cannot('no_resources');
        }

        $found = [];

        foreach (Rented::together($all) as $its) {
            $paid = array_values(array_filter($its, static fn (array $one): bool => $one['price']?->isPositive() === true));

            // The same name twice in one place are two seats or two machines, and no mistake.
            if (count(array_unique(array_column($paid, 'source'))) < 2) {
                continue;
            }

            $sum = array_reduce($paid, static fn (?Money $all, array $one): ?Money => $all === null || $all->currency !== $one['price']->currency ? $all ?? $one['price'] : $all->plus($one['price']));
            $places = array_values(array_unique(array_column($paid, 'from')));
            $found[] = $this->found('twice', ['name' => $paid[0]['name'], 'n' => count($places), 'amount' => self::amount($sum), 'places' => implode(', ', array_map(static fn (string $one): string => trim(explode('·', $one)[0]), $places))], Insight::NOTABLE, ['places' => count($places), 'a_month' => self::amount($sum)], $sum->amount,
                ['/enterprise/excellence', ['view' => 'excellence.twice']], 'tool:'.mb_substr($paid[0]['kind'].':'.Rented::sameName($paid[0]['name']), 0, 160));
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }
}
