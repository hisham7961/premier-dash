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
use App\Domain\Intelligence\MoneyAnomalies\Question;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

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
        $banks = $this->holdings->banksNow([$id]);
        $told = $this->asks->in([$id => $company], $banks, $days, [$id => $today]);
        $all = [...$told['questions'], ...in_array(MoneyAnomalies::RATE_HIGHER, $this->kinds, true) ? $this->asks->atThePayers($company, $days, $today) : []];
        $by = [];

        foreach ($all as $one) {
            if (in_array($one->kind, $this->kinds, true)) {
                $by[in_array($one->kind, self::FEES, true) ? 'source:'.$one->source : $one->kind.':'.$one->source][] = $one;
            }
        }

        $stands = $this->stands();
        $name = static fn (Question $one): string => $one->key;

        // What nobody explained stays asked about, however long ago its day was. By what is usual now it is not weighed again.
        if (($since = $stands->since($days->startDate())) !== null) {
            $earlier = $this->asks->in([$id => $company], $banks, DateRange::of($since, $days->endDate()), [$id => $today]);

            foreach ($earlier['questions'] as $one) {
                if ($one->day < $days->startDate() && array_key_exists($one->key, $stands->open) && ! in_array($one->kind, self::FEES, true)) {
                    $by[$one->kind.':'.$one->source][] = $one;
                }
            }

            // Where there is more than was looked through nobody can say of an old one that it was put right, and of one that was unusual nobody ever can.
            $this->leftUnknown(...array_filter($stands->subjects, static fn (string $one): bool => ! $earlier['is_all'] || str_starts_with($one, MoneyAnomalies::UNUSUAL.':')));
        }

        $by = array_filter(array_map(static fn (array $its): array => in_array($its[0]->kind, self::FEES, true) ? $its : $stands->stillToSay($its, $name), $by));
        $names = $by === [] ? collect() : ConnectSource::query()->whereIn('id', array_map(static fn (array $its): int => $its[0]->source, $by))->pluck('name', 'id');
        $found = [];

        foreach (array_slice($by, 0, (int) $this->at('at_most'), true) as $subject => $its) {
            // Of several the largest is named.
            usort($its, static fn (Question $one, Question $other): int => (self::number($other->amount) ?? BigDecimal::zero())->abs()->compareTo((self::number($one->amount) ?? BigDecimal::zero())->abs()));
            $first = $its[0];
            $isFee = in_array($first->kind, self::FEES, true);
            $found[] = $this->found('money', ['what' => self::say('money.'.$first->kind), 'account' => (string) ($names[$first->source] ?? ''), 'n' => count($its), 'said' => WhatStandsOut::said($first, $company, (string) ($names[$first->source] ?? ''))],
                Insight::NOTABLE, ['number' => count($its), 'day' => $first->day, 'amount' => $first->amount === null ? null : self::words($first->amount)], $isFee ? $this->sizeOfAFee($first) : count($its), ['/enterprise/treasury/accounts', ['entity' => $id, 'account' => $first->source]], (string) $subject, Insight::FLAT,
                $told['is_all'] ? [] : [self::say('else.not_all')], happened: $isFee ? [] : array_map(static fn (Question $one): array => ['id' => $one->key, 'on' => $one->day], $its));
        }

        return $found;
    }

    /** What is kept of a hundred, or the fee itself. The next fee of the same height is no other matter. */
    private function sizeOfAFee(Question $one): BigDecimal
    {
        return self::number($one->amount) ?? BigDecimal::of($one->with['now'] ?? 1);
    }
}
