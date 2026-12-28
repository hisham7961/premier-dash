<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Supply\Lying;
use App\Domain\Enterprise\Supply\Pace;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Enterprise\Supply\Suppliers;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\FiguresOfTheGround;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\WhatIf\Models\SupplyWays;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** One article of one company: how fast it goes, how much lies there, and how each supplier delivered it the last time. */
final readonly class SupplyGround implements TellsAGround
{
    private const int ARTICLES = 30;

    private const int SUPPLIERS = 4;

    public function __construct(private Stock $stock, private Suppliers $suppliers, private Rates $rates) {}

    public function model(): string
    {
        return SupplyWays::KEY;
    }

    public function permissions(): array
    {
        return [P::ENTERPRISE_VIEW_SUPPLY];
    }

    public function takesSeveral(): bool
    {
        return false;
    }

    public function tellsWhatCame(): bool
    {
        return false;
    }

    public function of(Asked $ask): GroundTold
    {
        $seesStock = $ask->has(P::INVENTORY_VIEW);
        $pace = Pace::of($ask->companies, $seesStock);
        $lying = [];

        foreach ($this->stock->of($ask->companies, $seesStock) as $one) {
            isset($pace[$one->article]) && $one->isSold() && ! $one->isSecond && $lying[$one->article][] = $one;
        }

        uksort($lying, static fn (string $one, string $other): int => bccomp((string) $pace[$other]['a_day'], (string) $pace[$one]['a_day'], 6) ?: strcmp($one, $other));
        $lying = array_slice($lying, 0, self::ARTICLES, true);
        $article = isset($lying[$ask->of['article'] ?? '']) ? $ask->of['article'] : array_key_first($lying);
        $choices = [['key' => 'article', 'value' => $article, 'options' => array_map(static fn (string $key, array $of): array => ['value' => $key, 'title' => $of[0]->name], array_keys($lying), $lying)]];

        if ($article === null) {
            return new GroundTold([], notes: [Said::of('enterprise_whatif.ground.no_article')], choices: $choices);
        }

        $its = $lying[$article];
        $doubt = array_any($its, static fn (Lying $one): bool => $one->isOld() || $one->isDoubted || $one->isApart()) ? ['en' => (string) __('enterprise_whatif.ground.old_count', [], 'en'), 'ar' => (string) __('enterprise_whatif.ground.old_count', [], 'ar')] : null;
        $onHand = array_reduce($its, static fn (BigDecimal $sum, Lying $one): BigDecimal => $sum->plus($one->atMostSellable()), BigDecimal::zero());
        $rights = $seesStock ? [P::INVENTORY_VIEW] : [];

        return new GroundTold([
            'a_day' => Present::told((string) BigDecimal::of($pace[$article]['a_day'])->toScale(3, RoundingMode::HalfUp), null, null, ...$rights),
            'on_hand' => Present::told((string) $onHand->strippedOfTrailingZeros(), $doubt, null, ...$rights), ...$this->price($ask, $its[0]->thing),
        ], $this->ways($ask, $article), [Said::of('enterprise_whatif.ground.supply')], $choices);
    }

    /** @return array<string, Present> what a piece is sold for on average in the shops */
    private function price(Asked $ask, ?int $thing): array
    {
        if ($thing === null) {
            return [];
        }

        $figures = new FiguresOfTheGround($ask);
        $told = $figures->totals(['store_article_sales', 'store_article_pieces'], ['article' => [(string) $thing]]);

        return ['price' => $figures->present(Pooled::ratio($told['store_article_sales'], $told['store_article_pieces']), Unit::MONEY, 'store_article_sales', 'store_article_pieces')];
    }

    /** @return array<string, array{name: string, values: array<string, Present>}> the last order at each supplier, with its price, number and days */
    private function ways(Asked $ask, string $article): array
    {
        if (! $ask->has(P::PURCHASES_VIEW)) {
            return [];
        }

        $purchases = Purchases::of($ask->companies, ...[...Suppliers::year(), true]);
        $known = [];

        foreach ($this->suppliers->of($ask->companies, $purchases, $ask->currency) as $one) {
            $known[$one->key] = $one;
        }

        $ways = [];
        // A price in another money that nobody can turn is not one in this money.
        $noRate = ['en' => (string) __('enterprise_whatif.ground.no_rate', [], 'en'), 'ar' => (string) __('enterprise_whatif.ground.no_rate', [], 'ar')];

        foreach ($purchases as $one) {
            $isIt = static fn (array $of): bool => $of['article'] === $article;
            $line = array_find($one->articles(), $isIt) ?? array_find($one->lines, $isIt);

            // Nothing was bought with an order that was called off.
            if ($line === null || $one->state === 'cancelled' || isset($ways['s'.count($ways)]) || isset($seen[$one->supplier]) || count($ways) === self::SUPPLIERS || ! BigDecimal::of($line['ordered'])->isPositive()) {
                continue;
            }

            $seen[$one->supplier] = true;
            $supplier = $known[$one->supplier] ?? null;
            // Paid in the currency everything stands in, there is no rate and none that could be another.
            $isAbroad = trim((string) $one->currency) !== $ask->currency;
            $rate = $one->currency === null || ! $isAbroad ? null : $this->rates->turned($one->company, '1', $one->currency, $ask->currency, BusinessTime::today()->toDateString());
            $days = $supplier === null || $supplier->days === [] ? self::daysOf($one) : self::middle($supplier->days);
            $ways['s'.count($ways)] = ['name' => $one->supplierName, 'values' => array_filter([
                'pieces' => Present::told($line['ordered'], null, null, P::PURCHASES_VIEW), 'piece_price' => $isAbroad && $rate === null ? Present::unknown($noRate) : Present::told($line['price'], null, null, P::PURCHASES_VIEW),
                'rate' => $rate === null ? null : Present::told($rate->toDecimalString(), null, null, P::PURCHASES_VIEW), 'days' => Present::told($days === null ? null : (string) $days, null, null, P::PURCHASES_VIEW),
                'terms_days' => ($supplier->termsDays ?? $one->termsDays) === null ? null : Present::told((string) ($supplier->termsDays ?? $one->termsDays), null, null, P::PURCHASES_VIEW),
            ])];
        }

        return $ways;
    }

    private static function daysOf(Purchase $one): ?int
    {
        return $one->receivedOn === null ? null : max(0, (int) CarbonImmutable::parse($one->orderedOn)->diffInDays($one->receivedOn));
    }

    /** @param  non-empty-list<int>  $days */
    private static function middle(array $days): int
    {
        sort($days);

        return $days[intdiv(count($days) - 1, 2)];
    }
}
