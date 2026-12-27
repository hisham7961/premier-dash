<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How many pieces of an article go in a day, over the last eight whole weeks so that every weekday counts as often.
 *
 * One origin answers for an article and never two together: what left the stores of the books, else what the connected
 * shops sold, else by how much its counts fell from one day to the next. The last one holds what was moved or broken too.
 */
final class Pace
{
    public const DAYS = 56;

    /** Days that have to be known before anything is said. */
    public const LEAST = 14;

    private const SCALE = 6;

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<string, array{a_day: string, by: 'books'|'orders'|'counts'}> by the article, as `Lying` names it
     */
    public static function of(array $companies, bool $withBooks): array
    {
        sort($companies);

        return ReadOnce::of('pace of '.implode(',', $companies).($withBooks ? ' with books' : ''), static function () use ($companies, $withBooks): array {
            [$from, $to] = self::weeks();
            $found = [];

            $counted = [];

            foreach (self::byCounts($companies, $from, $to) as $one) {
                $origin = strstr($one['store'], '/', true);
                $counted[$one['article']][$origin] = BigDecimal::of($counted[$one['article']][$origin] ?? '0')->plus($one['a_day']);
            }

            // A store and a shop may count the same goods: the origin from which most went stands for the article.
            foreach ($counted as $article => $by) {
                $found[$article] = ['a_day' => (string) BigDecimal::max(...array_values($by)), 'by' => 'counts'];
            }

            $found = [...$found, ...self::byOrders($companies, $from, $to)];

            foreach ($withBooks ? $companies : [] as $company) {
                foreach (self::byBooks($company, $from, $to) as $one) {
                    $was = ($found[$one['article']]['by'] ?? null) === 'books' ? $found[$one['article']]['a_day'] : '0';
                    $found[$one['article']] = ['a_day' => (string) BigDecimal::of($was)->plus($one['a_day']), 'by' => 'books'];
                }
            }

            return $found;
        });
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<string, string> how many go in a day from one store, by `<store>|<article>`
     */
    public static function inStores(array $companies, bool $withBooks): array
    {
        [$from, $to] = self::weeks();
        $found = [];

        foreach ([...self::byCounts($companies, $from, $to), ...($withBooks ? array_merge(...array_map(static fn (int $one): array => self::byBooks($one, $from, $to), $companies)) : [])] as $one) {
            $found[$one['store'].'|'.$one['article']] = $one['a_day'];
        }

        return $found;
    }

    /** SQL: of two sources that tell of one sale the one with the smaller number counts, as everywhere the same one does. */
    public static function toldOnce(string $order): string
    {
        return "not exists (select 1 from fabric_entity_links a join fabric_entity_links b on b.fabric_entity_id = a.fabric_entity_id and b.kind = 'order' and b.state = 'linked' and b.valid_to is null and b.connect_source_id < a.connect_source_id
            where a.legal_entity_id = {$order}.legal_entity_id and a.kind = 'order' and a.connect_source_id = {$order}.connect_source_id and a.key = {$order}.key and a.state = 'linked' and a.valid_to is null)";
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} whole days, today not among them */
    private static function weeks(): array
    {
        $today = BusinessTime::today();

        return [$today->subDays(self::DAYS), $today->subDay()];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<string, array{a_day: string, by: 'orders'}>
     */
    private static function byOrders(array $companies, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('fabric_order_lines as f')->join('fabric_orders as o', 'o.id', '=', 'f.parent_id')
            ->join('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 'f.connect_source_id')
                ->whereRaw('l.key = '.Keys::sql('product', 'order_lines', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->whereIn('o.legal_entity_id', $companies)->whereBetween('o.on_day', [$from->toDateString(), $to->toDateString()])->whereNull('o.gone_at')->whereRaw('(o.is_test is not true)')->whereNotIn('o.state', ['cancelled', 'failed'])
            ->whereRaw(self::toldOnce('o'))
            ->groupBy('l.fabric_entity_id')->selectRaw('l.fabric_entity_id as thing, sum(f.quantity - coalesce(f.returned_quantity, 0)) as pieces')->pluck('pieces', 'thing');
        $since = $rows->isEmpty() ? null : DB::table('fabric_orders')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->min('on_day');
        $days = $since === null ? 0 : min(self::DAYS, (int) CarbonImmutable::parse((string) $since)->diffInDays($to->toDateString()) + 1);

        return $days < self::LEAST ? [] : $rows->mapWithKeys(static fn (mixed $pieces, int $thing): array => ['thing:'.$thing => ['a_day' => self::aDay((string) $pieces, $days), 'by' => 'orders']])->all();
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{store: string, article: string, a_day: string}>
     */
    private static function byCounts(array $companies, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $called = Keys::sql('product', 'stock', 'f');
        $days = DB::table('fabric_stock as f')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->whereBetween('f.on_day', [$from->toDateString(), BusinessTime::today()->toDateString()])->whereNotNull('f.on_hand')
            ->groupByRaw("f.legal_entity_id, f.connect_source_id, f.place_key, {$called}, lower(btrim(coalesce(f.unit, ''))), f.on_day")->selectRaw("f.legal_entity_id, f.connect_source_id, f.place_key, {$called} as called, lower(btrim(coalesce(f.unit, ''))) as unit, f.on_day, sum(f.on_hand) as on_hand");
        $steps = DB::query()->fromSub($days, 'd')->selectRaw('d.*, lag(on_hand) over (partition by connect_source_id, place_key, called, unit order by on_day) as was');

        $rows = DB::query()->fromSub($steps, 's')->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 's.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 's.connect_source_id')
            ->on('l.key', '=', 's.called')->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->groupBy('s.connect_source_id', 's.place_key', 's.called', 's.unit', 'l.fabric_entity_id')->havingRaw('max(s.on_day) - min(s.on_day) >= ?', [self::LEAST])
            ->selectRaw('s.connect_source_id as source, s.place_key, s.called, s.unit, l.fabric_entity_id as thing, coalesce(sum(greatest(s.was - s.on_hand, 0)), 0) as fell, max(s.on_day) - min(s.on_day) as days')->get();
        $books = array_map(static fn (object $one): int => (int) $one->book, Stock::booksOfThings($companies, $rows->filter(static fn (object $one): bool => $one->unit !== '')->pluck('thing')->filter()->unique()->values()->all()));
        [$units, $found] = [Units::of(array_values($books)), []];

        foreach ($rows as $one) {
            $holds = $units->holds($one->unit, $books[$one->thing] ?? null);
            $article = ($one->thing === null ? $one->source.':'.$one->called : 'thing:'.$one->thing).($holds === null ? ' in '.$one->unit : '');
            [$store, $aDay] = ['source:'.$one->source.'/'.$one->place_key, BigDecimal::of(self::aDay((string) $one->fell, (int) $one->days))->multipliedBy($holds ?? 1)];
            $was = $found[$store.'|'.$article]['a_day'] ?? '0';
            // What a store counts in cartons and in single pieces is one article of it.
            $found[$store.'|'.$article] = ['store' => $store, 'article' => $article, 'a_day' => (string) $aDay->plus($was)->toScale(self::SCALE, RoundingMode::HalfUp)];
        }

        return array_values($found);
    }

    /** @return list<array{store: string, article: string, a_day: string}> what went to customers less what came back, in the unit of the article */
    private static function byBooks(int $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $books = Stock::booksOf($company);

        if ($books === []) {
            return [];
        }

        [$begins, $ends] = [$from->utc(), $to->addDay()->utc()];
        $isLong = DB::table('inventory_movements')->whereIn('company_id', $books)->where('date', '<', $begins)->exists();
        $first = $isLong ? null : DB::table('inventory_movements')->whereIn('company_id', $books)->min('date');
        $days = $isLong ? self::DAYS : ($first === null ? 0 : (int) CarbonImmutable::parse((string) $first, 'UTC')->diffInDays($ends));

        if ($days < self::LEAST) {
            return [];
        }

        $rows = DB::table('inventory_movements as m')->join('units_of_measure as u', 'u.id', '=', 'm.uom_id')->whereIn('m.company_id', $books)->whereNull('m.removed_at')->where('m.state', 'done')->where('m.date', '>=', $begins)->where('m.date', '<', $ends)
            ->where(static fn (object $any): object => $any->where(static fn (object $out): object => $out->where('m.location_usage', 'internal')->where('m.location_dest_usage', 'customer'))
                ->orWhere(static fn (object $back): object => $back->where('m.location_usage', 'customer')->where('m.location_dest_usage', 'internal')))
            ->whereRaw(UnitBasis::usable('u'))->leftJoin('inventory_locations as w', static fn (object $on): object => $on->on('w.odoo_connection_id', '=', 'm.odoo_connection_id')
            ->whereRaw("w.odoo_id = case when m.location_usage = 'internal' then m.location_odoo_id else m.location_dest_odoo_id end"))
            ->groupBy('m.product_id', 'm.odoo_connection_id', 'w.warehouse_id')->selectRaw('m.product_id as book, m.odoo_connection_id as account, w.warehouse_id as store, sum(m.quantity * '.UnitBasis::toReference('u')." * case when m.location_usage = 'internal' then 1 else -1 end) as pieces")->get();
        $units = ProductUnit::of($rows->pluck('book')->filter()->unique()->map(intval(...))->values()->all());
        $things = DB::table('fabric_entity_links as l')->join('products as p', static fn (object $on): object => $on->whereRaw("l.origin = 'odoo:' || p.odoo_connection_id")->whereRaw('l.key = p.odoo_id::text'))->where('l.legal_entity_id', $company)->where('l.kind', 'product')
            ->whereNull('l.connect_source_id')->where('l.state', 'linked')->whereNull('l.valid_to')->whereIn('p.id', array_keys($units))->pluck('l.fabric_entity_id', 'p.id');
        $found = [];

        foreach ($rows as $one) {
            if (isset($units[(int) $one->book])) {
                $found[] = ['store' => 'odoo:'.$one->account.'/'.($one->store ?? 0), 'article' => isset($things[$one->book]) ? 'thing:'.$things[$one->book] : 'book:'.$one->book, 'a_day' => self::aDay((string) $units[(int) $one->book]->fromReference(BigDecimal::of((string) $one->pieces)), $days)];
            }
        }

        return $found;
    }

    private static function aDay(string $pieces, int $days): string
    {
        $all = BigDecimal::of($pieces);

        return (string) ($all->isNegative() ? BigDecimal::zero() : $all)->dividedBy($days, self::SCALE, RoundingMode::HalfUp);
    }
}
