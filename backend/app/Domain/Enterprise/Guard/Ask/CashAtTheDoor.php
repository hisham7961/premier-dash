<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Treasury\OpenCases;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** What a carrier collected at the door has not been handed over by the day it was due. */
final class CashAtTheDoor extends OverACompany
{
    protected const USUAL = ['days' => '3', 'urgent_days' => '14', 'at_most' => '5'];

    public function __construct(string $key, string $right, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $today = $this->clock->today($company);
        $late = $today->subDays((int) $this->at('days'))->toDateString();
        $by = [];
        $all = OpenCases::of([(int) $company->id], 'cod');

        foreach ($all as $one) {
            if ($one['due'] !== null && $one['due'] <= $late) {
                $by[$one['source'].'|'.($one['left']->money()?->currency ?? '')][] = $one;
            }
        }

        $found = [];

        foreach ($by as $its) {
            $sum = array_reduce($its, static fn (?Money $all, array $one): ?Money => $all === null || $one['left']->money() === null ? $all ?? $one['left']->money() : $all->plus($one['left']->money()));
            $first = min(array_column($its, 'due'));
            $since = (int) CarbonImmutable::parse($first)->diffInDays(CarbonImmutable::parse($today->toDateString()));
            $many = array_sum(array_map(static fn (array $one): int => $one['counted'] ?? 1, $its));
            $found[] = $this->found('at_the_door', ['name' => $its[0]['from'], 'n' => $many, 'amount' => $sum === null ? '' : self::amount($sum), 'day' => $first, 'days' => $since], $since >= (int) $this->at('urgent_days') ? Insight::URGENT : Insight::NOTABLE,
                ['days' => $since, 'parcels' => $many, 'amount' => $sum === null ? null : self::amount($sum)], $sum?->amount ?? $many, ['/enterprise/treasury', ['view' => 'treasury.cod']], 'source:'.$its[0]['source'], Insight::DOWN, count($all) >= OpenCases::MOST ? [self::say('else.not_all')] : []);
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }
}
