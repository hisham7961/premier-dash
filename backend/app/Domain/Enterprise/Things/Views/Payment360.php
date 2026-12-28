<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Reconcile\AtTheBank;
use App\Models\FabricTie;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * One payment as the payer tells it: what was captured, what it cost, what went back, which payout it is in, and which
 * order it names. An expected payout is not money at the bank, and the page says which of the two it is.
 */
final class Payment360 implements View
{
    use OfOneThing;

    public const KEY = 'treasury.payment_360';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('payment_360.title'), self::say('payment_360.about'), [P::ENTERPRISE_VIEW_TREASURY], ['D02.11'], ['charges', 'refunds', 'disputes', 'payouts', 'movements', 'orders'],
            [Filter::PAYMENT, Filter::SEARCH], isOfDays: false, takesSeveral: false);
    }

    public function answer(Ask $ask): Answer
    {
        $id = $ask->only(Filter::PAYMENT);
        $charge = $id === null ? null : DB::table('fabric_charges as c')->join('connect_sources as s', 's.id', '=', 'c.connect_source_id')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')
            ->where('c.legal_entity_id', $ask->companies[0])->where('c.id', (int) $id)->first(['c.*', 's.name as source_name', 'a.answered_at', 'a.state as account_state', 'a.failing_since']);

        if ($charge === null) {
            return Building::for($ask)->block('payments', self::say('choose.payment'), static fn (): Table => self::some($ask))->answer(self::coverage($ask, 'charges', null, ['payment_account']));
        }

        $payout = self::payoutOf($charge);

        return Building::for($ask)
            ->add(self::say('blocks.amounts'), static fn (): Figures => new Figures('amounts', self::say('blocks.amounts'), array_map(
                static fn (string $field): Tile => new Tile($field, self::say('fields.'.$field), self::money($charge->{$field}, $charge->currency)), ['amount', 'captured', 'refunded', 'fee', 'net'],
            )))
            ->add(self::say('blocks.stands'), static fn (): Sentences => self::stands($charge, $payout, self::atTheBank($payout)))
            ->add(self::say('blocks.back'), static fn (): Table => self::back($charge))
            ->block('order', self::say('blocks.of_order'), static fn (): Table => self::order($ask, $charge), P::ENTERPRISE_VIEW_COMMERCE)
            ->answer(self::coverage($ask, 'charges', [$charge], []), array_values(array_filter([
                $charge->fee === null ? self::say('missing.fee') : null, $charge->order_key === null && $charge->order_number === null ? self::say('missing.names_no_order') : null,
            ])), self::say('payment_360.method', ['source' => (string) $charge->source_name]));
    }

    private static function some(Ask $ask): Table
    {
        $search = $ask->only(Filter::SEARCH);
        $found = DB::table('fabric_charges as c')->join('connect_sources as s', 's.id', '=', 'c.connect_source_id')->where('c.legal_entity_id', $ask->companies[0])->whereNull('c.gone_at')->whereRaw('(c.is_test is not true)')
            // By a number that is written whole: a payment has no name to look for a part of.
            ->when($search !== null, static fn ($some) => $some->where(static fn ($any) => $any->where('c.key', $search)->orWhere('c.order_number', $search)->orWhere('c.order_key', $search)->orWhere('c.invoice_number', $search)));
        $all = (clone $found)->count();
        $rows = $found->orderByDesc('c.made_at')->orderByDesc('c.id')->forPage($ask->page, $ask->size)->get(['c.id', 'c.key', 'c.state', 'c.amount', 'c.currency', 'c.made_at', 's.name as source_name'])->all();

        return new Table('payments', self::say('choose.payment'), [
            new Column('payment', self::say('columns.payment'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('state', self::say('fields.state')), new Column('amount', self::say('fields.amount'), Column::FIGURE), new Column('made', self::say('columns.since'), Column::MOMENT),
        ], array_map(static fn (stdClass $one): array => ['key' => 'payment-'.$one->id, 'tone' => null, 'link' => self::address(self::KEY, Filter::PAYMENT, (int) $one->id, $ask->companies[0]), 'cells' => [
            'payment' => $one->key, 'origin' => $one->source_name, 'state' => WordOf::of('charges', 'state', $one->state), 'amount' => self::money($one->amount, $one->currency), 'made' => self::moment($one->made_at),
        ]], $rows), $ask->page, max(1, (int) ceil($all / $ask->size)), $all);
    }

    /** The payout it went into: the one it was tied to, by its own word or by the lines of the payout, and before anybody looked the one it names. */
    private static function payoutOf(stdClass $charge): ?stdClass
    {
        return DB::table('fabric_payouts as p')->where('p.legal_entity_id', $charge->legal_entity_id)->whereNull('p.gone_at')
            ->where(static fn (Builder $its): Builder => $its->where(static fn (Builder $named): Builder => $named->where('p.connect_source_id', $charge->connect_source_id)->where('p.key', $charge->payout_key))
                ->orWhereIn('p.id', static fn (Builder $tied): Builder => self::tied($tied, 'charge', 'payout', $charge)->join('fabric_payouts as its', static fn ($on) => $on->on('its.connect_source_id', 't.to_source_id')->on('its.key', 't.to_key'))->select('its.id')))
            ->orderByDesc('p.made_on')->orderByDesc('p.id')->first();
    }

    /** The movement of the bank that payout was tied to, and nothing where nobody tied it: that it did not arrive is another word. */
    private static function atTheBank(?stdClass $payout): ?stdClass
    {
        if ($payout === null) {
            return null;
        }

        $movement = self::tied(DB::query(), 'payout', 'movement', $payout)
            ->join('fabric_movements as m', static fn ($on) => $on->on('m.connect_source_id', 't.to_source_id')->on('m.key', 't.to_key'))->whereNull('m.gone_at')->orderByDesc('m.on_day')->first(['m.on_day', 'm.amount', 'm.currency']);

        if ($movement !== null) {
            $movement->is_all = AtTheBank::hasAllOf((int) $payout->legal_entity_id, new Reference('payout', 'source:'.$payout->connect_source_id, $payout->key));
        }

        return $movement;
    }

    private static function tied(Builder $asked, string $from, string $to, stdClass $fact): Builder
    {
        return $asked->from('fabric_ties as t')->where('t.legal_entity_id', $fact->legal_entity_id)->where('t.from_kind', $from)->where('t.from_source_id', $fact->connect_source_id)->where('t.from_key', $fact->key)
            ->where('t.to_kind', $to)->where('t.state', FabricTie::TIED)->whereNull('t.valid_to');
    }

    private static function stands(stdClass $charge, ?stdClass $payout, ?stdClass $movement): Sentences
    {
        $day = static fn (?string $at): string => $at ?? '';
        $said = [['said' => self::say('stands.state', ['state' => self::inWords(WordOf::of('charges', 'state', $charge->state)), 'source' => (string) $charge->source_name]), 'tone' => in_array($charge->state, ['failed', 'voided', 'expired'], true) ? Block::ACT : null, 'link' => null]];

        if (in_array($charge->state, ['authorised'], true)) {
            $said[] = ['said' => self::say('stands.authorised'), 'tone' => Block::WATCH, 'link' => null];
        }

        $said[] = match (true) {
            $payout !== null && $payout->state === 'paid' => ['said' => self::say('stands.paid_out', ['payout' => $payout->key, 'day' => $day($payout->arrived_on ?? $payout->made_on)]), 'tone' => null, 'link' => null],
            $payout !== null && in_array($payout->state, ['failed', 'held', 'cancelled'], true) => ['said' => self::say('stands.payout_stuck', ['payout' => $payout->key, 'state' => self::inWords(WordOf::of('payouts', 'state', $payout->state))]), 'tone' => Block::ACT, 'link' => null],
            $payout !== null || $charge->expected_on !== null => ['said' => self::say('stands.expected', ['day' => $day($payout->expected_on ?? $charge->expected_on ?? $payout?->made_on)]), 'tone' => Block::WATCH, 'link' => null],
            default => ['said' => self::say('stands.no_payout'), 'tone' => Block::UNKNOWN, 'link' => null],
        };
        // Where nothing at the bank was tied to it, saying it was received would be a guess.
        $said[] = $movement === null ? ['said' => self::say('stands.bank_not_seen'), 'tone' => Block::UNKNOWN, 'link' => null]
            : ['said' => self::say($movement->is_all ? 'stands.at_the_bank' : 'stands.not_all_at_the_bank', ['day' => (string) $movement->on_day]), 'tone' => $movement->is_all ? Block::GOOD : Block::WATCH, 'link' => null];

        if ($charge->net !== null && $charge->fee !== null && $charge->captured !== null) {
            $expected = BigDecimal::of($charge->captured)->minus($charge->fee)->minus($charge->fee_tax ?? 0)->minus($charge->refunded ?? 0);

            if (! $expected->isEqualTo($charge->net) && ! BigDecimal::of($charge->captured)->minus($charge->fee)->minus($charge->fee_tax ?? 0)->isEqualTo($charge->net)) {
                $said[] = ['said' => self::say('stands.net_differs'), 'tone' => Block::WATCH, 'link' => null];
            }
        }

        return new Sentences('stands', self::say('blocks.stands'), $said);
    }

    private static function back(stdClass $charge): Table
    {
        $rows = DB::select(<<<'SQL'
            select 'refund' as what, r.id, r.amount, r.currency, r.state, r.reason, r.made_at as at from fabric_refunds r where r.legal_entity_id = ? and r.connect_source_id = ? and r.charge_key = ? and r.gone_at is null
            union all select 'dispute', d.id, d.amount, d.currency, d.state, d.reason, d.opened_at from fabric_disputes d where d.legal_entity_id = ? and d.connect_source_id = ? and d.charge_key = ? and d.gone_at is null order by at, id
            SQL, [$charge->legal_entity_id, $charge->connect_source_id, $charge->key, $charge->legal_entity_id, $charge->connect_source_id, $charge->key]);

        return new Table('back', self::say('blocks.back'), [
            new Column('what', self::say('columns.what'), Column::WORDS, true), new Column('state', self::say('fields.state')), new Column('amount', self::say('fields.amount'), Column::FIGURE), new Column('reason', self::say('columns.reason')), new Column('at', self::say('columns.since'), Column::MOMENT),
        ], array_map(static fn (stdClass $one): array => ['key' => $one->what.'-'.$one->id, 'link' => null, 'tone' => null, 'cells' => array_filter([
            'what' => self::say('back.'.$one->what), 'state' => WordOf::of($one->what === 'refund' ? 'refunds' : 'disputes', 'state', $one->state), 'amount' => self::money($one->amount, $one->currency), 'reason' => $one->reason, 'at' => self::moment($one->at),
        ], static fn (mixed $cell): bool => $cell !== null)], $rows), all: count($rows));
    }

    /** The orders that carry the number it names. Where there are two, it is not known which. */
    private static function order(Ask $ask, stdClass $charge): Table
    {
        $named = array_values(array_unique(array_filter([$charge->order_key, $charge->order_number])));
        $rows = $named === [] ? [] : DB::table('fabric_orders as o')->join('connect_sources as s', 's.id', '=', 'o.connect_source_id')->where('o.legal_entity_id', $charge->legal_entity_id)->whereNull('o.gone_at')
            ->where(static fn ($any) => $any->whereIn('o.key', $named)->orWhereIn('o.number', $named))->orderBy('o.id')->limit(5)->get(['o.*', 's.name as source_name'])->all();
        $things = $rows === [] ? [] : DB::table('fabric_entity_links')->where('legal_entity_id', $charge->legal_entity_id)->where('kind', 'order')->where('state', 'linked')->whereNull('valid_to')
            ->whereIn('origin', array_map(static fn (stdClass $one): string => 'source:'.$one->connect_source_id, $rows))->whereIn('key', array_column($rows, 'key'))->get()->mapWithKeys(static fn (stdClass $one): array => [$one->origin.'|'.$one->key => (int) $one->fabric_entity_id])->all();

        return new Table('order', self::say('blocks.of_order'), [
            new Column('number', self::say('columns.order'), Column::WORDS, true), new Column('origin', self::say('columns.origin')), new Column('state', self::say('fields.state')), new Column('total', self::say('fields.total'), Column::FIGURE),
        ], array_map(static function (stdClass $one) use ($things, $charge): array {
            $thing = $things['source:'.$one->connect_source_id.'|'.$one->key] ?? null;

            return ['key' => 'order-'.$one->id, 'tone' => null, 'link' => $thing === null ? null : self::address(Order360::KEY, Filter::ORDER, $thing, (int) $charge->legal_entity_id), 'cells' => [
                'number' => $one->number ?? $one->key, 'origin' => $one->source_name, 'state' => WordOf::of('orders', 'state', $one->state), 'total' => self::money($one->total, $one->currency),
            ]];
        }, $rows), all: count($rows), says: count($rows) > 1 ? self::say('blocks.of_order_shared') : null);
    }
}
