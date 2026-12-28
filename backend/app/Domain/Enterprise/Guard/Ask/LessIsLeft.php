<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Guard\HowItIsRead;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Of a sale less is left than in as many days before. Several guardians ask it and each speaks of its own part:
 * the price, the goods, the way, the fees, the advertising. They are one matter, so they join one incident. Only
 * orders whose goods have a known cost are in it, on both sides.
 */
final class LessIsLeft extends OverACompany
{
    /** Whoever sells answers for the whole of it. */
    public const WHOLE = 'whole';

    protected const USUAL = ['points' => '4', 'urgent' => '10', 'share' => '20', 'orders' => '20'];

    protected const SCALES = ['points'];

    private const PRICE = 'price';

    /** What a cost is told by beside the orders. Where one of them knows nothing of the days before, its cost would look new. */
    private const TOLD_BY = [CostsOfASale::ADVERTISING => 'ad_days', 'payment_fee' => 'charges', 'delivery' => 'parcels', 'way_back' => 'returns', 'dispute' => 'disputes'];

    private const NOT_TOLD = ['goods' => true];

    /** @param  list<string>  $mine  the parts this guardian answers for, with {@see self::WHOLE} for the one that tells the fall itself */
    public function __construct(string $key, string $right, array $also, private readonly array $mine, private readonly FigureNow $figures, private readonly HowItIsRead $read)
    {
        parent::__construct($key, $right, $also);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $currency = FigureNow::currencyOf($company);
        [$now, $was] = [$this->of($company, $days, $currency), $this->of($company, $days->previous(), $currency)];

        if ($now === null || $was === null) {
            return self::cannot('no_cost');
        }

        if (min($now['orders'], $was['orders']) < (int) $this->at('orders')) {
            return self::cannot('too_few', ['n' => $this->at('orders')]);
        }

        // A cost that is told of one side only, or of some orders on one side and of all on the other, would make a fall of a reading.
        $uneven = array_merge(array_diff($now['open'], $was['open']), array_diff($was['open'], $now['open']), array_keys(array_filter(self::TOLD_BY, fn (string $dataset): bool => $this->read->thatBeganSince($company, $dataset, $days) !== [])));
        $both = array_diff_key(array_intersect_key($now['parts'], $was['parts']), array_flip($uneven));
        $parts = [];

        if (! isset($both['goods'])) {
            return self::cannot('no_cost');
        }

        foreach (array_keys($both) as $one) {
            $parts[$one] = $now['parts'][$one]->minus($was['parts'][$one]);
        }

        if (isset($now['each'], $was['each']) && ! $was['each']['price']->isZero() && ! $now['each']['price']->isZero()) {
            // The goods weigh more on a sale because they cost more, or because less was taken for them.
            $sameCost = $was['each']['cost']->multipliedBy(100)->dividedBy($now['each']['price'], 6, RoundingMode::HalfUp)->minus($was['each']['cost']->multipliedBy(100)->dividedBy($was['each']['price'], 6, RoundingMode::HalfUp));
            $parts[self::PRICE] = $sameCost;
            $parts['goods'] = $parts['goods']->minus($sameCost);
        }

        $fall = array_reduce($parts, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero())->toScale(1, RoundingMode::HalfUp);

        if ($fall->isLessThan($this->at('points'))) {
            return [];
        }

        $isWhole = in_array(self::WHOLE, $this->mine, true);
        $mine = array_filter(array_intersect_key($parts, array_flip($this->mine)), static fn (BigDecimal $one): bool => $one->toScale(1, RoundingMode::HalfUp)->isPositive());
        $sum = array_reduce($mine, static fn (BigDecimal $all, BigDecimal $one): BigDecimal => $all->plus($one), BigDecimal::zero())->toScale(1, RoundingMode::HalfUp);

        if (! $isWhole && $sum->multipliedBy(100)->isLessThan($fall->multipliedBy($this->at('share')))) {
            return [];
        }

        arsort($mine);
        uasort($mine, static fn (BigDecimal $one, BigDecimal $other): int => $other->compareTo($one));
        $named = static fn (string $in): string => implode($in === 'ar' ? '، ' : ', ', array_map(static fn (string $one, BigDecimal $by): string => self::say('parts.'.$one, ['points' => self::short($by)])->in($in), array_keys($mine), $mine));
        $left = static fn (array $of): string => self::short(BigDecimal::of(100)->minus(array_reduce(array_intersect_key($of['parts'], $both), static fn (BigDecimal $all, BigDecimal $one): BigDecimal => $all->plus($one), BigDecimal::zero())));
        $missing = array_values(array_unique([...array_keys(array_diff_key($now['parts'] + $was['parts'], $both)), ...$now['open'], ...$was['open']]));

        return [$this->found($isWhole ? ($mine === [] ? 'margin_elsewhere' : 'margin') : 'margin_part', ['points' => self::short($fall), 'now' => $left($now), 'was' => $left($was), 'mine' => self::short($sum), 'parts' => ['en' => $named('en'), 'ar' => $named('ar')]], $this->isGrave($fall),
            ['points' => (string) $fall, 'mine' => (string) $sum, 'now' => $left($now), 'before' => $left($was), 'orders' => $now['orders'], 'orders_before' => $was['orders'], ...array_map(static fn (BigDecimal $one): string => self::short($one), $mine)],
            $fall, $this->where(), null, Insight::DOWN, $missing === [] ? [] : [self::say('else.parts_missing', ['parts' => [
                'en' => implode(', ', array_map(static fn (string $one): string => CostsOfASale::called($one)['en'], $missing)), 'ar' => implode('، ', array_map(static fn (string $one): string => CostsOfASale::called($one)['ar'], $missing)),
            ]])])];
    }

    /**
     * What each cost is out of a hundred of the sale, and what a piece was sold for and cost.
     *
     * @return array{parts: array<string, BigDecimal>, open: list<string>, orders: int, each: ?array{price: BigDecimal, cost: BigDecimal}}|null null where no order has a known cost
     */
    private function of(LegalEntity $company, DateRange $days, string $currency): ?array
    {
        return ReadOnce::of("what is left of company {$company->id} {$days->key()} {$currency}", function () use ($company, $days, $currency): ?array {
            $numbers = function (string ...$names) use ($company, $days, $currency): array {
                $its = $this->figures->run((int) $company->id, ['metrics' => $names], $days->startDate(), $days->endDate(), $currency)->totals;

                return array_map(static fn (string $one): ?BigDecimal => self::number($its[$one] ?? null), $names);
            };
            $told = array_find($this->figures->run((int) $company->id, ['metrics' => ['store_sales_kept', 'store_orders_with_cost', ...array_values(CostsOfASale::FIGURES)], 'dimensions' => ['cost_known'], 'totals' => false], $days->startDate(), $days->endDate(), $currency)->rows, static fn (ResultRow $one): bool => ($one->keys['cost_known'] ?? null) === 'known')?->metrics;

            if ($told === null) {
                return null;
            }

            $left = CostsOfASale::left($told);
            $sale = self::number($left->sale);

            if ($sale === null || ! $sale->isPositive() || array_any($left->before, static fn (Part $one): bool => isset(self::NOT_TOLD[$one->key]) && $one->amount === null)) {
                return null;
            }

            $of = static fn (BigDecimal $cost): BigDecimal => $cost->multipliedBy(100)->dividedBy($sale, 6, RoundingMode::HalfUp);
            $parts = [];

            foreach ($left->parts as $one) {
                $one->amount === null || $parts[$one->key] = $of(BigDecimal::of($one->amount->amount)->abs());
            }

            // Advertising is spent on everything that was sold, so it is held against all of it, on the basis of the other costs.
            [$spent, $all] = $numbers('ad_spend', 'store_sales_kept');
            $spent === null || $all === null || ! $all->isPositive() || $parts[CostsOfASale::ADVERTISING] = $spent->multipliedBy(100)->dividedBy($all, 6, RoundingMode::HalfUp);
            [$many, $back, $sold, $cost] = $numbers('store_article_pieces', 'store_article_pieces_given_back', 'store_article_sales_with_cost', 'store_article_cost');
            // What was given back is out of these sales, and so are the pieces it was given back for.
            $many = $many === null || $back === null ? null : $many->minus($back);

            return [
                'parts' => $parts, 'open' => array_values(array_map(static fn (Part $one): string => $one->key, $left->before)), 'orders' => (int) (string) (self::number($told['store_orders_with_cost'] ?? null) ?? 0),
                'each' => $many === null || ! $many->isPositive() || $sold === null || ! $sold->isPositive() || $cost === null ? null : ['price' => $sold->dividedBy($many, 6, RoundingMode::HalfUp), 'cost' => $cost->dividedBy($many, 6, RoundingMode::HalfUp)],
            ];
        });
    }

    /** @return array{0: string, 1: array<string, string>} the page where this part of it is shown */
    private function where(): array
    {
        return match ($this->mine[0]) {
            CostsOfASale::ADVERTISING => ['/enterprise/marketing', ['view' => 'marketing.overview']],
            'goods' => ['/enterprise/supply', ['view' => 'supply.landed']],
            'payment_fee' => ['/enterprise/treasury', ['view' => 'treasury.fees']],
            default => ['/enterprise/commerce', ['view' => 'commerce.selling']],
        };
    }
}
