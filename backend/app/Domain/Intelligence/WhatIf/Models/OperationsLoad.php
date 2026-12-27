<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/** Whether the people who do a piece of work can do what comes in, what waits at the end, and what one case costs. */
final readonly class OperationsLoad implements ScenarioModel
{
    public const string KEY = 'operations';

    public function key(): string
    {
        return self::KEY;
    }

    public function version(): int
    {
        return 1;
    }

    public function levers(): array
    {
        return [
            new ModelLever('arriving', Unit::NUMBER, '0', '10000000', -1), new ModelLever('minutes', Unit::NUMBER, '0.01', '100000', -1), new ModelLever('people', Unit::NUMBER, '0', '100000'),
            new ModelLever('hours', Unit::NUMBER, '0', '24', usual: '8'), new ModelLever('again', Unit::PERCENT, '0', '1000', -1, '10', false, '0'), new ModelLever('days', Unit::DAYS, '1', '366', usual: '22'),
            new ModelLever('waiting', Unit::NUMBER, '0', '100000000', isNeeded: false, usual: '0'), new ModelLever('hour_price', Unit::MONEY, '0', '1000000', -1, '5', false),
            new ModelLever('other_each', Unit::MONEY, '0', '1000000', -1, '5', false, '0'), new ModelLever('agreed_days', Unit::DAYS, '0', '366', isNeeded: false),
        ];
    }

    public function leversOfAPart(): array
    {
        return [];
    }

    public function lines(): array
    {
        return [
            new ModelLine('waiting_after', Unit::NUMBER, false), new ModelLine('can_a_day', Unit::NUMBER, true), new ModelLine('used', Unit::PERCENT), new ModelLine('done', Unit::NUMBER, true), new ModelLine('days_to_wait', Unit::DAYS, false),
            new ModelLine('people_needed', Unit::NUMBER, false), new ModelLine('cost', Unit::MONEY, false), new ModelLine('cost_each', Unit::MONEY, false),
        ];
    }

    public function linesOfAPart(): array
    {
        return [];
    }

    public function problems(Supposed $in): array
    {
        return [];
    }

    public function run(Supposed $in): Outcome
    {
        [$arriving, $days, $hours] = [$in->number('arriving'), $in->number('days'), $in->number('hours')];
        $minutes = $in->number('minutes')->times($in->number('again')->part()->plus(1));
        $aDay = $hours->times($in->number('people'));
        $can = $aDay->times(60)->over($minutes);
        $comes = $in->number('waiting')->plus($arriving->times($days));
        $after = $comes->minus($can->times($days))->atLeast(0);
        $done = $comes->minus($after);
        $wait = $after->over($can, 'nobody_works');
        $cost = $aDay->times($days)->times($in->number('hour_price'))->plus($done->times($in->number('other_each')));
        $limits = [];

        if ($arriving->isAbove($can)) {
            $limits[] = Outcome::limit('more_than_can_be_done', null, ['arriving' => $arriving, 'can' => $can], 'act');
        }

        if ($wait->isAbove($in->number('agreed_days'))) {
            $limits[] = Outcome::limit('later_than_agreed', null, ['days' => $wait, 'agreed' => $in->number('agreed_days')], 'act');
        }

        return new Outcome([
            'waiting_after' => $after, 'can_a_day' => $can, 'used' => $arriving->over($can, 'nobody_works')->times(100), 'done' => $done, 'days_to_wait' => $wait,
            'people_needed' => $arriving->times($minutes)->over($hours->times(60), 'nobody_works')->up(), 'cost' => $cost, 'cost_each' => $cost->over($done, 'nothing_done'),
        ], [], $limits);
    }
}
