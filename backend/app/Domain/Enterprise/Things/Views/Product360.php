<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Things\Saying;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Identity\Keys;
use App\Models\FabricEntity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use stdClass;

/** One article over all its channels: what each says of it, what each sold of it, where it lies, and what does not agree. */
final readonly class Product360 implements View
{
    use OfOneThing;

    public const KEY = 'commerce.product_360';

    public function __construct(private Saying $saying) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'commerce', self::say('product_360.title'), self::say('product_360.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D02.11'], ['listings', 'orders', 'stock', 'odoo:products'],
            [Filter::PRODUCT, Filter::SEARCH], sorts: [['key' => 'name', 'title' => self::say('columns.product')]], takesSeveral: false);
    }

    public function answer(Ask $ask): Answer
    {
        $thing = self::thing($ask, Filter::PRODUCT);

        if ($thing === null) {
            return Building::for($ask)->block('things', self::say('choose.product'), static fn (): Table => self::choose($ask, 'product', Filter::PRODUCT, self::KEY))->answer(self::coverage($ask, 'listings', null, ['store', 'marketplace']));
        }

        $links = self::links($thing);
        $said = $this->saying->of('product', $links);

        return Building::for($ask)
            ->add(self::say('blocks.says'), static fn (): Table => self::beside($ask, 'product', $links, $said, ['name' => Column::WORDS, 'sku' => Column::WORDS, 'barcode' => Column::WORDS, 'price' => Column::FIGURE, 'state' => Column::WORDS]))
            ->add(self::say('blocks.differs'), static fn () => self::differs($ask, 'product', $links, $said, ['sku', 'barcode', 'price']))
            ->add(self::say('blocks.sold'), static fn (): Table => self::sold($ask, $thing, $links))
            ->add(self::say('blocks.lies'), static fn (): Table => self::lies($thing, $links), P::ENTERPRISE_VIEW_SUPPLY)
            ->add(self::say('blocks.linked'), static fn (): Table => self::linked($ask, $links))
            ->add(self::say('blocks.ways'), static fn () => self::ways($ask, $thing))
            ->answer(self::coverage($ask, 'listings', $links, []), self::missing('product', $thing, $links), self::say('product_360.method', ['name' => (string) $thing->name]));
    }

    /**
     * What each source sold of it in these days, in its own currency and added to nothing.
     *
     * @param  list<stdClass>  $links
     */
    private static function sold(Ask $ask, FabricEntity $thing, array $links): Table
    {
        $key = Keys::sql('product', 'order_lines', 'f');
        $names = array_column($links, null, 'connect_source_id');
        $rows = DB::select(<<<SQL
            select f.connect_source_id as source, o.currency, count(distinct o.id) as orders, sum(f.quantity) as quantity, sum(f.total) as amount, count(*) filter (where f.total is null) as untold, sum(f.returned_quantity) as back
            from fabric_entity_links l join fabric_order_lines f on f.connect_source_id = l.connect_source_id and {$key} = l.key join fabric_orders o on o.id = f.parent_id
            where l.fabric_entity_id = ? and l.state = 'linked' and l.valid_to is null and f.legal_entity_id = ? and o.on_day between ? and ? and o.gone_at is null and (o.is_test is not true) and o.state not in ('cancelled', 'failed')
            group by 1, 2 order by 1, 2
            SQL, [$thing->id, $thing->legal_entity_id, $ask->days->start->toDateString(), $ask->days->end->toDateString()]);

        return new Table('sold', self::say('blocks.sold'), [
            new Column('origin', self::say('columns.origin'), Column::WORDS, true), new Column('orders', self::say('columns.orders'), Column::FIGURE), new Column('quantity', self::say('columns.quantity'), Column::FIGURE),
            new Column('amount', self::say('columns.ordered'), Column::FIGURE), new Column('back', self::say('columns.back'), Column::FIGURE),
        ], array_map(static fn (stdClass $one): array => ['key' => 'sold-'.$one->source.'-'.trim($one->currency), 'link' => null, 'tone' => null, 'cells' => [
            'origin' => self::originOf($names[$one->source]), 'orders' => Metric::ok((int) $one->orders), 'quantity' => Metric::ok(BigDecimal::of($one->quantity)->strippedOfTrailingZeros()),
            // A line without its amount makes the whole one that is not known.
            'amount' => self::money((int) $one->untold === 0 ? $one->amount : null, $one->currency), 'back' => $one->back === null ? self::money(null, null) : Metric::ok(BigDecimal::of($one->back)->strippedOfTrailingZeros()),
        ]], $rows), all: count($rows), says: self::say('blocks.sold_how'));
    }

    /**
     * Where it lies, as each place was last counted.
     *
     * @param  list<stdClass>  $links
     */
    private static function lies(FabricEntity $thing, array $links): Table
    {
        $key = Keys::sql('product', 'stock', 'f');
        $names = array_column($links, null, 'connect_source_id');
        $rows = DB::select(<<<SQL
            select f.id, f.connect_source_id as source, coalesce(f.place_name, f.place_key) as place, f.on_day::text as day, f.on_hand, f.free, f.lot, f.expires_on::text as ends, f.unit
            from fabric_entity_links l join fabric_stock f on f.connect_source_id = l.connect_source_id and {$key} = l.key
            where l.fabric_entity_id = ? and l.state = 'linked' and l.valid_to is null and f.legal_entity_id = ? and f.gone_at is null
                and f.on_day = (select max(n.on_day) from fabric_stock n where n.connect_source_id = f.connect_source_id and n.place_key = f.place_key and n.gone_at is null)
            order by place, f.expires_on nulls last, f.id limit 50
            SQL, [$thing->id, $thing->legal_entity_id]);
        $number = static fn (?string $one): Metric => $one === null ? self::money(null, null) : Metric::ok(BigDecimal::of($one)->strippedOfTrailingZeros());

        return new Table('lies', self::say('blocks.lies'), [
            new Column('place', self::say('columns.place'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('on_hand', self::say('columns.on_hand'), Column::FIGURE), new Column('free', self::say('columns.free'), Column::FIGURE),
            new Column('lot', self::say('columns.lot')), new Column('ends', self::say('columns.ends'), Column::DAY), new Column('day', self::say('columns.counted'), Column::DAY),
        ], array_map(static fn (stdClass $one): array => ['key' => 'lies-'.$one->id, 'link' => null, 'tone' => null, 'cells' => array_filter([
            'place' => $one->place, 'origin' => self::originOf($names[$one->source]), 'on_hand' => $number($one->on_hand), 'free' => $number($one->free), 'lot' => $one->lot, 'ends' => $one->ends, 'day' => $one->day,
        ], static fn (mixed $cell): bool => $cell !== null)], $rows), all: count($rows));
    }
}
