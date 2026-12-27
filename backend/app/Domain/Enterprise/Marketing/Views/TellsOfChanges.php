<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Marketing\Disrupted;
use App\Domain\Enterprise\Marketing\Disruption;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use stdClass;

/** Budgets that were changed, as a list, as the days before beside the days since, and with what else happened in them. */
trait TellsOfChanges
{
    private const array COMPARED = ['ad_spend', 'attributed_orders', 'ad_cost_per_claimed_order', 'platform_roas', 'ad_click_rate'];

    /** @param  array{found: list<array<string, mixed>>, left: int}  $changed */
    private function changed(Ask $ask, array $changed): ?Table
    {
        if ($changed['found'] === []) {
            return null;
        }

        $things = self::thingsOf($ask->companies);

        return new Table('changed', self::say('changes.title'), [
            new Column('name', self::say('columns.campaign'), Column::WORDS, true), new Column('what', self::say('changes.what'), Column::WORDS, true), new Column('verdict', self::say('changes.verdict'), Column::STATE, true),
            new Column('orders', self::say('changes.orders'), Column::FIGURE), new Column('cost', self::say('changes.cost'), Column::FIGURE), new Column('else', self::say('changes.else')),
        ], array_map(static function (array $one) use ($things): array {
            /** @var Disrupted $its */
            $its = $one['its'];
            $span = $its->spans['after']['verdict'] === Disruption::TOO_LITTLE ? ($its->spans['during'] ?? $its->spans['after']) : $its->spans['after'];

            return self::row('changed-'.$one['source'].':'.$one['key'].'-'.$its->first(), [
                'name' => $one['name'], 'what' => self::whatWasDone($one), 'verdict' => Column::state(self::say('verdicts.'.$its->verdict()), $its->verdict() === Disruption::TOO_LITTLE ? Block::UNKNOWN : ($its->verdict() === Disruption::HARDLY ? null : Block::WATCH)),
                'orders' => self::movedBy($span, 'attributed_orders'), 'cost' => self::movedBy($span, 'ad_cost_per_claimed_order'),
                'else' => $one['else']['found'] === [] ? self::say('changes.nothing_else') : self::say('changes.n_else', ['n' => count($one['else']['found'])]),
            ], isset($things[$one['source'].':'.$one['campaign']]) ? self::way('campaigns', ['campaign' => $things[$one['source'].':'.$one['campaign']]]) : null);
        }, $changed['found']), all: count($changed['found']), says: $changed['left'] === 0 ? self::say('changes.how') : self::say('changes.how_and_more', ['n' => $changed['left']]));
    }

    /** @param  array<string, mixed>  $one */
    private static function whatWasDone(array $one): Said
    {
        /** @var Disrupted $its */
        $its = $one['its'];
        $levels = [self::amount($its->changes[0]['was']), ...array_map(static fn (array $change): string => self::amount($change['is']), $its->changes)];

        return self::say($its->isRepeated() ? 'changes.several' : 'changes.once', [
            'n' => count($its->changes), 'first' => $its->first(), 'last' => $its->last(), 'was' => $levels[0], 'is' => end($levels), 'levels' => implode(', ', $levels), 'currency' => $one['currency'] ?? '',
        ]);
    }

    /**
     * The spans of the last change that has any, beside the days before it. Every amount is that of a day.
     *
     * @param  list<array<string, mixed>>  $found
     */
    private static function compared(array $found): ?Beside
    {
        $one = array_find(array_reverse($found), static fn (array $one): bool => $one['its']->ground !== null && $one['its']->spans['after']['days'] + ($one['its']->spans['during']['days'] ?? 0) > 0);

        if ($one === null) {
            return null;
        }

        $its = $one['its'];
        $spans = array_filter($its->spans, static fn (array $span): bool => $span['days'] > 0);
        $things = [['key' => 'before', 'title' => self::say('changes.before', ['from' => $its->ground[0], 'to' => $its->ground[1]]), 'link' => null]];

        foreach ($spans as $name => $span) {
            $things[] = ['key' => $name, 'title' => self::say('changes.'.$name, ['from' => $span['from'], 'to' => $span['to']]), 'link' => null];
        }

        $first = reset($spans);
        // Which of the spans was better is not said: they differ in more than the budget.
        $questions = [];

        foreach (self::COMPARED as $figure) {
            $questions[] = ['key' => $figure, 'title' => in_array($figure, Disruption::ADDED, true) ? self::say('changes.a_day', ['figure' => self::nameOf($figure)]) : self::nameOf($figure),
                'values' => ['before' => self::shown($figure, $first['against'][$figure]), ...array_map(static fn (array $span): Metric => self::shown($figure, $span['of'][$figure]), $spans)], 'better' => null];
        }

        return new Beside('compared', self::say('changes.compared'), $things, $questions, self::say('changes.compared_how', ['name' => $one['name']]));
    }

    /** @param  list<array<string, mixed>>  $found */
    private static function elseOf(array $found): ?Sentences
    {
        if ($found === []) {
            return null;
        }

        $last = end($found);
        $these = array_map(static fn (array $one): array => ['said' => $one['said'], 'tone' => Block::WATCH, 'link' => null], $last['else']['found']);

        if ($last['its']->wasUnsteady) {
            $these[] = ['said' => self::say('changes.unsteady'), 'tone' => Block::WATCH, 'link' => null];
        }

        foreach ($last['else']['unseen'] as $one) {
            $these[] = ['said' => $one, 'tone' => Block::UNKNOWN, 'link' => null];
        }

        return new Sentences('else', self::say('else.title'), [...($these === [] ? [['said' => self::say('else.nothing'), 'tone' => null, 'link' => null]] : $these), ['said' => self::say('else.no_cause'), 'tone' => null, 'link' => null]]);
    }

    /** @param  array<string, mixed>  $span */
    private static function movedBy(array $span, string $figure): Metric
    {
        $by = $span['verdict'] === Disruption::TOO_LITTLE ? null : $span['moved'][$figure];

        return $by === null ? Metric::unavailable(Unavailable::INSUFFICIENT_HISTORY) : Unit::on(Metric::ok($by), Unit::PERCENT);
    }

    private static function budgetOf(?stdClass $campaign): Metric
    {
        return $campaign === null || $campaign->budget_day === null || $campaign->currency === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok(Money::fromDatabase($campaign->budget_day, trim($campaign->currency)));
    }
}
