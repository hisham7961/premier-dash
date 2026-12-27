<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Abc\AbcClass;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\Agreements\AgreedRate;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Commerce\Audit\Finding;
use App\Domain\Intelligence\Commerce\Audit\Looked;
use App\Domain\Intelligence\Commerce\Audit\Meant;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Support\LastCounted;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Looks over the selling of some days for what loses money or does not fit: articles under their cost, codes and offers
 * that lose, prices that differ, fees that rose, records that disagree, customers that cost more than they leave, stock
 * that is not there, returns out of the ordinary, and much sold that leaves little.
 *
 * Nothing is said of what has too few orders behind it. A difference that is only the tax, or that somebody of the
 * company meant, is told as that and not as a mistake. What it could not look at is told too. It changes nothing.
 *
 * Several companies are looked over beside each other and never as one: a code or an article belongs to its company, what is
 * usual is what is usual there, and a finding stands under the company whose it is.
 */
final readonly class CommercialAudit
{
    public const string BELOW_COST = 'below_cost';

    public const string OFFER_LOSES = 'offer_loses';

    public const string PRICES_APART = 'prices_apart';

    public const string FEE_ROSE = 'fee_rose';

    public const string RECORDS_APART = 'records_apart';

    public const string DEAR_CUSTOMERS = 'dear_customers';

    public const string STOCK_APART = 'stock_apart';

    public const string RETURNS = 'returns';

    public const string LITTLE_LEFT = 'little_left';

    public const array KINDS = [self::BELOW_COST, self::OFFER_LOSES, self::PRICES_APART, self::FEE_ROSE, self::RECORDS_APART, self::DEAR_CUSTOMERS, self::STOCK_APART, self::RETURNS, self::LITTLE_LEFT];

    /** How many orders, payments or pieces something needs before anything is said of it. */
    public const array LEAST = [
        self::BELOW_COST => 3, self::OFFER_LOSES => 5, self::PRICES_APART => 2, self::FEE_ROSE => 20, self::RECORDS_APART => 1, self::DEAR_CUSTOMERS => 10, self::STOCK_APART => 1, self::RETURNS => 20, self::LITTLE_LEFT => 10,
    ];

    /** Prices this much of a hundred apart are the same price: rates and roundings move that much by themselves. */
    public const string SAME_PRICE = '5';

    /** So many points of a hundred a fee has to rise before it is told. */
    public const string FEE_POINTS = '0.2';

    /** Older than this nobody knows what is on a shelf. */
    public const int STOCK_DAYS = 14;

    /** Records that differ, by the kinds of cases that are about money. */
    private const array CASES = ['order_invoice', 'invoice_payment', 'payment_payout', 'payout_bank', 'refund', 'cod', 'fee'];

    public function __construct(private QueryEngine $engine, private PricesSeen $prices, private JoinsToThings $things, private CurrencyConverter $rates) {}

    /**
     * @param  User|null  $reader  nobody where work without a person asks: then the context has to stand for nobody as well
     * @param  list<Meant>  $meant  what the company said of its prices
     * @param  list<AgreedRate>  $agreed  what sources may take by contracts this reader may open
     * @param  list<string>|null  $kinds  only these
     * @param  list<int>|null  $stores
     * @return array<string, Looked> by the kind
     */
    public function over(MetricContext $context, ?User $reader, array $meant = [], ?array $kinds = null, ?array $stores = null, array $agreed = []): array
    {
        $ask = fn (array $metrics, array $by = [], array $filters = [], ?MetricContext $of = null): QueryResult => $this->engine->run(
            AnalyticsQuery::asked(['metrics' => $metrics, 'dimensions' => $by, 'totals' => $by === ['business', 'article'], 'filters' => $filters + ($stores === null ? [] : ['source' => $stores])], $reader, $of ?? $context)->overWholeSet(), $of ?? $context,
        );
        // Two questions rest on it, and it is asked once.
        $articles = static fn (bool $withProfit): QueryResult => ReadOnce::of('the audit asks of articles '.$context->range->key().json_encode([$context->entityIds, $context->reportingCurrency, $stores, $withProfit]), static fn (): QueryResult => $ask([
            'store_article_sales', 'store_article_pieces', 'store_article_pieces_back', 'store_article_back_rate', ...$withProfit ? ['store_article_sales_with_cost', 'store_article_profit', 'store_article_margin'] : [],
        ], ['business', 'article']));
        $ofEach = static fn (QueryResult $told): array => count($context->entityIds) === 1 ? [$context->entityIds[0] => $told->totals] : self::byCompany($ask(array_keys($told->totals), ['business']));
        $seesProfit = in_array(self::LITTLE_LEFT, $kinds ?? self::KINDS, true);
        $looks = [];

        foreach ($kinds ?? self::KINDS as $kind) {
            $looks[$kind] = match ($kind) {
                self::BELOW_COST => $this->belowCost($context, $meant, $stores), self::OFFER_LOSES => $this->offers($context, $ask), self::PRICES_APART => $this->pricesApart($context, $meant, $stores),
                self::FEE_ROSE => $this->fees($context, $stores, $agreed), self::RECORDS_APART => $this->records($context, $stores), self::DEAR_CUSTOMERS => $this->customers($context, $ask, $stores),
                self::STOCK_APART => $this->stock($context, $stores), self::RETURNS => $this->returns($context, $articles($seesProfit), $ofEach), self::LITTLE_LEFT => $this->littleLeft($context, $articles(true), $ofEach),
            };
        }

        return $looks;
    }

    /** @return array<int, array<string, Metric>> the figures of each company, by its number */
    private static function byCompany(QueryResult $told): array
    {
        return array_column(array_map(static fn (ResultRow $one): array => [(int) $one->keys['business'], $one->metrics], $told->rows), 1, 0);
    }

    /**
     * Pieces that were sold for less than they cost with the fees of their store, line by line: an average over a month
     * would hide a week of it. What came back and what was given away is not judged.
     *
     * @param  list<Meant>  $meant
     * @param  list<int>|null  $stores
     */
    private function belowCost(MetricContext $context, array $meant, ?array $stores): Looked
    {
        $fees = FeesTaken::in($context, $stores);
        $kept = array_map(static fn (FeesTaken $one): string => (string) BigDecimal::one()->minus($one->part), $fees);
        $how = $this->things->how('article', ToldSources::STORE_SOLD);
        [$key, $label, $joins] = [$how['key'] ?? 'null::bigint', $how['label'] ?? 'null::text', $how['joins'] ?? []];
        $lines = FactSource::query(ToldSources::STORE_SOLD, $context, $joins)->when($stores !== null, static fn ($some) => $some->whereIn('f.connect_source_id', $stores))->whereRaw('f.costed and f.is_gift is not true and coalesce(f.pieces_back, 0) = 0')
            ->groupBy('f.id', 'f.legal_entity_id', 'f.connect_source_id', 'f.parent_id', 'h.on_day', 'h.currency')->havingRaw('sum(f.pieces) > 0')
            ->selectRaw("f.legal_entity_id as company, f.connect_source_id as store, min({$key}) as article, coalesce(min({$label}), min(f.name)) as name, min(coalesce(f.sku, f.product_key)) as sku, f.parent_id as of_order, h.on_day as day, h.currency, sum(f.pieces) as pieces,
                sum(f.amount) filter (where f.kind = 'sold') as sold, sum(f.amount) filter (where f.kind = 'cost') as cost, min(f.currency) filter (where f.kind = 'cost') as cost_currency");
        $sold = DB::query()->fromSub($lines, 'l');
        $turn = [];

        foreach ((clone $sold)->whereColumn('l.currency', '<>', 'l.cost_currency')->distinct()->get(['l.company', 'l.currency', 'l.cost_currency']) as $pair) {
            $book = FactSource::bookOf((int) $pair->company);
            $on = $context->range->end;
            $turn[] = [(int) $pair->company, $pair->cost_currency, $pair->currency, $this->rates->canConvert($pair->cost_currency, $pair->currency, $on, ...$book) ? (string) $this->rates->convert(Money::of('1', $pair->cost_currency), $pair->currency, $on, $book['companyId'], connectionId: $book['connectionId'])->amount : null];
        }

        $rate = $turn === [] ? 'case when l.currency = l.cost_currency then 1 end' : 'case when l.currency = l.cost_currency then 1 else (select t.rate from (values '.implode(', ', array_fill(0, count($turn), '(?::bigint, ?::text, ?::text, ?::numeric)')).') as t (company, one, other, rate) where t.company = l.company and t.one = l.cost_currency and t.other = l.currency) end';
        $keep = $kept === [] ? '1' : 'coalesce((select k.part from (values '.implode(', ', array_fill(0, count($kept), '(?::bigint, ?::numeric)')).') as k (store, part) where k.store = l.store), 1)';
        $judged = (clone $sold)->selectRaw("l.*, l.cost * {$rate} as costs, l.sold * {$keep} as keeps", [...array_merge(...array_values($turn ?: [[]])), ...array_merge(...array_map(static fn (int $store, string $part): array => [$store, $part], array_keys($kept), array_values($kept)) ?: [[]])]);
        $rows = DB::query()->fromSub($judged, 'j')->whereNotNull('j.costs')->groupBy('j.company', 'j.store', 'j.article', 'j.currency')->groupByRaw('case when j.article is null then j.sku end')
            ->selectRaw('j.company, j.store, j.article, j.currency, min(j.name) as name, min(j.sku) as sku, count(distinct j.of_order) as orders, count(distinct j.of_order) filter (where j.keeps < j.costs) as under, sum(j.pieces) filter (where j.keeps < j.costs) as pieces,
                sum(j.keeps) filter (where j.keeps < j.costs) as keeps, sum(j.costs) filter (where j.keeps < j.costs) as costs, min(j.day) filter (where j.keeps < j.costs)::text as began, max(j.day) filter (where j.keeps < j.costs)::text as ended, sum(j.sold) as sold, sum(j.pieces) as all_pieces')->get();
        $names = $this->names($context, $rows->pluck('store')->all());
        $findings = [];

        foreach ($rows as $one) {
            $stores = [(int) $one->store => $names[(int) $one->store] ?? ''];
            $about = ['kind' => 'product', 'id' => $one->article === null ? null : (int) $one->article, 'key' => $one->sku, 'name' => $one->name];

            if ((int) $one->under >= self::LEAST[self::BELOW_COST]) {
                $each = static fn (string $of): Metric => Metric::ok(Money::of(BigDecimal::of($of)->dividedBy($one->pieces, 6, RoundingMode::HalfUp), $one->currency)->rounded());
                $keeps = isset($fees[(int) $one->store]) ? $fees[(int) $one->store]->under($each($one->keeps)) : $each($one->keeps);
                $findings[] = new Finding(
                    self::BELOW_COST, Finding::WRONG, Finding::TO_COMMERCE, (int) $one->company, $about, $stores, $keeps, $each($one->costs), $this->inOne($context, Money::of(BigDecimal::of($one->costs)->minus($one->keeps), $one->currency), (int) $one->company),
                    (int) $one->under, 'under_its_cost', $one->began, $one->ended,
                );
            }

            $least = array_find($meant, static fn (Meant $rule): bool => $rule->least !== null && $rule->isAbout((int) $one->company, $about['id'], [(int) $one->store]));
            $asked = $least === null ? null : $this->inOne($context, $least->least, (int) $one->company);
            $got = $least === null ? null : $this->inOne($context, Money::of(BigDecimal::of($one->sold)->dividedBy($one->all_pieces, 6, RoundingMode::HalfUp), $one->currency), (int) $one->company);

            if ($asked?->money() !== null && $got?->money() !== null && $got->money()->compareTo($asked->money()) < 0) {
                $findings[] = new Finding(self::BELOW_COST, Finding::WRONG, Finding::TO_COMMERCE, (int) $one->company, $about, $stores, $got, $asked, null, (int) $one->orders, 'under_the_least_price', $context->range->startDate(), $context->range->endDate(), $least->rule);
            }
        }

        $isOpen = $rows->contains(static fn (stdClass $one): bool => ! isset($fees[(int) $one->store]) || $fees[(int) $one->store]->known < $fees[(int) $one->store]->of);

        return new Looked(self::BELOW_COST, $rows->filter(static fn (stdClass $one): bool => (int) $one->orders >= self::LEAST[self::BELOW_COST])->count(), self::LEAST[self::BELOW_COST], self::heaviest($findings), $rows->isEmpty() ? 'no_cost' : ($isOpen ? 'fees_untold' : null));
    }

    /** @param  callable(list<string>, list<string>, array<string, mixed>, ?MetricContext=): QueryResult  $ask */
    private function offers(MetricContext $context, callable $ask): Looked
    {
        [$looked, $isOpen, $findings] = [0, false, []];

        foreach ($ask(['store_sales_kept', 'store_orders_with_cost', ...array_values(CostsOfASale::FIGURES)], ['business', 'coupon'], ['cost_known' => ['known']])->rows as $row) {
            $orders = (int) $row->metrics['store_orders_with_cost']->decimal();

            if ($row->keys['coupon'] === null || $orders < self::LEAST[self::OFFER_LOSES]) {
                continue;
            }

            $looked++;
            $left = CostsOfASale::left($row->metrics);
            // A loss is one whatever comes on top. A code that seems to leave something may only wait for its fees.
            $isOpen = $isOpen || (! $left->isWhole() && $left->amount->money()?->isNegative() !== true);

            if ($left->amount->money()?->isNegative() === true) {
                $findings[] = new Finding(
                    self::OFFER_LOSES, Finding::WRONG, Finding::TO_COMMERCE, (int) $row->keys['business'], ['kind' => 'offer', 'id' => null, 'key' => (string) $row->keys['coupon'], 'name' => (string) $row->keys['coupon']], [],
                    $left->amount, $left->sale, Metric::ok($left->amount->money()->abs()), $orders, 'leaves_less_than_nothing', $context->range->startDate(), $context->range->endDate(),
                );
            }
        }

        return new Looked(self::OFFER_LOSES, $looked, self::LEAST[self::OFFER_LOSES], self::heaviest($findings), $looked === 0 ? 'no_offers' : ($isOpen ? 'costs_untold' : null));
    }

    /**
     * @param  list<Meant>  $meant
     * @param  list<int>|null  $stores
     */
    private function pricesApart(MetricContext $context, array $meant, ?array $stores): Looked
    {
        $of = [];

        foreach ($this->prices->in($context, $stores) as $one) {
            $of[$one->article][] = $one;
        }

        $of = array_filter($of, static fn (array $its): bool => count($its) >= self::LEAST[self::PRICES_APART]);
        $findings = [];

        foreach ($of as $article => $its) {
            $found = self::apart($its, $meant);

            if ($found !== null) {
                [$verdict, $why, $low, $high, $rule] = $found;
                $findings[] = new Finding(
                    self::PRICES_APART, $verdict, Finding::TO_COMMERCE, $low->company, ['kind' => 'product', 'id' => $article, 'key' => null, 'name' => $low->name], [$low->store => $low->storeName, $high->store => $high->storeName],
                    $verdict === Finding::TAX || $verdict === Finding::UNKNOWN || $why === 'one_number_in_two_currencies' ? Metric::ok($low->price) : $low->net, $verdict === Finding::TAX || $verdict === Finding::UNKNOWN || $why === 'one_number_in_two_currencies' ? Metric::ok($high->price) : $high->net,
                    null, count($its), $why, min($low->on, $high->on), max($low->on, $high->on), $rule,
                );
            }
        }

        return new Looked(self::PRICES_APART, count($of), self::LEAST[self::PRICES_APART], self::heaviest($findings), $of === [] ? 'no_second_store' : null);
    }

    /**
     * The two prices of an article that are furthest from each other, and what they are to each other. Null where they are the same price.
     *
     * @param  non-empty-list<PriceSeen>  $its
     * @param  list<Meant>  $meant
     * @return array{string, string, PriceSeen, PriceSeen, ?int}|null
     */
    public static function apart(array $its, array $meant = []): ?array
    {
        foreach ($its as $at => $one) {
            foreach (array_slice($its, $at + 1) as $other) {
                if ($one->price->currency !== $other->price->currency && $one->price->amount->isEqualTo($other->price->amount) && self::gap($one->net, $other->net)?->isGreaterThan(self::SAME_PRICE) === true) {
                    return [Finding::WRONG, 'one_number_in_two_currencies', $one, $other, null];
                }
            }
        }

        $told = array_values(array_filter($its, static fn (PriceSeen $one): bool => $one->net->money() !== null));
        usort($told, static fn (PriceSeen $one, PriceSeen $other): int => $one->net->money()->compareTo($other->net->money()));
        [$low, $high] = [$told[0] ?? null, $told === [] ? null : $told[count($told) - 1]];
        $gap = count($told) < 2 ? null : self::gap($low->net, $high->net);

        if ($gap?->isGreaterThan(self::SAME_PRICE) === true) {
            $rule = array_find($meant, static fn (Meant $rule): bool => $rule->percent !== null && $rule->isAbout($low->company, $low->article, [$low->store, $high->store]) && $gap->isLessThanOrEqualTo($rule->percent));

            return [$rule === null ? Finding::ASKED : Finding::MEANT, $rule === null ? 'nobody_said_why' : $rule->reason, $low, $high, $rule?->rule];
        }

        $isUntold = count($told) < count($its);

        foreach ($its as $at => $one) {
            foreach (array_slice($its, $at + 1) as $other) {
                if ($one->price->currency !== $other->price->currency || ! self::gap(Metric::ok($one->price), Metric::ok($other->price))?->isGreaterThan(self::SAME_PRICE)) {
                    continue;
                }

                [$low, $high] = $one->price->compareTo($other->price) <= 0 ? [$one, $other] : [$other, $one];

                if ($one->net->money() !== null && $other->net->money() !== null) {
                    return [Finding::TAX, 'only_the_tax', $low, $high, null];
                }

                return $isUntold ? [Finding::UNKNOWN, 'tax_untold', $low, $high, null] : null;
            }
        }

        return null;
    }

    /** How much of a hundred the higher is above the lower. */
    private static function gap(Metric $one, Metric $other): ?BigDecimal
    {
        [$one, $other] = [$one->money(), $other->money()];

        if ($one === null || $other === null || $one->currency !== $other->currency || ! $one->isPositive() || ! $other->isPositive()) {
            return null;
        }

        [$low, $high] = $one->compareTo($other) <= 0 ? [$one, $other] : [$other, $one];

        return $high->amount->minus($low->amount)->multipliedBy(100)->dividedBy($low->amount, 4, RoundingMode::HalfUp);
    }

    /**
     * What a payment company or a marketplace takes of a hundred, beside the days before. A payment company is asked for its
     * own fees; a marketplace for what its settlements took of the orders that are in them. Where a contract says what it may take
     * in these days, that is what it is held against: a rate that rose to what was agreed is no finding, and one that stands
     * above it is one also where it always did.
     *
     * @param  list<int>|null  $stores
     * @param  list<AgreedRate>  $agreed
     */
    private function fees(MetricContext $context, ?array $stores, array $agreed): Looked
    {
        $before = $context->previousPeriod();
        $told = [];

        foreach (['now' => $context, 'was' => $before] as $when => $of) {
            $rows = FactSource::query(ToldSources::STORE_LEFT, $of)->where('f.kind', 'marketplace_fee')->whereNotNull('f.amount')->whereColumn('f.currency', 'h.currency')->when($stores !== null, static fn ($some) => $some->whereIn('f.connect_source_id', $stores))
                ->groupBy('f.legal_entity_id', 'f.connect_source_id')->selectRaw('f.legal_entity_id as company, f.connect_source_id as source, count(*) as number, sum(f.amount) * 100 / nullif(sum(h.total), 0) as rate, sum(f.amount) as fees, min(h.currency) as currency, count(distinct h.currency) as currencies')->get();
            $charges = $stores !== null ? collect() : FactSource::query(ToldSources::CHARGES, $of)->whereIn('f.state', ['captured', 'partly_captured'])->whereRaw('f.fee is not null and f.captured > 0')
                ->groupBy('f.legal_entity_id', 'f.connect_source_id')->selectRaw('f.legal_entity_id as company, f.connect_source_id as source, count(*) as number, sum(f.fee) * 100 / nullif(sum(f.captured), 0) as rate, sum(f.fee) as fees, min(f.currency) as currency, count(distinct f.currency) as currencies')->get();

            foreach ([...$rows, ...$charges] as $one) {
                $told[(int) $one->source][$when] = $one;
            }
        }

        $names = $this->names($context, array_keys($told));
        [$looked, $findings] = [0, []];

        foreach ($agreed as $rate) {
            $its = $told[$rate->source]['now'] ?? null;
            $charges = $its !== null && $rate->speaksFor($context->range->startDate(), $context->range->endDate()) ? Charged::of($context, $rate) : null;
            $taken = $charges === null ? null : $rate->tariff->against($charges);

            // Orders in another currency than the agreed one say nothing about it, and the days before are asked as without it.
            if ($taken === null || $taken->number < self::LEAST[self::FEE_ROSE] || ! $taken->on->isPositive()) {
                continue;
            }

            $looked++;
            unset($told[$rate->source]);
            $more = $taken->more();

            if ($more !== null) {
                $share = static fn (Money $of): Metric => Metric::ok($of->amount->multipliedBy(100)->dividedBy($taken->on, 2, RoundingMode::HalfUp));
                $findings[] = new Finding(self::FEE_ROSE, Finding::ASKED, Finding::TO_FINANCE, (int) $its->company, ['kind' => 'source', 'id' => null, 'key' => (string) $rate->source, 'name' => $names[$rate->source] ?? null], [$rate->source => $names[$rate->source] ?? ''], $share($taken->taken), $share($taken->agreed), $this->inOne($context, $more, (int) $its->company), $taken->number, 'above_agreed', $context->range->startDate(), $context->range->endDate());
            }
        }

        foreach ($told as $source => $its) {
            if (! isset($its['now'], $its['was']) || min((int) $its['now']->number, (int) $its['was']->number) < self::LEAST[self::FEE_ROSE]) {
                continue;
            }

            $looked++;
            [$now, $was] = [BigDecimal::of($its['now']->rate)->toScale(2, RoundingMode::HalfUp), BigDecimal::of($its['was']->rate)->toScale(2, RoundingMode::HalfUp)];

            if ($now->minus($was)->isGreaterThanOrEqualTo(self::FEE_POINTS)) {
                // So much of the fees of these days is there because of the rise.
                $worth = (int) $its['now']->currencies === 1 ? $this->inOne($context, Money::of(BigDecimal::of($its['now']->fees)->multipliedBy($now->minus($was))->dividedBy($now, 6, RoundingMode::HalfUp), $its['now']->currency), (int) $its['now']->company) : null;
                $findings[] = new Finding(self::FEE_ROSE, Finding::ASKED, Finding::TO_FINANCE, (int) $its['now']->company, ['kind' => 'source', 'id' => null, 'key' => (string) $source, 'name' => $names[$source] ?? null], [$source => $names[$source] ?? ''], Metric::ok($now), Metric::ok($was), $worth, (int) $its['now']->number, 'takes_more', $context->range->startDate(), $context->range->endDate());
            }
        }

        return new Looked(self::FEE_ROSE, $looked, self::LEAST[self::FEE_ROSE], self::heaviest($findings), $looked === 0 ? 'no_days_before' : null);
    }

    /**
     * Orders, invoices, payments and payouts that do not agree, as the matching left them open. It is counted here and judged
     * there. Where a store is chosen only what is told of that store is counted, for a payout or the bank belongs to no one store.
     *
     * @param  list<int>|null  $stores
     */
    private function records(MetricContext $context, ?array $stores): Looked
    {
        $rows = DB::table('fabric_cases')->whereIn('legal_entity_id', $context->entityIds ?: [0])->whereIn('state', ['open', 'reopened', 'explained'])->whereIn('kind', self::CASES)->where('currency', '<>', 'pcs')->when($stores !== null, static fn ($some) => $some->whereIn('connect_source_id', $stores))->whereBetween('on_day', [$context->range->startDate(), $context->range->endDate()])
            ->groupBy('legal_entity_id', 'kind', 'currency')->selectRaw('legal_entity_id as company, kind, currency, count(*) as number, sum(abs(difference)) as apart, sum(abs(expected)) as expected, sum(abs(coalesce(observed, 0))) as observed')->get();
        $looked = DB::table('fabric_tie_looks')->whereIn('legal_entity_id', $context->entityIds ?: [0])->count();
        $findings = $rows->map(fn (stdClass $one): Finding => new Finding(
            self::RECORDS_APART, Finding::ASKED, Finding::TO_FINANCE, (int) $one->company, ['kind' => 'case', 'id' => null, 'key' => $one->kind.' '.trim($one->currency), 'name' => $one->kind], [],
            Metric::ok(Money::of($one->observed, trim($one->currency))), $one->expected === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(Money::of($one->expected, trim($one->currency))), $this->inOne($context, Money::of($one->apart, trim($one->currency)), (int) $one->company),
            (int) $one->number, $one->kind, $context->range->startDate(), $context->range->endDate(),
        ))->all();

        return new Looked(self::RECORDS_APART, $looked, self::LEAST[self::RECORDS_APART], self::heaviest($findings), $looked === 0 ? 'nothing_matched_yet' : ($stores === null ? null : 'only_of_the_store'));
    }

    /**
     * What advertising cost for each customer who bought for the first time, beside what an order leaves.
     *
     * @param  callable(list<string>, list<string>, array<string, mixed>, ?MetricContext=): QueryResult  $ask
     * @param  list<int>|null  $stores
     */
    private function customers(MetricContext $context, callable $ask, ?array $stores): Looked
    {
        $least = self::LEAST[self::DEAR_CUSTOMERS];

        // What was spent on advertising is told for the company and for no one store.
        if ($stores !== null) {
            return new Looked(self::DEAR_CUSTOMERS, 0, $least, why: 'only_for_all_stores');
        }

        [$told, $known] = [self::byCompany($ask(['ad_spend', 'store_new_customers'], ['business'])), self::byCompany($ask(['store_sales_kept', 'store_orders_with_cost', ...array_values(CostsOfASale::FIGURES)], ['business'], ['cost_known' => ['known']]))];
        [$looked, $findings, $whys] = [0, [], []];

        foreach ($context->entityIds as $company) {
            $seen = self::ofNewCustomers($context, $told[$company] ?? [], $known[$company] ?? [], $company);

            if (is_string($seen)) {
                $whys[] = $seen;

                continue;
            }

            [$finding, $isOpen] = $seen;
            $looked++;
            $finding === null || $findings[] = $finding;
            $finding === null && $isOpen && $whys[] = 'costs_untold';
        }

        // Where one company was looked at, what the others lack is no reason, but a cost still to come is.
        return new Looked(self::DEAR_CUSTOMERS, $looked, $least, self::heaviest($findings), $looked === 0 ? ($whys[0] ?? 'no_advertising') : (in_array('costs_untold', $whys, true) ? 'costs_untold' : null));
    }

    /**
     * @param  array<string, Metric>  $told  what advertising cost and how many were new
     * @param  array<string, Metric>  $orders  what the orders with a known cost came to
     * @return string|array{?Finding, bool} why nothing can be said of this company, or what was found and whether a cost of it is still not told
     */
    private static function ofNewCustomers(MetricContext $context, array $told, array $orders, int $company): string|array
    {
        [$least, $spend, $left] = [self::LEAST[self::DEAR_CUSTOMERS], $told['ad_spend'] ?? null, CostsOfASale::left($orders)];
        [$new, $number] = [(int) (($told['store_new_customers'] ?? null)?->decimal() ?? 0), (int) (($orders['store_orders_with_cost'] ?? null)?->decimal() ?? 0)];

        if ($spend?->money() === null || $left->amount->money() === null || $number < $least || $new < $least) {
            return match (true) {
                $spend?->money() === null => 'no_advertising', $left->amount->money() === null || $number < $least => 'no_cost', default => 'too_few',
            };
        }

        $each = Metric::ok($spend->money()->dividedBy($new)->rounded())->asSureAs($spend, $told['store_new_customers']);
        $leaves = Metric::ok($left->amount->money()->dividedBy($number)->rounded())->asSureAs($left->amount);

        return [$each->money()->compareTo($leaves->money()) <= 0 ? null : new Finding(
            self::DEAR_CUSTOMERS, Finding::ASKED, Finding::TO_COMMERCE, $company, ['kind' => 'customers', 'id' => null, 'key' => null, 'name' => null], [], $each, $leaves,
            Metric::ok($each->money()->minus($leaves->money())->multipliedBy($new)->rounded())->asSureAs($each, $leaves), $new, 'more_than_an_order_leaves', $context->range->startDate(), $context->range->endDate(),
        ), ! $left->isWhole()];
    }

    /** @param  list<int>|null  $stores */
    private function stock(MetricContext $context, ?array $stores): Looked
    {
        [$shown, $kept] = [$this->things->how('article', 'listings'), $this->things->how('article', ToldSources::STOCK)];
        $companies = implode(',', array_map(intval(...), $context->entityIds)) ?: '0';

        if ($shown === null || $kept === null) {
            return new Looked(self::STOCK_APART, 0, self::LEAST[self::STOCK_APART], why: 'no_stock');
        }

        [$offered, $held] = [implode(' ', array_column($shown['joins'] ?? [], 'sql')), implode(' ', array_column($kept['joins'] ?? [], 'sql'))];
        $since = CarbonImmutable::now()->subDays(self::STOCK_DAYS)->toDateString();
        // How each store was last counted, and nothing of a shop: what a shop shows is what is compared.
        $last = LastCounted::sql(array_map(intval(...), $context->entityIds));
        $rows = DB::select(<<<SQL
            with newest as (
                {$last}
            ), kept as (
                select {$kept['key']} as article, sum(coalesce(f.free, f.on_hand)) as pieces, max(f.on_day) as day from fabric_stock f join newest n on n.legal_entity_id = f.legal_entity_id and n.connect_source_id = f.connect_source_id and n.place_key = f.place_key and n.on_day = f.on_day {$held}
                where f.gone_at is null and f.on_day >= date '{$since}' and f.place_kind in ('own', 'carrier', 'marketplace') and {$kept['key']} is not null group by 1
            ), shown as (
                select distinct on ({$shown['key']}, f.connect_source_id) {$shown['key']} as article, {$shown['label']} as name, f.legal_entity_id as company, f.connect_source_id as store, f.stock as pieces, f.on_day as day
                from fabric_listings f {$offered} where f.legal_entity_id in ({$companies}) and f.gone_at is null and f.state = 'live' and f.stock is not null and f.on_day >= date '{$since}' and {$shown['key']} is not null order by 1, 4, f.on_day desc
            )
            select s.*, s.day::text as day, k.pieces as kept from shown s join kept k on k.article = s.article
            SQL);
        $rows = array_values(array_filter($rows, static fn (stdClass $one): bool => $stores === null || in_array((int) $one->store, $stores, true)));
        $names = $this->names($context, array_map(static fn (stdClass $one): int => (int) $one->store, $rows));
        $findings = [];

        foreach ($rows as $one) {
            [$shows, $has] = [BigDecimal::of($one->pieces), BigDecimal::of($one->kept)];
            $over = $shows->minus($has);

            if ($over->isPositive() && $over->isGreaterThan($has->multipliedBy('0.1'))) {
                $findings[] = new Finding(
                    self::STOCK_APART, Finding::ASKED, Finding::TO_COMMERCE, (int) $one->company, ['kind' => 'product', 'id' => (int) $one->article, 'key' => null, 'name' => $one->name], [(int) $one->store => $names[(int) $one->store] ?? ''],
                    Metric::ok($shows->strippedOfTrailingZeros()), Metric::ok($has->strippedOfTrailingZeros()), null, 1, 'shows_more_than_there_is', $one->day, $one->day,
                );
            }
        }

        return new Looked(self::STOCK_APART, count($rows), self::LEAST[self::STOCK_APART], $findings, $rows === [] ? 'no_stock' : null);
    }

    /** @param  callable(QueryResult): array<int, array<string, Metric>>  $ofEach */
    private function returns(MetricContext $context, QueryResult $told, callable $ofEach): Looked
    {
        $all = $ofEach($told);
        [$looked, $findings] = [0, []];

        foreach ($told->rows as $row) {
            $usual = $all[$company = (int) $row->keys['business']]['store_article_back_rate'] ?? Metric::unavailable(Unavailable::NO_ACTIVITY);
            [$pieces, $back] = [BigDecimal::of($row->metrics['store_article_pieces']->decimal() ?? 0), BigDecimal::of($row->metrics['store_article_pieces_back']->decimal() ?? 0)];

            if ($row->keys['article'] === null || $pieces->isLessThan(self::LEAST[self::RETURNS]) || $usual->decimal() === null) {
                continue;
            }

            $looked++;

            // Twice as often as the others, and not by one or two of them.
            if ($back->isGreaterThanOrEqualTo(5) && $back->multipliedBy(100)->dividedBy($pieces, 6, RoundingMode::HalfUp)->isGreaterThanOrEqualTo(BigDecimal::of($usual->decimal())->multipliedBy(2))) {
                $findings[] = new Finding(
                    self::RETURNS, Finding::ASKED, Finding::TO_COMMERCE, $company, ['kind' => 'product', 'id' => (int) $row->keys['article'], 'key' => null, 'name' => $row->labels['article']], [],
                    $row->metrics['store_article_back_rate'], $usual, null, (int) (string) $pieces->toScale(0, RoundingMode::Down), 'comes_back_twice_as_often', $context->range->startDate(), $context->range->endDate(),
                );
            }
        }

        return new Looked(self::RETURNS, $looked, self::LEAST[self::RETURNS], $findings, $looked === 0 ? 'too_few' : null);
    }

    /**
     * Articles among those that bring most of the sales of their company whose margin is less than half of the margin of all there.
     *
     * @param  callable(QueryResult): array<int, array<string, Metric>>  $ofEach
     */
    private function littleLeft(MetricContext $context, QueryResult $told, callable $ofEach): Looked
    {
        [$limits, $looked, $findings, $by] = [AbcThresholds::default(), 0, [], []];

        foreach ($told->rows as $one) {
            if ($one->keys['article'] !== null && $one->metrics['store_article_sales']->money()?->isPositive() === true) {
                $by[(int) $one->keys['business']][] = $one;
            }
        }

        foreach ($by === [] ? [] : $ofEach($told) as $company => $totals) {
            [$all, $margin, $rows, $before] = [$totals['store_article_sales']->money(), $totals['store_article_margin'], $by[$company] ?? [], BigDecimal::zero()];

            if ($all === null || ! $all->isPositive() || $margin->decimal() === null) {
                continue;
            }

            usort($rows, static fn (ResultRow $one, ResultRow $other): int => $other->metrics['store_article_sales']->money()->compareTo($one->metrics['store_article_sales']->money()));

            foreach ($rows as $row) {
                $isMuch = $limits->classOf($before->multipliedBy(100)->dividedBy($all->amount, 6, RoundingMode::HalfUp)) === AbcClass::A;
                $before = $before->plus($row->metrics['store_article_sales']->money()->amount);
                $its = $row->metrics['store_article_margin']->decimal();

                if (! $isMuch || $its === null || BigDecimal::of($row->metrics['store_article_pieces']->decimal() ?? 0)->isLessThan(self::LEAST[self::LITTLE_LEFT])) {
                    continue;
                }

                $looked++;

                if (BigDecimal::of($its)->multipliedBy(2)->isLessThan($margin->decimal())) {
                    $findings[] = new Finding(
                        self::LITTLE_LEFT, Finding::ASKED, Finding::TO_COMMERCE, $company, ['kind' => 'product', 'id' => (int) $row->keys['article'], 'key' => null, 'name' => $row->labels['article']], [], $row->metrics['store_article_margin'], $margin,
                        $row->metrics['store_article_sales'], (int) (string) BigDecimal::of($row->metrics['store_article_pieces']->decimal())->toScale(0, RoundingMode::Down), 'sells_much_and_leaves_little', $context->range->startDate(), $context->range->endDate(),
                    );
                }
            }
        }

        return new Looked(self::LITTLE_LEFT, $looked, self::LEAST[self::LITTLE_LEFT], self::heaviest($findings), $looked === 0 ? 'no_cost' : null);
    }

    private function inOne(MetricContext $context, Money $amount, int $company): Metric
    {
        if ($amount->currency === $context->reportingCurrency) {
            return Metric::ok($amount->rounded());
        }

        [$book, $on] = [FactSource::bookOf($company), $context->range->end];

        return $this->rates->canConvert($amount->currency, $context->reportingCurrency, $on, ...$book) ? Metric::ok($this->rates->convert($amount, $context->reportingCurrency, $on, $book['companyId'], connectionId: $book['connectionId'])->rounded()) : Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
    }

    /**
     * @param  array<int|string>  $sources
     * @return array<int, string>
     */
    private function names(MetricContext $context, array $sources): array
    {
        return $sources === [] ? [] : DB::table('connect_sources')->whereIn('legal_entity_id', $context->entityIds ?: [0])->whereIn('id', array_unique($sources))->pluck('name', 'id')->all();
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<Finding>
     */
    private static function heaviest(array $findings): array
    {
        usort($findings, static fn (Finding $one, Finding $other): int => [array_search($one->verdict, Finding::VERDICTS, true)] <=> [array_search($other->verdict, Finding::VERDICTS, true)]
            ?: BigDecimal::of($other->worth?->decimal() ?? 0)->compareTo($one->worth?->decimal() ?? 0) ?: strcmp($one->key(), $other->key()));

        return $findings;
    }
}
