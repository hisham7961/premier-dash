<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Articles;
use App\Domain\Enterprise\Supply\Consignment;
use App\Domain\Enterprise\Supply\Consignments;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Supply\Terms;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Proportion;
use App\Domain\Intelligence\Supply\WayCost;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/** What goods cost once they stand in the store: by consignment, by bill and by article, and what the books hold of it already. */
final readonly class Landed implements View
{
    use OfSupply;

    public const KEY = 'supply.landed';

    /** Consignments whose earlier states are looked through. */
    private const LOOKED_BACK = 40;

    public function __construct(private Consignments $consignments, private SupplyCoverage $coverage, private Rates $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('landed.title'), self::say('landed.about'), [P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW_VALUATION], ['D06.05', 'S9.1.1', 'X9.1'], ['freights', 'odoo:stock'], [Filter::SOURCE, Filter::SEARCH]);
    }

    public function answer(Ask $ask): Answer
    {
        $coverage = $this->coverage->of($ask->companies, ['freights']);

        if (! SupplyCoverage::tellsAny($ask->companies, 'freights')) {
            return self::nothingYet($ask, 'freights', $coverage);
        }

        $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);
        $all = $this->consignments->of($ask->companies, $ask->currency, self::booked($ask));
        $some = $this->consignments->once($all, $ask->currency);
        $some = array_map(fn (Consignment $one, int $at): Consignment => $at < self::LOOKED_BACK ? $this->consignments->withItsPast($one) : $one, $some, array_keys($some));

        return Building::for($ask)
            ->block('look', self::say('landed.look'), static fn (): ?Sentences => self::look($some, count(array_filter($some, static fn (Consignment $one): bool => $one->with !== []))))
            ->block('whole', self::say('landed.whole'), static fn (): ?Figures => $some === [] ? null : self::whole($some, $currency))
            ->block('steps', self::say('landed.steps'), static fn (): ?Steps => self::steps($some))
            ->block('articles', self::say('landed.articles'), static fn (): ?Table => self::articles($ask, $some))
            ->block('consignments', self::say('landed.consignments'), static fn (): ?Table => self::table($ask, $some))
            ->answer($coverage, count($all) === Consignments::MOST ? [self::say('landed.too_many', ['n' => Consignments::MOST])] : [], self::say('landed.method'));
    }

    /** Booked or received in these days, or named by the search. A whole number of a consignment names that one alone. */
    private static function booked(Ask $ask): Closure
    {
        return static function (object $rows) use ($ask): void {
            $search = $ask->only(Filter::SEARCH);
            $source = $ask->only(Filter::SOURCE);
            $rows->when($source !== null, static fn (object $some): object => $some->where('f.connect_source_id', (int) $source));

            if ($search === null) {
                $rows->where(static fn (object $any): object => $any->whereBetween('f.on_day', [$ask->days->startDate(), $ask->days->endDate()])->orWhereBetween('f.received_on', [$ask->days->startDate(), $ask->days->endDate()]));

                return;
            }

            if (DB::table('fabric_freights')->whereIn('legal_entity_id', $ask->companies)->where('key', $search)->exists()) {
                $rows->where('f.key', $search);

                return;
            }

            $like = '%'.addcslashes((string) $search, '\\%_').'%';
            $rows->where(static fn (object $any): object => $any->where('f.key', 'ilike', $like)->orWhereExists(static fn (object $line): object => $line->from('fabric_freight_lines as n')->whereColumn('n.legal_entity_id', 'f.legal_entity_id')->whereColumn('n.parent_id', 'f.id')
                ->where(static fn (object $either): object => $either->where('n.sku', 'ilike', $like)->orWhere('n.purchase_number', 'ilike', $like))));
        };
    }

    /** @param  list<Consignment>  $some */
    private static function whole(array $some, string $currency): Figures
    {
        $in = count(array_unique(array_map(static fn (Consignment $one): string => $one->currency, $some))) === 1 ? $some[0]->currency : $currency;
        $sum = static fn (string $what): Metric => self::sum(array_map(static fn (Consignment $one): Metric => $one->cost->{$what}, $some), $in);
        [$goods, $added, $landed] = [$sum('goods'), $sum('added'), $sum('landed')];

        return new Figures('whole', self::say('landed.whole'), [
            new Tile('landed', self::say('landed.landed'), $landed, says: self::say('landed.of', ['n' => count($some)])), new Tile('goods', self::say('landed.goods'), $goods), new Tile('added', self::say('landed.added'), $added),
            new Tile('share', self::say('landed.share'), Unit::on(Consignments::share($some, $in), Unit::PERCENT), isMoreBetter: false, says: self::say('landed.share_how')),
            new Tile('outside', self::say('landed.outside'), $sum('outsideTheBooks'), says: self::say('landed.outside_how')), new Tile('back', self::say('landed.back'), $sum('comesBack'), says: self::say('landed.back_how')),
        ]);
    }

    /** @param  list<Consignment>  $some */
    private static function steps(array $some): ?Steps
    {
        $currencies = array_unique(array_map(static fn (Consignment $one): string => $one->currency, $some));
        $some = array_values(array_filter($some, static fn (Consignment $one): bool => $one->cost->landed->isAvailable()));

        if ($some === [] || count($currencies) !== 1) {
            return null;
        }

        [$goods, $landed, $by] = [self::sum(array_map(static fn (Consignment $one): Metric => $one->cost->goods, $some), $some[0]->currency), self::sum(array_map(static fn (Consignment $one): Metric => $one->cost->landed, $some), $some[0]->currency), []];

        foreach ($some as $one) {
            foreach ($one->costs as $key => $cost) {
                $amount = $one->cost->bills[$key] ?? null;
                $by[$cost['kind']] = $amount === null ? $by[$cost['kind']] ?? null : (isset($by[$cost['kind']]) ? $by[$cost['kind']]->plus($amount) : $amount);
            }
        }

        $by = array_filter($by);
        $of = BigDecimal::of($goods->money()?->toDecimalString() ?? '0');

        return new Steps('steps', self::say('landed.steps'), self::say('landed.goods'), $goods, array_map(static fn (string $kind): array => [
            'key' => $kind, 'title' => self::say('costs.'.$kind), 'value' => Metric::ok($by[$kind]), 'share' => $of->isPositive() ? (string) BigDecimal::of($by[$kind]->toDecimalString())->multipliedBy(100)->dividedBy($of, 1, RoundingMode::HalfUp) : null, 'link' => null,
        ], array_keys($by)), self::say('landed.landed'), $landed, self::say('landed.steps_how'));
    }

    /**
     * An article over all its consignments: the middle is what all of them cost together over all the pieces, and never
     * the middle of their prices.
     *
     * @param  list<Consignment>  $some
     */
    private static function articles(Ask $ask, array $some): ?Table
    {
        $by = [];

        foreach ($some as $one) {
            foreach ($one->lines as $key => $line) {
                $its = Articles::bySku([$one->company], $one->source, $line['sku']);
                $by[$its['at'].'|'.$one->currency][] = ['its' => $its, 'pieces' => BigDecimal::of((string) $line['quantity']), 'cost' => $one->cost->lines[$key], 'goods' => $one->cost->values[$key] ?? null, 'day' => (string) $one->told['booked_on'], 'currency' => $one->currency, 'company' => $one->company];
            }
        }

        $books = self::inTheBooks(array_values(array_unique(array_filter(array_map(static fn (array $these): ?int => $these[0]['its']['book'], $by)))));
        $rows = [];

        foreach ($by as $key => $these) {
            usort($these, static fn (array $one, array $other): int => $other['day'] <=> $one['day']);
            $pieces = array_reduce($these, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one['pieces']), BigDecimal::zero());
            $landed = self::sum(array_map(static fn (array $one): Metric => $one['cost']['landed'], $these), $these[0]['currency']);
            $goods = self::sum(array_map(static fn (array $one): Metric => $one['goods'] === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok($one['goods']), $these), $these[0]['currency']);
            $each = self::each($landed, $pieces);
            $book = $books[$these[0]['its']['book'] ?? 0] ?? null;
            $arrived = array_find(array_map(static fn (array $one): ?Metric => $one['cost']['each_arrived'], $these), static fn (?Metric $one): bool => $one !== null);
            $rows[] = self::row('article-'.md5((string) $key), [
                'name' => self::told($these[0]['its']['name']), 'landed_each' => $each, 'goods_each' => self::each($goods, $pieces), 'pieces' => self::pieces($pieces), 'each_arrived' => $arrived,
                'before_each' => count($these) < 2 ? null : $these[1]['cost']['each'], 'last_each' => $these[0]['cost']['each'], 'in_books' => $book === null ? null : Metric::ok($book), 'consignments' => Metric::ok(count($these)),
            ], $these[0]['its']['thing'] === null || ! $ask->has(P::ENTERPRISE_VIEW_COMMERCE) ? null : '/enterprise/commerce?'.http_build_query(['view' => 'commerce.product_360', 'product' => $these[0]['its']['thing']]));
        }

        usort($rows, static fn (array $one, array $other): int => BigDecimal::of($other['cells']['pieces']->decimal() ?? '0')->compareTo(BigDecimal::of($one['cells']['pieces']->decimal() ?? '0')));

        return $rows === [] ? null : self::paged($ask, 'articles', self::say('landed.articles'), self::columns(['name' => Column::WORDS.'!', 'landed_each' => Column::FIGURE.'!', 'goods_each' => Column::FIGURE, 'last_each' => Column::FIGURE, 'before_each' => Column::FIGURE,
            'each_arrived' => Column::FIGURE, 'in_books' => Column::FIGURE, 'pieces' => Column::FIGURE, 'consignments' => Column::FIGURE]), $rows, self::say('landed.articles_how'));
    }

    private static function each(Metric $all, BigDecimal $pieces): Metric
    {
        return $all->money() === null || ! $pieces->isPositive() ? $all : Metric::ok($all->money()->dividedBy($pieces))->asSureAs($all);
    }

    /** @param  list<int>  $books  @return array<int, Money> what one piece is worth in the books */
    private static function inTheBooks(array $books): array
    {
        return DB::table('products')->whereIn('id', $books)->where('standard_price', '>', 0)->whereNotNull('currency_code')->get(['id', 'standard_price', 'currency_code'])
            ->mapWithKeys(static fn (object $one): array => [(int) $one->id => Money::fromDatabase($one->standard_price, trim($one->currency_code))])->all();
    }

    /** @param  list<Consignment>  $some */
    private static function table(Ask $ask, array $some): ?Table
    {
        return $some === [] ? null : self::paged($ask, 'consignments', self::say('landed.consignments'), self::columns([
            'name' => Column::WORDS.'!', 'landed' => Column::FIGURE.'!', 'goods' => Column::FIGURE, 'added' => Column::FIGURE, 'share' => Column::FIGURE, 'state' => Column::STATE, 'day' => Column::DAY, 'source' => Column::WORDS,
        ]), array_map(static fn (Consignment $one): array => self::row('consignment-'.$one->source.'-'.md5($one->key), [
            'name' => self::told($one->key), 'landed' => $one->cost->landed, 'goods' => $one->cost->goods, 'added' => $one->cost->added, 'share' => Unit::on(Proportion::of($one->cost->added, $one->cost->goods), Unit::PERCENT),
            'state' => Column::state(self::say('stages.'.$one->stage())), 'day' => (string) $one->told['booked_on'], 'source' => self::told($one->sourceName),
        ], self::way('landed', ['search' => $one->key, 'source' => $one->source])), $some));
    }

    /** @param  list<Consignment>  $some */
    private static function look(array $some, int $twins): ?Sentences
    {
        $these = [];

        foreach ($some as $one) {
            $link = self::way('landed', ['search' => $one->key, 'source' => $one->source]);
            $with = ['name' => $one->key];

            if ($one->moved !== null) {
                $these[] = self::sentence(self::say('landed.moved', [...$with, 'was' => self::amount($one->moved['was']), 'is' => self::amount($one->moved['is']), 'day' => BusinessTime::dayOf(CarbonImmutable::parse($one->moved['since']))]), Block::WATCH, $link);
            }

            if ($one->cost->open !== []) {
                $these[] = self::sentence(self::say('landed.open', [...$with, 'what' => self::kinds($one->cost->open)]), Block::WATCH, $link);
            }

            if ($one->twice !== []) {
                $these[] = self::sentence(self::say('landed.told_twice', [...$with, 'what' => self::named($one->twice), 'source' => $one->sourceName, 'other' => implode(', ', array_map(static fn (Consignment $its): string => $its->sourceName, $one->with))]), Block::WATCH, $link);
            }

            if ($one->cost->undivided !== []) {
                $these[] = self::sentence(self::say('landed.undivided', [...$with, 'what' => self::kinds(array_column($one->cost->undivided, 'cost'))]), Block::WATCH, '/enterprise/supply/rules');
            }

            $twice = array_values(array_intersect(Terms::ofTheSeller($one->told['incoterm']), array_column($one->costs, 'kind')));

            if ($twice !== []) {
                $these[] = self::sentence(self::say('landed.of_the_seller', [...$with, 'term' => strtoupper((string) $one->told['incoterm']), 'what' => self::named($twice)]), Block::WATCH, $link);
            }

            $short = array_reduce($one->lines, static fn (BigDecimal $sum, array $line): BigDecimal => $line['received'] === null ? $sum : $sum->plus(BigDecimal::max('0', BigDecimal::of((string) $line['quantity'])->minus((string) $line['received']))), BigDecimal::zero());

            if ($short->isPositive()) {
                $these[] = self::sentence(self::say($one->told['state'] === 'received' ? 'landed.short' : 'landed.still_to_come', [...$with, 'n' => self::plain($short)]), $one->told['state'] === 'received' ? Block::ACT : null, $link);
            }
        }

        $partly = count(array_filter($some, static fn (Consignment $one): bool => ! $one->cost->goods->isAvailable()));

        if ($partly > 0) {
            $these[] = self::sentence(self::say('landed.no_goods', ['n' => $partly]), Block::UNKNOWN);
        }

        if ($twins > 0) {
            $these[] = self::sentence(self::say('landed.twins', ['n' => $twins]));
        }

        return self::sentences('look', self::say('landed.look'), array_slice($these, 0, 12), count($these) > 12 ? self::say('more_of_them', ['n' => count($these) - 12]) : null);
    }

    /** @param  list<WayCost>  $costs  @return array{en: string, ar: string} */
    private static function kinds(array $costs): array
    {
        return self::named(array_values(array_unique(array_map(static fn (WayCost $one): string => $one->kind, $costs))));
    }

    /** @param  list<string>  $kinds  @return array{en: string, ar: string} */
    private static function named(array $kinds): array
    {
        $in = static fn (string $locale, string $and): string => implode($and, array_map(static fn (string $one): string => (string) __('enterprise_supply.costs.'.$one, [], $locale), $kinds));

        return ['en' => mb_strtolower($in('en', ', ')), 'ar' => $in('ar', '، ')];
    }
}
