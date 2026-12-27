<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Intelligence\MoneyAnomalies\Moved;
use App\Domain\Money\Money;
use App\Models\EnterpriseMovementWord;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The movements of the banks of some companies, with what is tied to each and what a person said of it. */
final class Movements
{
    /** So many are looked at for what stands out. A month with more says that it was not looked at whole. */
    public const MOST_LOOKED_AT = 20_000;

    /** Everything a row says, over `fabric_movements m`. */
    private const ROW = <<<'SQL'
        m.id, m.legal_entity_id, m.connect_source_id, m.key, m.on_day, m.amount, m.currency, m.kind, m.state, m.reference, m.other_side, w.is_a,
        t.from_kind, t.from_source_id, t.from_key, (m.state = 'reversed' or m.reverses_key is not null or exists (select 1 from fabric_movements back where back.connect_source_id = m.connect_source_id and back.reverses_key = m.key and back.gone_at is null)) as is_back
        SQL;

    private const BESIDE = <<<'SQL'
        left join enterprise_movement_words w on w.connect_source_id = m.connect_source_id and w.movement_key = m.key and w.legal_entity_id = m.legal_entity_id and w.valid_to is null
        left join lateral (select x.from_kind, x.from_source_id, x.from_key from fabric_ties x where x.legal_entity_id = m.legal_entity_id and x.to_origin = 'source:' || m.connect_source_id and x.to_key = m.key and x.to_kind = 'movement' and x.state = 'tied' and x.valid_to is null order by x.id limit 1) t on true
        SQL;

    /** Which rows stand how, in the words of {@see Movement::standing()}. */
    private const STANDS = "case when m.state = 'reversed' or m.reverses_key is not null or exists (select 1 from fabric_movements back where back.connect_source_id = m.connect_source_id and back.reverses_key = m.key and back.gone_at is null) then 'reversed'
        when m.state = 'pending' then 'pending' when w.id is not null or t.from_key is not null or m.kind in ('fee', 'interest', 'exchange', 'tax', 'cash') then 'explained' else 'open' end";

    /**
     * One page of them, the newest first.
     *
     * @param  non-empty-list<int>  $companies  those in scope
     * @param  array<int, object>  $banks  as `Holdings::banks` gives them
     * @return array{rows: list<Movement>, all: int}
     */
    public function page(array $companies, array $banks, string $from, string $to, ?string $standing, int $page, int $size): array
    {
        if ($banks === []) {
            return ['rows' => [], 'all' => 0];
        }

        $where = ' where m.legal_entity_id = any(?::bigint[]) and m.connect_source_id = any(?::bigint[]) and m.gone_at is null and m.on_day between ? and ?';
        $with = [self::array($companies), self::array(array_keys($banks)), $from, $to];
        $all = $standing === null
            ? (int) DB::scalar('select count(*) from fabric_movements m'.$where, $with)
            : (int) DB::scalar('select count(*) from fabric_movements m '.self::BESIDE.$where.' and '.self::STANDS.' = ?', [...$with, $standing]);
        $rows = DB::select('select '.self::ROW.' from fabric_movements m '.self::BESIDE.$where.($standing === null ? '' : ' and '.self::STANDS.' = ?').' order by m.on_day desc, m.id desc limit ? offset ?', [...$with, ...$standing === null ? [] : [$standing], $size, ($page - 1) * $size]);

        return ['rows' => array_map(static fn (stdClass $one): Movement => self::one($one, $banks), $rows), 'all' => $all];
    }

    /**
     * What to wonder about: the last ones first, and no more than can be looked at while somebody waits.
     *
     * @param  non-empty-list<int>  $companies
     * @param  array<int, object>  $banks
     * @return array{moved: list<Moved>, closing: list<array{source: int, day: string, amount: Money}>, is_all: bool}
     */
    public function toLookAt(array $companies, array $banks, string $from, string $to): array
    {
        if ($banks === []) {
            return ['moved' => [], 'closing' => [], 'is_all' => true];
        }

        $with = [self::array($companies), self::array(array_keys($banks))];
        $rows = DB::select('select m.id, m.connect_source_id, m.on_day, m.amount, m.currency, m.kind, coalesce(m.other_side, m.reference) as side, '.self::STANDS." <> 'open' as is_explained from fabric_movements m ".self::BESIDE
            ." where m.legal_entity_id = any(?::bigint[]) and m.connect_source_id = any(?::bigint[]) and m.gone_at is null and m.state in ('booked', 'reversed') and m.on_day between ? and ? order by m.on_day desc, m.id desc limit ?", [...$with, $from, $to, self::MOST_LOOKED_AT + 1]);
        $isAll = count($rows) <= self::MOST_LOOKED_AT;
        $moved = array_map(static fn (stdClass $one): Moved => new Moved((int) $one->id, (int) $one->connect_source_id, $one->on_day, Money::fromDatabase($one->amount, $one->currency), $one->side, $one->kind, $one->is_explained), array_slice($rows, 0, self::MOST_LOOKED_AT));
        // A balance of the middle of a day has movements after it. Only what a day closed with can be held against them,
        // and only where every movement in between was looked at.
        $first = $isAll ? $from : ($moved === [] ? $to : end($moved)->day);
        $closing = array_map(static fn (stdClass $one): array => ['source' => (int) $one->connect_source_id, 'day' => $one->on_day, 'amount' => Money::fromDatabase($one->amount, $one->currency)], DB::select(<<<'SQL'
            select b.connect_source_id, b.on_day, b.amount, b.currency from fabric_balances b join connect_sources s on s.id = b.connect_source_id
            where b.legal_entity_id = any(?::bigint[]) and b.connect_source_id = any(?::bigint[]) and b.gone_at is null and b.kind = 'booked' and b.on_day between ? and ? and (b.at at time zone coalesce(s.zone, 'Asia/Kuwait'))::time >= time '23:59'
            SQL, [...$with, $first, $to]));

        return ['moved' => $moved, 'closing' => $closing, 'is_all' => $isAll];
    }

    /**
     * What moved between two accounts of one company, once for each transfer, where both of its sides were seen.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, list<Money>> by company
     */
    public function betweenOwn(array $companies, string $from, string $to): array
    {
        $found = [];

        foreach (DB::select(<<<'SQL'
            select distinct m.legal_entity_id, abs(m.amount) as amount, m.currency, least(m.id, o.id) as one, greatest(m.id, o.id) as other from enterprise_movement_words w
            join fabric_movements m on m.connect_source_id = w.connect_source_id and m.key = w.movement_key and m.legal_entity_id = w.legal_entity_id and m.gone_at is null and m.state = 'booked'
            join fabric_movements o on o.connect_source_id = w.other_source_id and o.key = w.other_key and o.legal_entity_id = w.legal_entity_id and o.gone_at is null and o.state = 'booked' and o.currency = m.currency and o.amount = -m.amount
            where w.legal_entity_id = any(?::bigint[]) and w.valid_to is null and w.is_a = ? and m.on_day between ? and ? and o.on_day between ? and ?
            SQL, [self::array($companies), EnterpriseMovementWord::OWN_TRANSFER, $from, $to, $from, $to]) as $one) {
            $found[(int) $one->legal_entity_id][] = Money::fromDatabase($one->amount, $one->currency);
        }

        return $found;
    }

    /** @param  array<int, object>  $banks */
    private static function one(stdClass $row, array $banks): Movement
    {
        return new Movement(
            (int) $row->id, (int) $row->legal_entity_id, (int) $row->connect_source_id, (string) $banks[(int) $row->connect_source_id]->name, (string) $row->key, (string) $row->on_day, Money::fromDatabase($row->amount, $row->currency),
            (string) $row->kind, (string) $row->state, $row->reference, $row->other_side, $row->is_a,
            $row->from_key === null || $row->from_source_id === null ? null : ['kind' => (string) $row->from_kind, 'source' => (int) $row->from_source_id, 'key' => (string) $row->from_key], (bool) $row->is_back,
        );
    }

    /** @param  list<int>  $ids */
    private static function array(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
