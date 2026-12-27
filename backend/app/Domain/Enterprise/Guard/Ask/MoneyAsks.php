<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\WhatStandsOut;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\MoneyAnomalies\MoneyAnomalies;
use App\Models\ConnectSource;
use App\Models\LegalEntity;

/** What stands out in the money of a company, as its page of accounts shows it. Those of one kind at one account are one matter. */
final class MoneyAsks extends OverACompany
{
    protected const USUAL = ['at_most' => '5'];

    /** Kinds about what somebody keeps of the money: one matter whatever tells it. */
    public const FEES = [MoneyAnomalies::FEE_NEW, MoneyAnomalies::FEE_HIGHER, MoneyAnomalies::RATE_HIGHER];

    /** @param  list<string>  $kinds */
    public function __construct(string $key, string $right, private readonly array $kinds, private readonly WhatStandsOut $asks, private readonly Holdings $holdings, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $id = (int) $company->id;
        $today = $this->clock->today($company)->toDateString();
        $told = $this->asks->in([$id => $company], $this->holdings->banks([$id]), $days, [$id => $today]);
        $all = [...$told['questions'], ...in_array(MoneyAnomalies::RATE_HIGHER, $this->kinds, true) ? $this->asks->atThePayers($company, $days, $today) : []];
        $by = [];

        foreach ($all as $one) {
            if (in_array($one->kind, $this->kinds, true)) {
                $by[in_array($one->kind, self::FEES, true) ? 'source:'.$one->source : $one->kind.':'.$one->source][] = $one;
            }
        }

        $names = $by === [] ? collect() : ConnectSource::query()->whereIn('id', array_map(static fn (array $its): int => $its[0]->source, $by))->pluck('name', 'id');
        $found = [];

        foreach (array_slice($by, 0, (int) $this->at('at_most'), true) as $subject => $its) {
            $first = $its[0];
            $found[] = $this->found('money', ['what' => self::say('money.'.$first->kind), 'account' => (string) ($names[$first->source] ?? ''), 'n' => count($its), 'said' => WhatStandsOut::said($first, $company, (string) ($names[$first->source] ?? ''))],
                Insight::NOTABLE, ['number' => count($its), 'day' => $first->day, 'amount' => $first->amount === null ? null : self::words($first->amount)], count($its), ['/enterprise/treasury/accounts', ['entity' => $id, 'account' => $first->source]], (string) $subject, Insight::FLAT,
                $told['is_all'] ? [] : [self::say('else.not_all')]);
        }

        return $found;
    }
}
