<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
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
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * One line of the sales by itself: a product, a category, a market or a team that sells. What is lost in one
 * is easily hidden in the total by what is won in another.
 *
 * It tells of the lines that fell, or, turned round, of those that grow while they are still small and
 * that nobody decided to grow. A line that grew by one order alone did not grow: that is one order. Of the
 * others it is said how many customers stand behind the growth and what part of it the largest brought. Their name
 * stands in no sentence: it is only in `named`, for whoever hands the finding to a reader to give or keep back.
 */
final class LinesOfSales extends MonthByMonth
{
    /** The dimension, and what a reader of its members has to hold. */
    public const BY = ['product', 'category', 'country', 'sales_team'];

    /** Figures of a line that grows: how many customers bought more of it, and whether nearly all that was added came from one of them. */
    public const BEHIND = 'customers_behind';

    public const OF_ONE = 'out_of_one_customer';

    /** From this much of what was added on, in percent, growth is that of one customer. A crumb from a second changes nothing. */
    private const NEARLY_ALL = '90';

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
                $told[] = $this->told($one, $context, $this->rising ? $this->behind($one['key'], $context, $user) : null);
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

    /**
     * Which customers bought more of a line than before, and what the largest of them brought of what was added.
     *
     * @return array{count: int, part: string, of_one: bool, needs_the_largest: bool, id: string, name: string}|null null where it cannot be told
     */
    private function behind(string $key, MetricContext $context, ?User $user): ?array
    {
        $names = [];
        $moved = [];

        foreach ([[$context, 1], [$context->withRange($context->range->previous()), -1]] as [$over, $sign]) {
            $result = $this->ask(['metrics' => ['revenue'], 'dimensions' => ['customer'], 'filters' => [$this->dimension => [$key]], 'sort' => 'revenue', 'direction' => 'desc', 'limit' => AnalyticsQuery::MAX_LIMIT, 'totals' => false], $over, $user);

            if ($result->totalGroups > count($result->rows)) {
                return null;
            }

            foreach ($result->rows as $row) {
                $customer = $row->keys['customer'] ?? null;
                $sum = ($row->metrics['revenue'] ?? null) instanceof Metric ? $this->reading->amount($row->metrics['revenue']) : null;

                // An order that names nobody, or an amount without a rate, may be anybody's.
                if ($customer === null || $sum === null) {
                    return null;
                }

                $names[$customer] ??= (string) ($row->labels['customer'] ?? '');
                $moved[$customer] = ($moved[$customer] ?? BigDecimal::zero())->plus($sum->multipliedBy($sign));
            }
        }

        $more = array_filter($moved, static fn (BigDecimal $by): bool => $by->isPositive());

        if ($more === []) {
            return null;
        }

        uasort($more, static fn (BigDecimal $a, BigDecimal $b): int => $b->compareTo($a));
        $first = (string) array_key_first($more);
        $sumOf = static fn (array $all): BigDecimal => array_reduce($all, static fn (BigDecimal $sum, BigDecimal $by): BigDecimal => $sum->plus($by), BigDecimal::zero());

        // It is measured against what was added and not against what was left of it after others bought less.
        $part = $more[$first]->multipliedBy(100)->dividedBy($sumOf($more), 6, RoundingMode::HalfUp);

        return [
            'count' => count($more), 'part' => Figures::percent($part->toScale(1, RoundingMode::HalfUp)), 'of_one' => $part->isGreaterThanOrEqualTo(self::NEARLY_ALL),
            'needs_the_largest' => ! $sumOf($moved)->minus($more[$first])->isPositive(), 'id' => $first, 'name' => $names[$first],
        ];
    }

    private function isWorthSaying(BigDecimal $change, BigDecimal $share): bool
    {
        // A line that already carries the sales is not growth nobody uses.
        return $this->rising
            ? $change->isGreaterThanOrEqualTo($this->limit('percent')) && $share->isLessThan($this->limit('share')->multipliedBy(3)) && $share->isGreaterThanOrEqualTo('1')
            : $change->isLessThanOrEqualTo($this->limit('percent')->negated()) && $share->isGreaterThanOrEqualTo($this->limit('share'));
    }

    /**
     * @param  array{key: string, name: string, was: BigDecimal, is: BigDecimal, change: BigDecimal, share: BigDecimal}  $one
     * @param  array{count: int, part: string, of_one: bool, needs_the_largest: bool, id: string, name: string}|null  $behind
     */
    private function told(array $one, MetricContext $context, ?array $behind): Insight
    {
        $of = $context->reportingCurrency;
        $what = ['en' => (string) __('watch.lines.'.$this->dimension, [], 'en'), 'ar' => (string) __('watch.lines.'.$this->dimension, [], 'ar')];

        $who = static fn (string $locale): string => (string) __('watch.behind_growth.'.match (true) {
            $behind === null => 'not_known', $behind['needs_the_largest'] => 'not_without_the_largest', default => 'several',
        }, $behind === null ? [] : ['count' => (string) $behind['count'], 'part' => $locale === 'ar' ? Figures::inline($behind['part']) : $behind['part']], $locale);

        return $this->found($context, $this->rising ? Insight::INFORMATIONAL : Insight::NOTABLE, [
            'what' => $what, 'percent' => Figures::percent($one['change']->abs()), 'was' => Figures::money($one['was'], $of), 'is' => Figures::money($one['is'], $of),
            'share' => Figures::percent($one['share']), 'limit' => $this->at('percent').'%', 'least_share' => $this->at('share').'%',
            ...($behind === null ? [] : ['part' => $behind['part']]),
            ...($this->rising ? ['behind' => ['en' => $who('en'), 'ar' => $who('ar')]] : []),
        ], [
            'member' => $one['name'], 'current' => Figures::money($one['is'], $of), 'previous' => Figures::money($one['was'], $of),
            'change_percent' => Figures::percent($one['change']), 'share_before' => Figures::percent($one['share']),
            ...($behind === null ? [] : [self::BEHIND => $behind['count'], 'largest_customer_share' => $behind['part'], self::OF_ONE => $behind['of_one']]),
        ], $one['is']->minus($one['was'])->abs(), $this->rising ? Insight::UP : Insight::DOWN, $this->dimension.':'.$one['key'],
            names: ['name' => $one['name']],
            named: [
                ...($this->dimension === 'product' ? [['kind' => 'product', 'id' => $one['key'], 'name' => $one['name']]] : []),
                ...($behind === null ? [] : [['kind' => 'customer', 'id' => $behind['id'], 'name' => $behind['name']]]),
            ],
            where: ['route' => '/statistics', 'query' => ['metric' => 'revenue', 'dimension' => $this->dimension, 'compare' => 'previous_period']],
            words: match (true) {
                ! $this->rising => 'falling_line', $behind['of_one'] ?? false => 'growing_line_of_one', default => 'growing_line'
            });
    }
}
