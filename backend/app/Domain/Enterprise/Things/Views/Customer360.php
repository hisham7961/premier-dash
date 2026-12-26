<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Things\Saying;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\FabricEntity;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * One customer over all stores: a number, orders, amounts, channels and days. Never a name, an address or a way to write
 * to them: whoever may see that opens their page of Odoo, where it stands.
 */
final readonly class Customer360 implements View
{
    use OfOneThing;

    public const KEY = 'commerce.customer_360';

    public function __construct(private Saying $saying) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'commerce', self::say('customer_360.title'), self::say('customer_360.about'), [P::ENTERPRISE_VIEW_CUSTOMERS], ['D02.11'], ['orders', 'subscriptions', 'odoo:customers'],
            [Filter::CUSTOMER, Filter::SEARCH], isOfDays: false, takesSeveral: false);
    }

    public function answer(Ask $ask): Answer
    {
        $thing = self::thing($ask, Filter::CUSTOMER);

        if ($thing === null) {
            return Building::for($ask)->block('things', self::say('choose.customer'), static fn (): Table => self::choose($ask, 'customer', Filter::CUSTOMER, self::KEY))->answer(self::coverage($ask, 'orders', null, ['store', 'marketplace']));
        }

        $links = self::links($thing);

        return Building::for($ask)
            ->add(self::say('blocks.bought'), static fn (): Table => self::bought($thing, $links))
            ->add(self::say('blocks.orders'), static fn (): Table => self::orders($ask, $thing, $links))
            ->add(self::say('blocks.subscriptions'), static fn (): Table => self::subscriptions($thing, $links))
            ->add(self::say('blocks.says'), fn (): Table => self::beside($ask, 'customer', $links, $this->saying->of('customer', $links), []))
            ->add(self::say('blocks.linked'), static fn (): Table => self::linked($ask, $links))
            ->add(self::say('blocks.ways'), static fn () => self::ways($ask, $thing))
            ->answer(self::coverage($ask, 'orders', $links, []), self::missing('customer', $thing, $links), self::say('customer_360.method'));
    }

    /**
     * For each source, channel and currency: how many orders, over how much, from when to when.
     *
     * @param  list<stdClass>  $links
     */
    private static function bought(FabricEntity $thing, array $links): Table
    {
        $names = array_column($links, null, 'connect_source_id');
        $rows = DB::select(<<<'SQL'
            select o.connect_source_id as source, o.channel, o.currency, count(*) as orders, sum(o.total) as amount, count(*) filter (where o.state in ('returned', 'cancelled', 'failed')) as fell_through, min(o.on_day)::text as since, max(o.on_day)::text as last
            from fabric_entity_links l join fabric_orders o on o.legal_entity_id = l.legal_entity_id and o.customer = l.key and o.connect_source_id = l.connect_source_id
            where l.fabric_entity_id = ? and l.state = 'linked' and l.valid_to is null and o.gone_at is null and (o.is_test is not true) group by 1, 2, 3 order by 1, 2, 3
            SQL, [$thing->id]);

        return new Table('bought', self::say('blocks.bought'), [
            new Column('origin', self::say('columns.origin'), Column::WORDS, true), new Column('channel', self::say('fields.channel')), new Column('orders', self::say('columns.orders'), Column::FIGURE), new Column('amount', self::say('columns.ordered'), Column::FIGURE),
            new Column('fell_through', self::say('columns.fell_through'), Column::FIGURE), new Column('since', self::say('columns.first'), Column::DAY), new Column('last', self::say('columns.last'), Column::DAY),
        ], array_map(static fn (stdClass $one, int $nth): array => ['key' => 'bought-'.$nth, 'link' => null, 'tone' => null, 'cells' => array_filter([
            'origin' => self::originOf($names[$one->source]), 'channel' => $one->channel, 'orders' => Metric::ok((int) $one->orders), 'amount' => self::money($one->amount, $one->currency), 'fell_through' => Metric::ok((int) $one->fell_through), 'since' => $one->since, 'last' => $one->last,
        ], static fn (mixed $cell): bool => $cell !== null)], $rows, array_keys($rows)), all: count($rows), says: self::say('blocks.bought_how'));
    }

    /** @param  list<stdClass>  $links */
    private static function orders(Ask $ask, FabricEntity $thing, array $links): Table
    {
        $names = array_column($links, null, 'connect_source_id');
        $of = "from fabric_entity_links l join fabric_orders o on o.legal_entity_id = l.legal_entity_id and o.customer = l.key and o.connect_source_id = l.connect_source_id where l.fabric_entity_id = ? and l.state = 'linked' and l.valid_to is null and o.gone_at is null and (o.is_test is not true)";
        $all = (int) DB::scalar('select count(*) '.$of, [$thing->id]);
        $rows = DB::select("select o.id, o.connect_source_id as source, coalesce(o.number, o.key) as number, o.state, o.total, o.currency, o.on_day::text as day, (select e.fabric_entity_id from fabric_entity_links e where e.legal_entity_id = o.legal_entity_id and e.kind = 'order' and e.origin = l.origin and e.key = o.key and e.state = 'linked' and e.valid_to is null) as thing {$of} order by o.placed_at desc, o.id desc limit ? offset ?",
            [$thing->id, $ask->size, ($ask->page - 1) * $ask->size]);

        return new Table('orders', self::say('blocks.orders'), [
            new Column('number', self::say('columns.order'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('state', self::say('fields.state')), new Column('total', self::say('fields.total'), Column::FIGURE), new Column('day', self::say('columns.day'), Column::DAY),
        ], array_map(static fn (stdClass $one): array => ['key' => 'order-'.$one->id, 'tone' => null, 'link' => $one->thing === null || ! $ask->has(P::ENTERPRISE_VIEW_COMMERCE) ? null : self::address(Order360::KEY, Filter::ORDER, (int) $one->thing, (int) $thing->legal_entity_id), 'cells' => [
            'number' => $one->number, 'origin' => self::originOf($names[$one->source]), 'state' => WordOf::of('orders', 'state', $one->state), 'total' => self::money($one->total, $one->currency), 'day' => $one->day,
        ]], $rows), $ask->page, max(1, (int) ceil($all / $ask->size)), $all);
    }

    /** @param  list<stdClass>  $links */
    private static function subscriptions(FabricEntity $thing, array $links): Table
    {
        $names = array_column($links, null, 'connect_source_id');
        $rows = DB::select(<<<'SQL'
            select s.id, s.connect_source_id as source, coalesce((select p.name from fabric_plans p where p.connect_source_id = s.connect_source_id and p.key = s.plan_key), s.plan_key) as plan, s.state, s.price, s.currency, s.started_at, s.ended_at
            from fabric_entity_links l join fabric_subscriptions s on s.legal_entity_id = l.legal_entity_id and s.customer = l.key and s.connect_source_id = l.connect_source_id
            where l.fabric_entity_id = ? and l.state = 'linked' and l.valid_to is null and s.gone_at is null order by s.started_at desc nulls last, s.id limit 50
            SQL, [$thing->id]);

        return new Table('subscriptions', self::say('blocks.subscriptions'), [
            new Column('plan', self::say('columns.plan'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('state', self::say('fields.state')), new Column('price', self::say('fields.price'), Column::FIGURE), new Column('since', self::say('columns.since'), Column::MOMENT), new Column('ended', self::say('columns.ended'), Column::MOMENT),
        ], array_map(static fn (stdClass $one): array => ['key' => 'plan-'.$one->id, 'link' => null, 'tone' => null, 'cells' => array_filter([
            'plan' => $one->plan ?? self::say('not_told'), 'origin' => self::originOf($names[$one->source]), 'state' => WordOf::of('subscriptions', 'state', $one->state), 'price' => self::money($one->price, $one->currency), 'since' => self::moment($one->started_at), 'ended' => self::moment($one->ended_at),
        ], static fn (mixed $cell): bool => $cell !== null)], $rows), all: count($rows));
    }
}
