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

        $subject = static fn (FabricResource $one): string => 'resource:'.$one->id;
        // One that ended while its matter was open is not over by that: nobody said what became of it.
        $isPast = fn (FabricResource $one): bool => $one->ends_on !== null && $on($one) < $today->toDateString() && in_array($subject($one), $this->stands()->subjects, true);

        return $dated->filter(static fn (FabricResource $one): bool => $isPast($one) || ($on($one) >= $today->toDateString() && $on($one) <= $until))->sortBy($on)->take((int) $this->at('at_most'))->map(function (FabricResource $one) use ($today, $on, $subject, $isPast): Insight {
            if ($isPast($one)) {
                return $this->found('ended', ['name' => $one->name, 'day' => $on($one)], Insight::URGENT, ['on' => $on($one), 'kind' => $one->kind], 400, ['/enterprise/technology', ['view' => 'technology.licences']], $subject($one));
            }

            $left = (int) $today->startOfDay()->diffInDays(CarbonImmutable::parse($on($one), $today->timezone));
            // One that goes on by itself is paid. One that ends stops what hangs on it.
            $ends = $one->ends_on !== null;

            return $this->found($ends ? 'ends' : 'renews', ['name' => $one->name, 'day' => $on($one), 'n' => $left], $ends && $left <= (int) $this->at('urgent_days') ? Insight::URGENT : Insight::NOTABLE, ['days' => $left, 'on' => $on($one), 'kind' => $one->kind], max(1, 400 - $left),
                ['/enterprise/technology', ['view' => 'technology.licences']], $subject($one));
        })->values()->all();
    }
}
