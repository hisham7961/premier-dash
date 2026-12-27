<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Technology\Rentals;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Technology\Idle;
use App\Domain\Intelligence\Technology\IdleResources;
use App\Models\LegalEntity;

/** Something is paid every month and hardly used: seats nobody has, a server that is off or does nothing. One whose use nobody tells is not idle. */
final class PaidAndIdle extends OverACompany
{
    protected const USUAL = ['at_most' => '5'];

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $all = Rentals::seen((int) $company->id, $days);

        if ($all === []) {
            return self::cannot('no_resources');
        }

        // Without a price it may be free, and then nothing is lost by it. The same thing in two places is asked by itself.
        $told = IdleResources::among($all);
        $idle = array_values(array_filter($told['idle'], static fn (Idle $one): bool => $one->why !== Idle::TWICE && $one->aMonth->money()?->isPositive() === true));

        return $idle === [] && count($told['not_watched']) === count($all) ? self::cannot('use_not_told') : array_map(fn (Idle $one): Insight => $this->found('idle_'.$one->why, ['name' => $one->what->name, 'amount' => self::words($one->aMonth), ...array_map(strval(...), $one->evidence)], Insight::NOTABLE,
            ['a_month' => self::words($one->aMonth), ...$one->evidence], self::number($one->aMonth) ?? 1, ['/enterprise/technology', ['view' => 'technology.'.($one->why === Idle::EMPTY_SEATS ? 'licences' : 'clouds')]], 'resource:'.$one->what->key), array_slice($idle, 0, (int) $this->at('at_most')));
    }
}
