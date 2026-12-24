<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Books;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Business\ProductCards;
use App\Domain\Intelligence\Abc\AbcClass;
use App\Domain\Intelligence\CustomerKind;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\ShareOfTotal;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Ports\KnowsTheRegister;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\BrandBook;
use App\Domain\Strategy\Profile\Registers\OfferBook;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\ProductBrand;
use App\Models\StrategyBrand;
use Brick\Math\BigDecimal;

/**
 * Proposes what the books and the registers know about a company, so that a person is asked only for what
 * nobody knows.
 *
 * Every figure is asked of the engine by {@see CompanyFigures}, for whoever is in view or for nobody. What
 * is found waits for a person and names what it takes to see it. What the books do not say is told as not
 * read, with the reason, and is never taken for "there is none". That something is sold says nothing of a
 * right to its brand.
 */
final readonly class FactsFromTheBooks
{
    /** Enough to say who a company is. The rest of a catalogue is looked up where it is. */
    private const MOST_BRANDS = 60;

    private const MOST_PRODUCTS = 60;

    private const MOST_COUNTRIES = 40;

    private const BEST = 10;

    /** Two kinds of customer are both served where the smaller brings at least this much of a hundred. */
    private const SMALLEST_SEGMENT = 5;

    public function __construct(
        private CompanyFigures $figures,
        private ProductCards $cards,
        private KnowsTheRegister $register,
        private FactBook $facts,
        private BrandBook $brands,
        private OfferBook $offers,
        private EntityClock $clock,
    ) {}

    public function look(LegalEntity $company): Looked
    {
        $looked = new Looked;
        $today = $this->clock->today($company)->toDateString();
        $year = DateRange::of($this->clock->today($company)->subDays(364)->toDateString(), $today);

        foreach ($this->register->facts($company, $today) as $draft) {
            $looked->count($this->facts->propose($company, $draft)[1]);
        }

        $brands = $this->brands($company, $year, $looked);
        $this->offers($company, $year, $brands, $looked);
        $this->plans($company, $year, $looked);
        $this->markets($company, $year, $looked);
        $this->segments($company, $year, $looked);
        $this->suppliers($company, $year, $looked);
        $this->levels($company, $year, $looked);

        return $looked;
    }

    /** @return array<int, int> the brand of this company by the number of the brand of the installation */
    private function brands(LegalEntity $company, DateRange $year, Looked $looked): array
    {
        $found = $this->ask($company, 'brands', ['metrics' => ['revenue'], 'dimensions' => ['brand'], 'sort' => 'revenue', 'limit' => self::MOST_BRANDS], $year, $looked);
        $names = ProductBrand::query()->whereKey(array_map(static fn (Found $one): int => (int) $one->key, $found))->get()->keyBy('id');
        $ids = [];

        foreach ($found as $one) {
            $brand = $names->get((int) $one->key);

            if ($brand === null) {
                continue;
            }

            [$row, $isNew] = $this->brands->enter(
                $company, ['name' => $brand->name, 'name_ar' => $brand->name_ar, 'product_brand_id' => (int) $brand->id], Origin::BOOKS, null,
                [$one->evidence('strategy_know.rests_on.brand_sold', ['brand' => $brand->name])], [Said::of('strategy_know.found.sold_last_year')], $one->needs,
            );
            $ids[(int) $brand->id] = (int) $row->id;
            $looked->count(self::outcome($isNew, $row->state));
        }

        return $ids;
    }

    /** @param  array<int, int>  $brands */
    private function offers(LegalEntity $company, DateRange $year, array $brands, Looked $looked): void
    {
        $found = $this->ask($company, 'offers', ['metrics' => ['revenue', 'average_selling_price'], 'dimensions' => ['product'], 'sort' => 'revenue', 'limit' => self::MOST_PRODUCTS], $year, $looked);

        foreach (self::byBooks($found) as $sold) {
            $cards = $this->cards->ofProducts(array_map(static fn (Found $one): int => (int) $one->key, $sold), [$sold[0]->companyId]);
            $sold = array_values(array_filter($sold, static fn (Found $one): bool => isset($cards[(int) $one->key])));

            foreach ($sold as $one) {
                $card = $cards[(int) $one->key];
                [$row, $isNew] = $this->offers->enter($company, [
                    'kind' => $card['type'] === 'service' ? 'service' : 'product', 'name' => $card['name'], 'strategy_brand_id' => $brands[$card['brand_id'] ?? 0] ?? null,
                    'category' => $card['category'], 'sku' => $card['sku'], 'gtin' => $card['barcode'], 'unit' => $card['unit'],
                    'links' => [['of' => 'product', 'account' => $card['account'], 'number' => $card['number']]],
                ], Origin::BOOKS, null, [$one->evidence('strategy_know.rests_on.product_sold', ['product' => $card['name']])], [Said::of('strategy_know.found.sold_last_year')], $one->needs);
                $looked->count(self::outcome($isNew, $row->state));
            }

            $this->bestSellers($company, $sold, $cards, $year, $looked);
        }
    }

    /**
     * What sells best and at which prices, said of one set of books. Two accounts have a list each.
     *
     * @param  list<Found>  $sold  the one that brings most first
     * @param  array<int, array<string, mixed>>  $cards
     */
    private function bestSellers(LegalEntity $company, array $sold, array $cards, DateRange $year, Looked $looked): void
    {
        if ($sold === []) {
            return;
        }

        $best = array_slice($sold, 0, self::BEST);
        $classes = $this->classes($company, $sold[0]->companyId, $year);
        $inA = count(array_keys($classes, AbcClass::A, true));
        $ofBooks = count($this->figures->askEach($company, ['metrics' => ['line_count']], $year)) > 1 ? '-'.$sold[0]->companyId : '';
        $looked->count($this->facts->propose($company, new FactDraft(
            Section::OPERATIONS, 'operation:best_sellers'.$ofBooks,
            ['kind' => 'best_sellers', 'items' => array_map(static fn (Found $one): array => array_filter([
                'id' => (int) $one->key, 'name' => $cards[(int) $one->key]['name'], 'share' => $one->share, 'class' => $classes[(int) $one->key] ?? null,
            ]), $best)],
            Origin::BOOKS, 'revenue-by-product', $year->endDate(), array_map(static fn (Found $one): EvidenceDraft => $one->evidence('strategy_know.rests_on.product_sold', ['product' => $cards[(int) $one->key]['name']]), $best),
            $classes === [] ? Said::of('strategy_know.found.best_sellers', ['count' => count($best)])
                : Said::of('strategy_know.found.best_sellers_ranked', ['count' => count($best), 'first' => $inA, 'all' => count($classes)]), needs: $sold[0]->needs,
        ))[1]);

        $prices = array_values(array_filter(array_map(static fn (Found $one): ?string => ($one->metrics['average_selling_price'] ?? null)?->money() === null ? null : $one->metrics['average_selling_price']->decimal(), $sold)));

        // A band of two prices is two prices.
        if (count($prices) < 3) {
            $looked->could('price_band', Said::of('strategy_know.why_not.too_few_prices'));

            return;
        }

        $all = $looked->outOf('offers', $sold[0]->companyId);
        $how = $all === null ? Said::of('strategy_know.found.price_band', ['count' => count($prices)]) : Said::of('strategy_know.found.price_band_in_part', ['count' => count($prices), 'all' => $all]);
        usort($prices, static fn (string $one, string $other): int => BigDecimal::of($one)->compareTo($other));
        $looked->count($this->facts->propose($company, new FactDraft(
            Section::OPERATIONS, 'operation:price_band'.$ofBooks,
            ['kind' => 'price_band', 'figures' => [
                'low' => $prices[0], 'middle' => $prices[intdiv(count($prices), 2)], 'high' => $prices[count($prices) - 1],
                'currency' => $sold[0]->metrics['average_selling_price']->money()?->currency, 'products' => count($prices), ...($all === null ? [] : ['of' => $all]),
            ], 'as_of' => $year->endDate()],
            Origin::DERIVED, 'average-price-by-product', $year->endDate(),
            [new EvidenceDraft(EvidenceKind::ESTIMATE, ['method' => 'average-price-by-product', 'inputs' => ['prices' => $prices, 'days' => [$year->startDate(), $year->endDate()]]], Standing::INFERRED,
                said: $how, happenedFrom: $year->startDate(), happenedTo: $year->endDate(), needs: $sold[0]->needs)],
            $how, needs: $sold[0]->needs,
        ))[1]);
    }

    private function plans(LegalEntity $company, DateRange $year, Looked $looked): void
    {
        foreach ($this->ask($company, 'plans', ['metrics' => ['active_subscriptions'], 'dimensions' => ['subscription_plan'], 'limit' => self::MOST_PRODUCTS], $year, $looked) as $one) {
            // The key names the account and the number of the plan in it.
            if (preg_match('/^(\d+)\D+(\d+)$/D', $one->key, $in) !== 1 || trim($one->label) === '') {
                continue;
            }

            $period = $this->cards->periodsOfPlans((int) $in[1], [(int) $in[2]])[(int) $in[2]] ?? null;
            [$row, $isNew] = $this->offers->enter($company, [
                'kind' => 'plan', 'name' => $one->label, 'period_every' => $period['every'] ?? null, 'period_unit' => $period['unit'] ?? null,
                'links' => [['of' => 'plan', 'account' => (int) $in[1], 'number' => (int) $in[2]]],
            ], Origin::BOOKS, null, [$one->evidence('strategy_know.rests_on.plan_running', ['plan' => $one->label])], [Said::of('strategy_know.found.plan_running')], $one->needs);
            $looked->count(self::outcome($isNew, $row->state));
        }
    }

    private function markets(LegalEntity $company, DateRange $year, Looked $looked): void
    {
        foreach ($this->ask($company, 'markets', ['metrics' => ['order_count'], 'dimensions' => ['country'], 'sort' => 'order_count', 'limit' => self::MOST_COUNTRIES], $year, $looked) as $one) {
            $country = strtoupper($one->key);

            if (CountryCodes::known($country)) {
                $names = CountryCodes::names($country);
                $looked->count($this->facts->propose($company, new FactDraft(
                    Section::MARKETS, 'market:'.$country, ['country' => $country, 'state' => 'present', ...$names], Origin::BOOKS, 'orders-by-country', $year->endDate(),
                    [$one->evidence('strategy_know.rests_on.orders_from', ['country' => ['en' => $names['name'], 'ar' => $names['name_ar']]], $country)],
                    Said::of('strategy_know.found.orders_from'), needs: $one->needs,
                ))[1]);
            }
        }
    }

    /** Whether it sells to businesses or to people: concluded from what its customers are marked as. */
    private function segments(LegalEntity $company, DateRange $year, Looked $looked): void
    {
        foreach ($this->ask($company, 'segments', ['metrics' => ['revenue'], 'dimensions' => ['customer_kind'], 'sort' => 'revenue', 'limit' => 5], $year, $looked) as $one) {
            $kind = [CustomerKind::BUSINESS => 'business', CustomerKind::INDIVIDUAL => 'consumer'][$one->key] ?? null;

            if ($kind === null || $one->share === null || (int) $one->share < self::SMALLEST_SEGMENT) {
                continue;
            }

            $looked->count($this->facts->propose($company, new FactDraft(
                Section::SEGMENTS, 'segment:'.$kind, ['kind' => $kind, 'name' => (string) __('strategy_know.segments.'.$kind, [], 'en'), 'name_ar' => (string) __('strategy_know.segments.'.$kind, [], 'ar')],
                Origin::DERIVED, 'revenue-by-kind-of-customer', $year->endDate(), [$one->evidence('strategy_know.rests_on.segment', ['kind' => Said::of('strategy_know.segments.'.$kind)])],
                Said::of('strategy_know.found.segment'), needs: $one->needs,
            ))[1]);
        }
    }

    private function suppliers(LegalEntity $company, DateRange $year, Looked $looked): void
    {
        $found = $this->ask($company, 'suppliers', ['metrics' => ['purchase_cost'], 'dimensions' => ['supplier'], 'sort' => 'purchase_cost', 'limit' => self::BEST], $year, $looked);

        foreach (self::byBooks($found) as $companyId => $bought) {
            $looked->count($this->facts->propose($company, new FactDraft(
                Section::OPERATIONS, 'operation:suppliers'.(count(self::byBooks($found)) > 1 ? '-'.$companyId : ''),
                ['kind' => 'suppliers', 'items' => array_map(static fn (Found $one): array => array_filter(['id' => $one->key, 'name' => $one->label, 'share' => $one->share]), $bought)],
                Origin::BOOKS, 'purchases-by-supplier', $year->endDate(), array_map(static fn (Found $one): EvidenceDraft => $one->evidence('strategy_know.rests_on.supplier', ['supplier' => $one->label]), $bought),
                Said::of('strategy_know.found.suppliers', ['count' => count($bought)]), needs: $bought[0]->needs,
            ))[1]);
        }
    }

    /** What is held in stock, whether what was ordered comes on its day, and what being in business costs. */
    private function levels(LegalEntity $company, DateRange $year, Looked $looked): void
    {
        foreach (['stock' => ['inventory_value', 'stock_cover_days'], 'lead_time' => ['receipt_on_time_rate', 'average_receipt_delay'], 'costs' => ['cost_of_sales', 'operating_expenses']] as $kind => $ids) {
            $known = array_filter(array_map(fn (string $id): Figure => $this->figures->metric($company, $id, $year), $ids), static fn (Figure $one): bool => $one->metric->isAvailable() && ! $one->metric->isRange());

            if ($known === []) {
                $looked->could($kind, self::why($this->figures->metric($company, $ids[0], $year)->metric));

                continue;
            }

            $looked->count($this->facts->propose($company, new FactDraft(
                Section::OPERATIONS, 'operation:'.$kind,
                ['kind' => $kind, 'figures' => array_values(array_map(static fn (Figure $one): array => array_filter([
                    'metric' => $one->id, 'value' => $one->metric->decimal(), 'currency' => $one->metric->money()?->currency, 'is_estimated' => $one->metric->isEstimated() ?: null,
                ]), $known)), 'as_of' => $year->endDate()],
                Origin::BOOKS, 'level-of-'.$kind, $year->endDate(), array_values(array_map(static fn (Figure $one): EvidenceDraft => EvidenceDraft::ofFigure($one), $known)),
                Said::of('strategy_know.found.'.$kind), needs: array_values(array_unique(array_merge(...array_map(static fn (Figure $one): array => $one->needs, array_values($known))))),
                standing: array_filter($known, static fn (Figure $one): bool => $one->metric->isEstimated()) === [] ? null : Standing::ESTIMATED,
            ))[1]);
        }
    }

    /** @return array<int, string> product => its class in the ABC analysis of this set of books */
    private function classes(LegalEntity $company, int $companyId, DateRange $year): array
    {
        $ranking = $this->figures->classesOfEach($company, 'revenue', 'product', $year)[$companyId] ?? null;
        $classes = [];

        foreach ($ranking->entries ?? [] as $entry) {
            if (($entry->keys['product'] ?? null) !== null && AbcClass::isRanked($entry->class)) {
                $classes[(int) $entry->keys['product']] = $entry->class;
            }
        }

        return $classes;
    }

    /**
     * One question of each set of books, with the share of each answer in its whole.
     *
     * @param  array{metrics: non-empty-list<string>, dimensions: non-empty-list<string>, sort?: string, limit?: int}  $query
     * @return list<Found>
     */
    private function ask(LegalEntity $company, string $what, array $query, DateRange $year, Looked $looked): array
    {
        $needs = $this->figures->needs($company, $query['metrics'], $query['dimensions']);
        [$id, $by] = [$query['metrics'][0], $query['dimensions'][0]];
        $found = [];
        $answers = $this->figures->askEach($company, $query, $year);

        if ($answers === []) {
            // No company in Odoo: the question itself says why there is no answer.
            $looked->could($what, self::why($this->figures->ask($company, $query, $year)->totals[$id] ?? null));
        }

        foreach ($answers as $of) {
            /** @var QueryResult $result */
            $result = $of['result'];
            $whole = $result->totals[$id] ?? null;

            if ($result->rows === [] && ($whole === null || ! $whole->isAvailable())) {
                $looked->could($what, self::why($whole));
            }

            // The suppliers are said to be the largest ones, and so is each list of the best.
            if ($result->totalGroups > count($result->rows) && $what !== 'suppliers') {
                $looked->onlyTheFirst($what, $of['company_id'], count($result->rows), $result->totalGroups);
            }

            foreach ($result->rows as $row) {
                /** @var ResultRow $row */
                $figure = $row->metrics[$id] ?? null;

                if (($row->keys[$by] ?? null) === null || $figure === null || ! $figure->isAvailable() || str_starts_with((string) $figure->decimal(), '-') || BigDecimal::of((string) $figure->decimal())->isZero()) {
                    continue;
                }

                $found[] = new Found(
                    (string) $row->keys[$by], (string) ($row->labels[$by] ?? ''), $row->metrics, $of['company_id'], $id, $by, $needs, $year, $whole === null ? null : ShareOfTotal::of($figure, $whole),
                );
            }
        }

        return $found;
    }

    private static function why(?Metric $missing): Said
    {
        $said = $missing?->explained();

        return ($said['en'] ?? null) === null ? Said::of('strategy_know.why_not.nothing_in_a_year') : Said::of('strategy_know.why_not.as_told', ['text' => ['en' => (string) $said['en'], 'ar' => (string) $said['ar']]]);
    }

    /**
     * @param  list<Found>  $found
     * @return array<int, non-empty-list<Found>>
     */
    private static function byBooks(array $found): array
    {
        $by = [];

        foreach ($found as $one) {
            $by[$one->companyId][] = $one;
        }

        return $by;
    }

    private static function outcome(bool $isNew, string $state): string
    {
        return match (true) {
            $isNew => FactBook::NEW,
            $state === StrategyBrand::REFUSED => FactBook::TURNED_DOWN,
            default => FactBook::KNOWN,
        };
    }
}
