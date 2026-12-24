<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One line of the sales by itself: a product, a category, a market or a team that sells. What is lost in one
 * is easily hidden in the total by what is won in another.
 *
 * It tells of the lines that fell, or, turned round, of those that grow while they are still small and
 * that nobody decided to grow. A line that grew by one order alone did not grow: that is one order.
 */
final class LinesOfSales extends MonthByMonth
{
    /** The dimension, and what a reader of its members has to hold. */
    public const BY = ['product', 'category', 'country', 'sales_team'];

    protected const USUAL = ['percent' => '25', 'share' => '10', 'at_most' => '3'];

    protected const SCALES = ['percent'];

    public function __construct(QueryEngine $engine, Reading $reading, private readonly string $dimension, private readonly bool $rising = false)
    {
        parent::__construct($engine, $reading);
    }

    public function key(): string
    {
        return ($this->rising ? 'growing_' : 'falling_').$this->dimension;
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW;
    }

    public function alsoNeeds(Insight $found): array
    {
        return DimensionPermissions::behind([$this->dimension]);
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $before = $this->members(['revenue'], $this->dimension, $context->withRange($context->range->previous()), $user);
        $now = $this->members(['revenue'], $this->dimension, $context, $user);

        if ($before['members'] === []) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $whole = $this->reading->amount($this->reading->previous('revenue', $context, $user));
        $found = [];

        foreach ($before['members'] as $key => $was) {
            $is = $now['members'][$key] ?? null;

            // Somebody the list was cut short of is not somebody who bought nothing.
            if ($is === null && ! $now['all']) {
                $this->couldNotCompare($this->dimension.':'.$key);

                continue;
            }

            $is ??= ['of' => ['revenue' => BigDecimal::zero()]];
            $change = $this->reading->change($is['of']['revenue'], $was['of']['revenue']);
            $share = self::share($was['of']['revenue'], $whole);

            if ($was['of']['revenue'] === null || $is['of']['revenue'] === null) {
                $this->couldNotCompare($this->dimension.':'.$key);
            } elseif ($change !== null && $share !== null && $this->isWorthSaying($change, $share)) {
                $found[] = ['key' => (string) $key, 'name' => $was['label'], 'was' => $was['of']['revenue'], 'is' => $is['of']['revenue'], 'change' => $change, 'share' => $share];
            }
        }

        usort($found, static fn (array $a, array $b): int => $b['is']->minus($b['was'])->abs()->compareTo($a['is']->minus($a['was'])->abs()));

        $told = [];

        foreach ($found as $one) {
            if (count($told) === (int) $this->at('at_most')) {
                break;
            }

            if (! $this->rising || $this->growsWithoutItsLargestOrder($one, $context)) {
                $told[] = $this->told($one, $context);
            }
        }

        return $told;
    }

    /** @param  array{key: string, name: string, was: BigDecimal, is: BigDecimal, change: BigDecimal, share: BigDecimal}  $one */
    private function growsWithoutItsLargestOrder(array $one, MetricContext $context): bool
    {
        $largest = $this->largestOrder($one['key'], $context);

        if ($largest === null) {
            $this->couldNotCompare($this->dimension.':'.$one['key']);

            return false;
        }

        $change = $this->reading->change($one['is']->minus($largest), $one['was']);

        return $change !== null && $change->isGreaterThanOrEqualTo($this->limit('percent'));
    }

    /** What the largest order brought this line, in the currency of the question, or null where that cannot be told. */
    private function largestOrder(string $key, MetricContext $context): ?BigDecimal
    {
        $source = FactSource::SALES_LINES;
        $by = DimensionRegistry::get($this->dimension)->for($source);
        $currency = FactSource::currencyColumn($source);
        // Orders of one currency are laid beside each other as they are, and the largest of each is converted.
        $largest = FactSource::query($source, $context, $by['joins'] ?? [])->whereRaw("({$by['key']})::text = ?", [$key])
            ->selectRaw("distinct on (f.company_id, {$currency}) f.company_id as company, {$currency} as currency, sum(f.price_subtotal) as amount, min(".FactSource::dateExpression($source).') as day')
            ->groupByRaw("f.company_id, {$currency}, f.sales_order_id")->orderByRaw("f.company_id, {$currency}, sum(f.price_subtotal) desc")->get();
        $most = null;

        foreach ($largest as $order) {
            $sum = (new MoneySum((string) $context->reportingCurrency, CurrencyConverter::make()))->add((string) $order->amount, (string) $order->currency, CarbonImmutable::parse($order->day), (int) $order->company);

            if (! $sum->isComplete()) {
                return null;
            }

            $most = $most === null || $sum->total()->amount->isGreaterThan($most) ? $sum->total()->amount : $most;
        }

        return $most;
    }

    private function isWorthSaying(BigDecimal $change, BigDecimal $share): bool
    {
        // A line that already carries the sales is not growth nobody uses.
        return $this->rising
            ? $change->isGreaterThanOrEqualTo($this->limit('percent')) && $share->isLessThan($this->limit('share')->multipliedBy(3)) && $share->isGreaterThanOrEqualTo('1')
            : $change->isLessThanOrEqualTo($this->limit('percent')->negated()) && $share->isGreaterThanOrEqualTo($this->limit('share'));
    }

    /** @param  array{key: string, name: string, was: BigDecimal, is: BigDecimal, change: BigDecimal, share: BigDecimal}  $one */
    private function told(array $one, MetricContext $context): Insight
    {
        $of = $context->reportingCurrency;
        $what = ['en' => (string) __('watch.lines.'.$this->dimension, [], 'en'), 'ar' => (string) __('watch.lines.'.$this->dimension, [], 'ar')];

        return $this->found($context, $this->rising ? Insight::INFORMATIONAL : Insight::NOTABLE, [
            'what' => $what, 'percent' => Figures::percent($one['change']->abs()), 'was' => Figures::money($one['was'], $of), 'is' => Figures::money($one['is'], $of),
            'share' => Figures::percent($one['share']), 'limit' => $this->at('percent').'%', 'least_share' => $this->at('share').'%',
        ], [
            'member' => $one['name'], 'current' => Figures::money($one['is'], $of), 'previous' => Figures::money($one['was'], $of),
            'change_percent' => Figures::percent($one['change']), 'share_before' => Figures::percent($one['share']),
        ], $one['is']->minus($one['was'])->abs(), $this->rising ? Insight::UP : Insight::DOWN, $this->dimension.':'.$one['key'],
            names: ['name' => $one['name']],
            named: $this->dimension === 'product' ? [['kind' => 'product', 'id' => $one['key'], 'name' => $one['name']]] : [],
            where: ['route' => '/statistics', 'query' => ['metric' => 'revenue', 'dimension' => $this->dimension, 'compare' => 'previous_period']],
            words: $this->rising ? 'growing_line' : 'falling_line');
    }
}
