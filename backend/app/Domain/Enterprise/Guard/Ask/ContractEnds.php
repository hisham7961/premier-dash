<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Technology\Rentals;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\FabricResource;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** A licence, a name or a certificate ends soon, or goes on and is paid again unless somebody says no. */
final class ContractEnds extends OverACompany
{
    protected const USUAL = ['days' => '30', 'urgent_days' => '7', 'at_most' => '5'];

    public function __construct(string $key, string $right, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $today = $this->clock->today($company);
        $until = $today->addDays((int) $this->at('days'))->toDateString();
        $all = Rentals::of((int) $company->id);

        if ($all->isEmpty()) {
            return self::cannot('no_resources');
        }

        $dated = $all->filter(static fn (FabricResource $one): bool => ($one->ends_on ?? $one->renews_on) !== null);

        if ($dated->isEmpty()) {
            return self::cannot('no_dates');
        }

        $on = static fn (FabricResource $one): string => ($one->ends_on ?? $one->renews_on)->toDateString();

        return $dated->filter(static fn (FabricResource $one): bool => $on($one) >= $today->toDateString() && $on($one) <= $until)->sortBy($on)->take((int) $this->at('at_most'))->map(function (FabricResource $one) use ($today, $on): Insight {
            $left = (int) $today->startOfDay()->diffInDays(CarbonImmutable::parse($on($one), $today->timezone));
            // One that goes on by itself is paid. One that ends stops what hangs on it.
            $ends = $one->ends_on !== null;

            return $this->found($ends ? 'ends' : 'renews', ['name' => $one->name, 'day' => $on($one), 'n' => $left], $ends && $left <= (int) $this->at('urgent_days') ? Insight::URGENT : Insight::NOTABLE, ['days' => $left, 'on' => $on($one), 'kind' => $one->kind], max(1, 400 - $left),
                ['/enterprise/technology', ['view' => 'technology.licences']], 'resource:'.$one->id);
        })->values()->all();
    }
}
