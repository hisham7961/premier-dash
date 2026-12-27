<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Commerce\Views\OrdersLeft;
use App\Domain\Enterprise\Things\Saying;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Timeline;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Strategy\Said;
use App\Models\FabricEntity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * One order as the store, the marketplace, the payer, the carrier and Odoo tell of it, beside each other.
 *
 * A payment and a parcel are shown with it where they carry a number that only one order of the company has. Where two
 * stores have the same number, that is said and neither is shown.
 */
final readonly class Order360 implements View
{
    use OfOneThing;

    public const KEY = 'commerce.order_360';

    public function __construct(private Saying $saying) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'commerce', self::say('order_360.title'), self::say('order_360.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D02.11'], ['orders', 'charges', 'parcels', 'odoo:sales'],
            [Filter::ORDER, Filter::SEARCH], isOfDays: false, takesSeveral: false);
    }

    public function answer(Ask $ask): Answer
    {
        $thing = self::thing($ask, Filter::ORDER);

        if ($thing === null) {
            return Building::for($ask)->block('things', self::say('choose.order'), static fn (): Table => self::choose($ask, 'order', Filter::ORDER, self::KEY))->answer(self::coverage($ask, 'orders', null, ['store', 'marketplace']));
        }

        $links = self::links($thing);
        $said = $this->saying->of('order', $links);
        $orders = DB::select(<<<'SQL'
            select o.* from fabric_entity_links l join fabric_orders o on o.connect_source_id = l.connect_source_id and o.key = l.key where l.fabric_entity_id = ? and l.legal_entity_id = ? and l.state = 'linked' and l.valid_to is null order by o.id
            SQL, [$thing->id, $thing->legal_entity_id]);
        [$numbers, $isShared] = self::numbers($thing, $orders);

        return Building::for($ask)
            ->add(self::say('blocks.says'), static fn (): Table => self::beside($ask, 'order', $links, $said, ['number' => Column::WORDS, 'state' => Column::WORDS, 'payment_state' => Column::WORDS, 'total' => Column::FIGURE, 'channel' => Column::WORDS, 'placed_at' => Column::MOMENT]))
            ->add(self::say('blocks.differs'), static fn () => self::differs($ask, 'order', $links, $said, ['total']))
            ->add(self::say('blocks.lines'), static fn (): Table => self::lines($thing, $orders, $links))
            ->add(self::say('blocks.paid'), static fn (): Table => self::paid($ask, $thing, $numbers), P::ENTERPRISE_VIEW_TREASURY)
            ->add(Said::of('enterprise_commerce.blocks.from_sale_to_left'), static fn (): ?Steps => OrdersLeft::ofOne($ask, $orders), P::FINANCE_VIEW_PROFIT)
            ->add(self::say('blocks.happened'), static fn (): Timeline => self::happened($thing, $orders, $links, $numbers))
            ->add(self::say('blocks.linked'), static fn (): Table => self::linked($ask, $links))
            ->add(self::say('blocks.ways'), static fn () => self::ways($ask, $thing))
            ->answer(self::coverage($ask, 'orders', $links, []), [...self::missing('order', $thing, $links), ...$isShared ? [self::say('missing.number_shared')] : []], self::say('order_360.method'));
    }

    /**
     * The numbers a payment or a parcel may name it by, only those no other order of the company goes by.
     *
     * @param  list<stdClass>  $orders
     * @return array{list<string>, bool} and whether one was left out because of that
     */
    private static function numbers(FabricEntity $thing, array $orders): array
    {
        $all = array_values(array_unique(array_filter(array_merge(...array_map(static fn (stdClass $one): array => [$one->key, $one->number], $orders)))));

        if ($all === []) {
            return [[], false];
        }

        $these = array_map(static fn (stdClass $one): int => (int) $one->id, $orders);
        $shared = DB::table('fabric_orders')->where('legal_entity_id', $thing->legal_entity_id)->whereNotIn('id', $these)->where(static fn ($any) => $any->whereIn('number', $all)->orWhereIn('key', $all))->get(['key', 'number'])
            ->flatMap(static fn (stdClass $one): array => [$one->key, $one->number])->all();
        $own = array_values(array_diff($all, $shared));

        return [$own, count($own) < count($all)];
    }

    /**
     * @param  list<stdClass>  $orders
     * @param  list<stdClass>  $links
     */
    private static function lines(FabricEntity $thing, array $orders, array $links): Table
    {
        $names = array_column($links, null, 'connect_source_id');
        $key = Keys::sql('product', 'order_lines', 'f');
        $rows = DB::select(<<<SQL
            select f.*, o.currency, p.fabric_entity_id as product from fabric_order_lines f join fabric_orders o on o.id = f.parent_id
            left join fabric_entity_links p on p.legal_entity_id = f.legal_entity_id and p.kind = 'product' and p.origin = 'source:' || f.connect_source_id and p.key = {$key} and p.state = 'linked' and p.valid_to is null
            where f.parent_id = any(?::bigint[]) order by f.parent_id, f.id limit 200
            SQL, ['{'.implode(',', array_map(static fn (stdClass $one): int => (int) $one->id, $orders)).'}']);

        return new Table('lines', self::say('blocks.lines'), [
            new Column('name', self::say('columns.product'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('sku', self::say('fields.sku')), new Column('quantity', self::say('columns.quantity'), Column::FIGURE), new Column('total', self::say('fields.total'), Column::FIGURE),
        ], array_map(static fn (stdClass $one): array => ['key' => 'line-'.$one->id, 'tone' => null, 'link' => $one->product === null ? null : self::address(Product360::KEY, Filter::PRODUCT, (int) $one->product, (int) $thing->legal_entity_id), 'cells' => array_filter([
            'name' => $one->name ?? $one->sku ?? self::say('not_told'), 'origin' => self::originOf($names[$one->connect_source_id]), 'sku' => $one->sku, 'quantity' => Metric::ok(BigDecimal::of($one->quantity)->strippedOfTrailingZeros()), 'total' => self::money($one->total, $one->currency),
        ], static fn (mixed $cell): bool => $cell !== null)], $rows), all: count($rows));
    }

    /** @param  list<string>  $numbers */
    private static function paid(Ask $ask, FabricEntity $thing, array $numbers): Table
    {
        $rows = $numbers === [] ? [] : DB::table('fabric_charges as c')->join('connect_sources as s', 's.id', '=', 'c.connect_source_id')->where('c.legal_entity_id', $thing->legal_entity_id)->whereNull('c.gone_at')->whereRaw('(c.is_test is not true)')
            ->where(static fn ($any) => $any->whereIn('c.order_key', $numbers)->orWhereIn('c.order_number', $numbers))->orderBy('c.made_at')->orderBy('c.id')->limit(50)->get(['c.*', 's.name as source_name'])->all();

        return new Table('paid', self::say('blocks.paid'), [
            new Column('payment', self::say('columns.payment'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('state', self::say('fields.state')), new Column('captured', self::say('fields.captured'), Column::FIGURE), new Column('refunded', self::say('fields.refunded'), Column::FIGURE), new Column('made', self::say('columns.since'), Column::MOMENT),
        ], array_map(static fn (stdClass $one): array => ['key' => 'payment-'.$one->id, 'tone' => null, 'link' => self::address(Payment360::KEY, Filter::PAYMENT, (int) $one->id, (int) $thing->legal_entity_id), 'cells' => [
            'payment' => $one->key, 'origin' => $one->source_name, 'state' => WordOf::of('charges', 'state', $one->state), 'captured' => self::money($one->captured, $one->currency), 'refunded' => self::money($one->refunded, $one->currency), 'made' => self::moment($one->made_at),
        ]], $rows), all: count($rows), says: self::say('blocks.paid_how'));
    }

    /**
     * @param  list<stdClass>  $orders
     * @param  list<stdClass>  $links
     * @param  list<string>  $numbers
     */
    private static function happened(FabricEntity $thing, array $orders, array $links, array $numbers): Timeline
    {
        $names = array_column($links, null, 'connect_source_id');
        $entries = [];

        foreach ($orders as $one) {
            foreach (['placed_at' => 'placed', 'confirmed_at' => 'confirmed', 'shipped_at' => 'shipped', 'delivered_at' => 'delivered', 'cancelled_at' => 'cancelled'] as $at => $word) {
                if ($one->{$at} !== null) {
                    $entries[] = ['at' => self::moment($one->{$at}), 'title' => WordOf::of('orders', 'state', $word), 'says' => null, 'tone' => $word === 'cancelled' ? 'watch' : null, 'source' => self::say('as_told', ['what' => (string) $names[$one->connect_source_id]->source_name]), 'link' => null];
                }
            }
        }

        if ($numbers !== []) {
            foreach (DB::table('fabric_parcels as p')->join('fabric_parcel_events as e', 'e.parent_id', '=', 'p.id')->join('connect_sources as s', 's.id', '=', 'p.connect_source_id')->where('p.legal_entity_id', $thing->legal_entity_id)->whereNull('p.gone_at')
                ->where(static fn ($any) => $any->whereIn('p.order_key', $numbers)->orWhereIn('p.order_number', $numbers))->orderBy('e.at')->limit(100)->get(['e.at', 'e.state', 's.name']) as $one) {
                $entries[] = ['at' => self::moment($one->at), 'title' => self::say('parcel', ['state' => ['en' => WordOf::of('parcels', 'state', (string) $one->state)->in('en'), 'ar' => WordOf::of('parcels', 'state', (string) $one->state)->in('ar')]]), 'says' => null, 'tone' => null, 'source' => self::say('as_told', ['what' => $one->name]), 'link' => null];
            }
        }

        usort($entries, static fn (array $one, array $other): int => strcmp($one['at'], $other['at']));

        return new Timeline('happened', self::say('blocks.happened'), $entries);
    }
}
