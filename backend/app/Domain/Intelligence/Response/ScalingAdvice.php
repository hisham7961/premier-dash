<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

use App\Domain\Intelligence\WhatIf\Models\Number;

/**
 * Where another amount would bring most, within what a person allows, the stock and the purse.
 *
 * The sum goes step by step to wherever the next step brings most, for as long as it brings more than it costs. What
 * the past does not show stays as it is and says so. It is told as a range, from the curves at their lowest and at
 * their highest, and never goes far beyond what was ever spent, neither above the most nor below the least of it. It is advice: somebody else changes a budget, elsewhere.
 */
final readonly class ScalingAdvice
{
    public const int VERSION = 2;

    /** The sum is given out in so many steps. */
    private const int STEPS = 100;

    /** How far above the most and below the least that was seen it may go, out of a hundred. */
    public const int BEYOND = 25;

    public const string MORE = 'more';

    public const string LESS = 'less';

    public const string AS_IT_IS = 'as_it_is';

    public const string NOT_KNOWN = 'not_known';

    /**
     * @param  list<array{key: string, name: string, now: Number, to: Number, least: Number, most: Number, state: string, brings_now: ?Number, brings_then: ?Number, held_by: ?string}>  $channels  all by week
     * @param  ?Number  $more  what would be left more each week than now
     * @param  ?string  $why  why there is no advice at all
     * @param  list<string>  $stoppedBy
     */
    private function __construct(public array $channels, public ?Number $more, public ?Number $moreLeast, public ?Number $moreMost, public ?string $why, public array $stoppedBy = []) {}

    /**
     * @param  list<Channel>  $channels
     * @param  Number  $margin  out of a hundred of the sales, before advertising
     * @param  ?Number  $sum  for all of them in a week; what they get now where it is null
     * @param  ?Number  $mostSales  what the stock can serve in a week, beside what is sold without advertising
     */
    public static function of(array $channels, Number $margin, ?Number $sum = null, ?Number $mostSales = null): self
    {
        $learned = array_filter($channels, static fn (Channel $one): bool => $one->curve !== null);

        if ($learned === [] || ! $margin->isAbove(0)) {
            return new self([], null, null, null, $learned === [] ? 'nothing_learned' : 'no_margin');
        }

        $now = Number::sum(array_map(static fn (Channel $one): Number => $one->now, $channels));
        $over = static fn (callable $least): Number => ($sum ?? $now)->minus(Number::sum(array_map(static fn (Channel $one): Number => $one->curve === null ? $one->now : $least($one), $channels)));
        $left = $over(self::least(...));

        if ($left->isBelow(0)) {
            return new self([], null, null, null, $over(static fn (Channel $one): Number => $one->least ?? Number::of(0))->isBelow(0) ? 'sum_does_not_reach' : 'never_so_little');
        }

        $part = $margin->part();
        $tried = array_map(static fn (string $top): array => self::given($learned, $part, $left, $mostSales, $top), ['topLeast' => 'topLeast', 'top' => 'top', 'topMost' => 'topMost']);
        $told = [];

        foreach ($channels as $one) {
            $amounts = $one->curve === null ? array_fill_keys(['topLeast', 'top', 'topMost'], $one->now) : array_map(static fn (array $of): Number => $of['amounts'][$one->key], $tried);
            [$to, $least, $most] = [$amounts['top'], $amounts['topLeast']->atMost($amounts['top'])->atMost($amounts['topMost']), $amounts['topLeast']->atLeast($amounts['top'])->atLeast($amounts['topMost'])];
            $told[] = [
                'key' => $one->key, 'name' => $one->name, 'now' => $one->now, 'to' => $to, 'least' => $least, 'most' => $most,
                'state' => match (true) {
                    $one->curve === null => self::NOT_KNOWN,
                    $least->isAbove($one->now->times(105)->over(100)) => self::MORE,
                    $most->isBelow($one->now->times(95)->over(100)) => self::LESS,
                    default => self::AS_IT_IS,
                },
                'brings_now' => $one->curve?->brings($one->now), 'brings_then' => $one->curve?->brings($to), 'held_by' => $tried['top']['held'][$one->key] ?? ($one->curve !== null && $to->isAbove($one->least ?? 0) && ! $to->isAbove(self::least($one)) ? 'never_less' : null),
            ];
        }

        $more = array_map(static fn (string $top): Number => self::leaves($learned, $tried[$top]['amounts'], $part, $top)->minus(self::leaves($learned, array_column(array_map(static fn (Channel $one): array => ['key' => $one->key, 'now' => $one->now], $learned), 'now', 'key'), $part, $top)), ['topLeast', 'top', 'topMost']);

        return new self($told, $more[1], $more[0]->atMost($more[1])->atMost($more[2]), $more[0]->atLeast($more[1])->atLeast($more[2]), null, $tried['top']['stopped']);
    }

    /** Where the advice begins for one: at what a person set, and never far below the least that was ever spent. */
    private static function least(Channel $one): Number
    {
        $least = $one->least ?? Number::of(0);
        $seen = $one->seenLeast?->times(100 - self::BEYOND)->over(100)->atMost($one->now);
        $seen = $seen === null || $one->most === null ? $seen : $seen->atMost($one->most);

        return $seen === null ? $least : $least->atLeast($seen);
    }

    /**
     * @param  array<int, Channel>  $channels
     * @return array{amounts: array<string, Number>, held: array<string, string>, stopped: list<string>}
     */
    private static function given(array $channels, Number $part, Number $left, ?Number $mostSales, string $top): array
    {
        $amounts = $held = [];
        $step = $left->over(self::STEPS);

        foreach ($channels as $one) {
            $amounts[$one->key] = self::least($one);
        }

        for ($at = 0; $at < self::STEPS && $step->isAbove(0); $at++) {
            [$best, $brings] = [null, null];

            foreach ($channels as $one) {
                $next = $amounts[$one->key]->plus($step);

                if ($one->most !== null && $next->isAbove($one->most)) {
                    $held[$one->key] = 'a_person';

                    continue;
                }

                if ($one->seenMost !== null && $next->isAbove($one->seenMost->times(100 + self::BEYOND)->over(100))) {
                    $held[$one->key] = 'never_seen';

                    continue;
                }

                $its = $one->curve->brings($next, $one->curve->{$top})->minus($one->curve->brings($amounts[$one->key], $one->curve->{$top}))->times($part);

                if ($brings === null || $its->isAbove($brings)) {
                    [$best, $brings] = [$one->key, $its];
                }
            }

            if ($best === null) {
                return ['amounts' => $amounts, 'held' => $held, 'stopped' => ['every_bound_reached']];
            }

            if (! $brings->isAbove($step)) {
                return ['amounts' => $amounts, 'held' => $held, 'stopped' => ['brings_less_than_it_costs']];
            }

            $then = [...$amounts, $best => $amounts[$best]->plus($step)->short()];

            if ($mostSales !== null && Number::sum(array_map(static fn (Channel $one): Number => $one->curve->brings($then[$one->key], $one->curve->{$top}), $channels))->isAbove($mostSales)) {
                return ['amounts' => $amounts, 'held' => $held, 'stopped' => ['stock']];
            }

            $amounts = $then;
        }

        return ['amounts' => $amounts, 'held' => $held, 'stopped' => ['sum_given_out']];
    }

    /**
     * @param  array<int, Channel>  $channels
     * @param  array<string, Number>  $amounts
     */
    private static function leaves(array $channels, array $amounts, Number $part, string $top): Number
    {
        return Number::sum(array_map(static fn (Channel $one): Number => $one->curve->brings($amounts[$one->key], $one->curve->{$top})->times($part)->minus($amounts[$one->key]), $channels));
    }
}
