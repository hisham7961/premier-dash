<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Commerce\PriceRules;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Commerce\PriceAndCost;
use App\Domain\Intelligence\Commerce\PriceBoard;
use App\Domain\Intelligence\Commerce\PriceSeen;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\ReadOnce;
use App\Models\EnterprisePriceRule;
use App\Models\FabricPromotion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What each article is offered for in each store, beside its cost, its least price and what an offer leaves. It sets no price anywhere. */
final readonly class Prices implements OffersItsOwn, View
{
    use OfCommerce;

    public const string KEY = 'commerce.prices';

    /** Asked once by code: the total of it is what was given away altogether, with a code and without. */
    private const array OF_A_CODE = ['store_order_count', 'store_sales', 'store_reductions', 'store_new_customers'];

    /** A code belongs to the company whose customers used it: the same word in two companies is two codes. */
    private const array CODE_OF = ['business', 'coupon'];

    private const string UNDER = 'under';

    private const string APART = 'apart';

    private const string REDUCED = 'reduced';

    public function __construct(private PriceBoard $board, private PriceRules $rules) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('price_list.title'), self::say('price_list.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.06', 'D04.07', 'S7.1.4', 'X7.1'], ['orders', 'listings', 'promotions', 'charges', 'payouts'], [Filter::CHANNEL, Filter::STATE, Filter::SEARCH],
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('price_list.only_'.$one)], [...$reader->hasPermission(P::FINANCE_VIEW_PROFIT) ? [self::UNDER] : [], self::APART, self::REDUCED])];
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(function () use ($ask): Answer {
            $rows = $this->board->in(self::context($ask));
            $floors = $this->floors($ask);

            return Building::for($ask)
                ->add(self::say('blocks.at_a_glance'), static fn (): Figures => self::figures($rows, $floors, $ask))
                ->add(self::say('blocks.price_list'), static fn (): Table => self::table($rows, $floors, $ask))
                ->add(self::say('blocks.offers'), static fn (): ?Table => self::offers($ask))
                ->add(self::say('blocks.promotions'), static fn (): ?Table => self::promotions($ask))
                ->add(self::say('blocks.meant'), static fn (): Leads => new Leads('meant', self::say('blocks.meant'), [
                    ['key' => 'rules', 'title' => self::say('rules.title'), 'says' => self::say('rules.about'), 'link' => self::RULES],
                    ['key' => 'audit', 'title' => self::say('audit.kinds.prices_apart'), 'says' => self::say('price_list.apart'), 'link' => self::to(AuditOfSelling::KEY, null, ['state' => 'prices_apart'])],
                ]))
                ->answer(self::coverage($ask, ['orders']), method: self::say('price_list.method'));
        });
    }

    /** @return list<EnterprisePriceRule> the least prices that hold, those of one article in one store first */
    private function floors(Ask $ask): array
    {
        return array_values(array_filter($this->rules->holding($ask->companies, $ask->days->endDate()), static fn (EnterprisePriceRule $one): bool => $one->kind === EnterprisePriceRule::FLOOR));
    }

    /** @param  list<EnterprisePriceRule>  $floors */
    private static function floorOf(PriceSeen $one, array $floors): ?EnterprisePriceRule
    {
        return array_find($floors, static fn (EnterprisePriceRule $rule): bool => (int) $rule->legal_entity_id === $one->company && (int) $rule->about_article === $one->article && in_array($rule->connect_source_id === null ? null : (int) $rule->connect_source_id, [null, $one->store], true));
    }

    private static function isUnder(PriceAndCost $one): bool
    {
        return $one->margin !== null && str_starts_with($one->margin, '-');
    }

    /** @param  list<PriceAndCost>  $rows @return array<string, true> articles whose stores ask more than one price, without tax and in one currency */
    private static function apart(array $rows): array
    {
        $prices = [];

        foreach ($rows as $one) {
            if ($one->price->net->money() !== null) {
                $prices["{$one->price->company}|{$one->price->article}"][(string) $one->price->net->money()->amount] = true;
            }
        }

        return array_map(static fn (): bool => true, array_filter($prices, static fn (array $its): bool => count($its) > 1));
    }

    /** @param  list<PriceAndCost>  $rows @param  list<EnterprisePriceRule>  $floors */
    private static function figures(array $rows, array $floors, Ask $ask): Figures
    {
        $of = static fn (callable $which): Metric => self::whole(count(array_filter($rows, $which)));
        // Where a store still waits for some of its fees, how many prices leave a loss is as sure as the fees it was judged by.
        $unsure = array_find($rows, static fn (PriceAndCost $one): bool => $one->margin !== null && $one->taken !== null && $one->taken->known < $one->taken->of);
        $articles = count(array_unique(array_map(static fn (PriceAndCost $one): string => "{$one->price->company}|{$one->price->article}", $rows)));

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            new Tile('priced', self::say('tiles.priced'), self::whole($articles)), new Tile('apart', self::say('tiles.apart'), self::whole(count(self::apart($rows))), says: self::say('tiles.apart_how')),
            ...self::seesProfit($ask) ? [
                new Tile('under', self::say('tiles.under'), $unsure === null ? $of(self::isUnder(...)) : $unsure->taken->under($of(self::isUnder(...))), isMoreBetter: false, says: self::say('tiles.under_how')), new Tile('without_cost', self::say('tiles.without_cost'), $of(static fn (PriceAndCost $one): bool => $one->cost === null), isMoreBetter: false),
            ] : [],
            self::tile('store_reductions', self::ask($ask, self::OF_A_CODE, ['dimensions' => self::CODE_OF, 'totals' => true]), says: self::say('tiles.store_reductions_how')),
            new Tile('reduced', self::say('tiles.reduced'), $of(static fn (PriceAndCost $one): bool => self::isReduced($one->price))), new Tile('floors', self::say('tiles.floors'), self::whole(count($floors)), link: self::RULES),
        ]);
    }

    private static function isReduced(PriceSeen $one): bool
    {
        return $one->before !== null && $one->before->amount->isGreaterThan($one->price->amount);
    }

    /** @param  list<PriceAndCost>  $rows @param  list<EnterprisePriceRule>  $floors */
    private static function table(array $rows, array $floors, Ask $ask): Table
    {
        [$sees, $stores, $only, $search, $apart] = [self::seesProfit($ask), self::stores($ask), $ask->only(Filter::STATE), $ask->only(Filter::SEARCH), self::apart($rows)];
        $rows = array_values(array_filter($rows, static fn (PriceAndCost $one): bool => ($stores === null || in_array($one->price->store, $stores, true)) && ($search === null || mb_stripos((string) $one->price->name, (string) $search) !== false) && match ($only) {
            self::UNDER => $sees && self::isUnder($one), self::APART => isset($apart["{$one->price->company}|{$one->price->article}"]), self::REDUCED => self::isReduced($one->price), default => true,
        }));

        return new Table('price_list', self::say('blocks.price_list'), [
            new Column('article', self::say('columns.article'), Column::WORDS, true), new Column('store', self::say('columns.store'), Column::WORDS, true), new Column('price', self::say('columns.price'), Column::FIGURE, true), new Column('tax', self::say('columns.tax')), new Column('net', self::say('columns.net'), Column::FIGURE),
            ...$sees ? [new Column('cost', self::say('columns.goods_cost'), Column::FIGURE), new Column('fees', self::say('columns.fees'), Column::FIGURE), new Column('even', self::say('columns.break_even'), Column::FIGURE), new Column('margin', self::say('columns.margin_after_fees'), Column::FIGURE)] : [],
            new Column('floor', self::say('columns.floor'), Column::FIGURE), new Column('seen', self::say('columns.seen_as')),
        ], array_map(static function (PriceAndCost $one) use ($floors, $sees): array {
            [$price, $floor] = [$one->price, self::floorOf($one->price, $floors)];
            $none = Metric::unavailable(Unavailable::NO_COST_BASIS);
            $sure = static fn (Metric $figure): Metric => $one->taken === null ? $figure : $one->taken->under($figure);

            return ['key' => "price-{$price->article}-{$price->store}", 'link' => self::toArticle($price->article, $price->company), 'tone' => $sees && self::isUnder($one) ? 'act' : null, 'cells' => array_filter([
                'article' => (string) $price->name, 'store' => $price->storeName, 'price' => Metric::ok($price->price), 'net' => $price->net, 'tax' => self::say('price_list.tax_'.($price->isTaxInside === null ? 'untold' : ($price->taxPercent === '0' ? 'none' : ($price->isTaxInside ? 'inside' : 'beside')))),
                'floor' => $floor === null ? null : self::money($floor->amount, $floor->currency), 'seen' => self::say('price_list.seen_'.$price->seenAs, ['day' => $price->on]),
                ...$sees ? ['cost' => $one->cost === null ? $none : Metric::ok($one->cost), 'fees' => $one->fees === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : $sure(self::percent(self::number($one->fees))), 'even' => $one->breakEven === null ? $none : $sure(Metric::ok($one->breakEven)), 'margin' => $one->margin === null ? $none : $sure(self::percent(self::number($one->margin)))] : [],
            ], static fn (mixed $cell): bool => $cell !== null)];
        }, array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($rows) / $ask->size)), count($rows), says: self::say($sees ? 'price_list.how' : 'price_list.how_without_costs'));
    }

    /** The codes customers used: what they gave away and what the orders with them left. */
    private static function offers(Ask $ask): ?Table
    {
        $sees = self::seesProfit($ask);
        $rows = array_filter(self::by($ask, self::CODE_OF, self::OF_A_CODE, ['totals' => true]), static fn (ResultRow $one): bool => (string) $one->keys['coupon'] !== '');

        if ($rows === []) {
            return null;
        }

        $left = $sees ? self::left($ask, self::CODE_OF) : [];

        return new Table('offers', self::say('blocks.offers'), [
            new Column('code', self::say('columns.code'), Column::WORDS, true), ...$ask->isAboutOne() ? [] : [new Column('company', self::say('columns.company'), Column::WORDS, true)], new Column('orders', self::say('tiles.store_order_count'), Column::FIGURE, true), new Column('sales', self::say('tiles.store_sales'), Column::FIGURE), new Column('given', self::say('columns.given_away'), Column::FIGURE, true), new Column('new', self::say('tiles.store_new_customers'), Column::FIGURE),
            ...$sees ? [new Column('left', self::say('columns.left'), Column::FIGURE, true), new Column('share', self::say('columns.left_share'), Column::FIGURE)] : [],
        ], array_map(static fn (int|string $code, ResultRow $one): array => ['key' => 'code-'.md5((string) $code), 'link' => null, 'tone' => null, 'cells' => [
            'code' => (string) $one->keys['coupon'], ...$ask->isAboutOne() ? [] : ['company' => (string) $one->labels['business']], 'orders' => $one->metrics['store_order_count'], 'sales' => $one->metrics['store_sales'], 'given' => $one->metrics['store_reductions'], 'new' => $one->metrics['store_new_customers'],
            ...$sees ? ['left' => isset($left[$code]) ? self::amountOf($left[$code]) : Metric::unavailable(Unavailable::NO_COST_BASIS), 'share' => isset($left[$code]) ? self::shareOf($left[$code]) : Metric::unavailable(Unavailable::NO_COST_BASIS)] : [],
        ]], array_keys($rows), $rows), all: count($rows), says: self::say('price_list.offers_how'));
    }

    /** What the stores say they had on offer in these days, also what needs no code: of a bundle or a gift no order says that it was used. */
    private static function promotions(Ask $ask): ?Table
    {
        [$most, $stores] = [50, self::stores($ask)];
        $running = Read::of('promotions', $ask->companies)->where(static fn (Builder $its): Builder => $its->whereNull('ends_at')->orWhere('ends_at', '>=', $ask->days->start->utc()))->where(static fn (Builder $its): Builder => $its->whereNull('starts_at')->orWhere('starts_at', '<=', $ask->days->end->utc()))
            ->when($stores !== null, static fn (Builder $its): Builder => $its->whereIn('connect_source_id', $stores));
        $rows = (clone $running)->with('connectSource:id,name')->orderByDesc('on_day')->orderByDesc('id')->limit($most)->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $all = $rows->count() < $most ? $rows->count() : $running->count();
        // An offer is one of its own store: the same code of another store or company is another offer.
        $with = array_change_key_case(self::by($ask, ['source', 'coupon'], ['store_order_count']), CASE_LOWER);

        return new Table('promotions', self::say('blocks.promotions'), [
            new Column('offer', self::say('columns.offer'), Column::WORDS, true), new Column('kind', self::say('columns.kind'), Column::WORDS, true), new Column('worth', self::say('columns.gives'), Column::FIGURE, true), new Column('store', self::say('columns.store')), new Column('pays', self::say('columns.pays')), new Column('orders', self::say('columns.orders_with_code'), Column::FIGURE),
        ], $rows->map(static fn (FabricPromotion $one): array => ['key' => 'offer-'.$one->id, 'link' => null, 'tone' => null, 'cells' => array_filter([
            'offer' => (string) ($one->name ?? $one->code ?? '') ?: self::say('not_told'), 'kind' => WordOf::of('promotions', 'kind', $one->kind), 'store' => (string) $one->connectSource?->name,
            'worth' => match (true) {
                $one->value === null => null, $one->kind === 'percent' => self::percent(self::number($one->value)), $one->currency !== null => self::money($one->value, $one->currency), default => null,
            },
            'pays' => self::say('price_list.paid_by_'.match ($one->is_platform_paid) {
                true => 'platform', false => 'company', null => 'untold'
            }),
            'orders' => $one->code === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : ($with[$one->connect_source_id.'|'.mb_strtolower($one->code)]->metrics['store_order_count'] ?? self::whole(0)),
        ], static fn (mixed $cell): bool => $cell !== null)])->all(), all: $all, says: self::say('price_list.promotions_how'));
    }
}
