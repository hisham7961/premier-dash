<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Intelligence\Supply\CarrierCell;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Parcels to customers as the carriers tell them, in groups that are alike: what was promised, the country, the weight and
 * whether it is paid at the door. The zone of a carrier is its own and is shown with it, never laid beside another's.
 */
final readonly class Deliveries
{
    /** Up to how many grams a parcel is of a class. */
    public const WEIGHTS = [500, 1000, 2000, 5000, 10000];

    public function __construct(private Rates $rates, private Authorities $authorities) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @return array{cells: array<string, list<CarrierCell>>, names: array<string, array{carrier: string, source: int, name: string}>, unpriced: int, foreign: int}
     *                                                                                                                                                              by carrier; `foreign` are parcels whose price has no rate into this currency
     */
    public function of(array $companies, DateRange $days, string $currency, ?string $source = null): array
    {
        sort($companies);

        return ReadOnce::of('deliveries '.implode(',', $companies)."{$days->startDate()} {$days->endDate()} {$currency} {$source}", function () use ($companies, $days, $currency, $source): array {
            $grams = 'coalesce(f.charged_grams, f.weight_grams)';
            $class = 'case when '.$grams.' is null then null '.implode(' ', array_map(static fn (int $to): string => "when {$grams} <= {$to} then '{$to}'", self::WEIGHTS))." else 'more' end";
            $from = 'coalesce(f.picked_at, f.made_at)';
            $promised = "case when f.promised_on is null then null else (f.promised_on - {$this->day($from)}) end";
            $service = "case when {$promised} is null then null when {$promised} <= 0 then 'same_day' when {$promised} = 1 then 'next_day' when {$promised} <= 3 then 'days_3' else 'longer' end";
            $there = "f.state = 'delivered' and f.delivered_at is not null";
            $over = "f.state in ('delivered', 'returned', 'lost')";
            // What the way back of a parcel cost belongs to the parcel that came back.
            $back = DB::table('fabric_parcels as b')->whereIn('b.legal_entity_id', $companies)->whereNull('b.gone_at')->where('b.direction', 'back')->whereNotNull('b.return_of')->where('b.on_day', '>=', $days->startDate())
                ->groupBy('b.connect_source_id', 'b.return_of', 'b.currency')->selectRaw('b.connect_source_id, b.return_of, b.currency, sum(b.price) as price');
            $silent = DB::table('fabric_parcels as b')->whereIn('b.legal_entity_id', $companies)->whereNull('b.gone_at')->where('b.direction', 'back')->whereNotNull('b.return_of')->whereNull('b.price')->where('b.on_day', '>=', $days->startDate())->groupBy('b.connect_source_id', 'b.return_of')->selectRaw('b.connect_source_id, b.return_of');
            $rows = DB::table('fabric_parcels as f')->leftJoinSub($back, 'r', static fn (object $on): object => $on->on('r.connect_source_id', '=', 'f.connect_source_id')->on('r.return_of', '=', 'f.key')->on('r.currency', '=', 'f.currency'))
                ->leftJoinSub($silent, 'n', static fn (object $on): object => $on->on('n.connect_source_id', '=', 'f.connect_source_id')->on('n.return_of', '=', 'f.key'))
                ->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.direction', 'out')->where('f.state', '<>', 'cancelled')->whereRaw($this->counted($companies))->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])
                ->when($source !== null, static fn (object $its): object => $its->where('f.connect_source_id', (int) $source))
                ->groupByRaw("f.legal_entity_id, f.connect_source_id, coalesce(f.carrier, ''), f.currency, {$service}, f.country, {$class}, coalesce(f.cod_amount, 0) > 0")
                ->selectRaw("f.legal_entity_id as company, f.connect_source_id as source, coalesce(f.carrier, '') as carrier, f.currency, {$service} as service, f.country, {$class} as weight, coalesce(f.cod_amount, 0) > 0 as at_the_door, count(*) as sent,
                    count(*) filter (where {$over}) as closed, count(*) filter (where f.state = 'delivered') as delivered, count(*) filter (where f.state = 'returned') as returned,
                    count(*) filter (where f.state = 'delivered' and f.tries = 1) as first, count(*) filter (where f.state = 'delivered' and f.tries is not null) as tried,
                    count(*) filter (where {$there} and {$from} is not null) as timed, coalesce(((sum(extract(epoch from (f.delivered_at - {$from}))) filter (where {$there} and {$from} is not null)) / 86400)::numeric(30, 4), 0) as days,
                    count(*) filter (where {$there} and f.promised_on is not null) as promised, count(*) filter (where {$there} and {$this->day('f.delivered_at')} <= f.promised_on) as on_time,
                    count(*) filter (where {$over} and f.price is not null) as priced, coalesce(sum(f.price + coalesce(r.price, 0)) filter (where {$over} and f.price is not null), 0) as cost, count(*) filter (where {$over} and f.price is null) as unpriced,
                    count(*) filter (where f.state = 'delivered' and f.price is not null) as priced_there, count(*) filter (where f.state = 'returned' and f.price is not null and (r.price is null or n.return_of is not null)) as back_untold")->get();
            $names = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->whereIn('id', $rows->pluck('source')->unique())->pluck('name', 'id');
            [$cells, $called, $unpriced, $foreign] = [[], [], 0, 0];

            foreach ($rows as $one) {
                // A carrier is itself wherever it is told of, unless nobody names it: then it is the source.
                $key = $one->carrier === '' ? 'source-'.$one->source : 'carrier-'.mb_strtolower((string) $one->carrier);
                $called[$key] ??= ['carrier' => (string) $one->carrier, 'source' => (int) $one->source, 'name' => $one->carrier === '' ? (string) ($names[$one->source] ?? '-') : (string) $one->carrier];
                $cost = (int) $one->priced === 0 ? null : $this->rates->turned((int) $one->company, (string) $one->cost, $one->currency, $currency, $days->endDate());
                $foreign += $cost === null ? (int) $one->priced : 0;
                $unpriced += (int) $one->unpriced;
                $cell = new CarrierCell($one->service, $one->country === null ? null : trim($one->country), $one->weight, (bool) $one->at_the_door, (int) $one->sent, (int) $one->closed, (int) $one->delivered, (int) $one->returned, (int) $one->first, (int) $one->tried,
                    (int) $one->timed, (string) $one->days, (int) $one->promised, (int) $one->on_time, $cost === null ? 0 : (int) $one->priced, $cost === null ? '0' : (string) BigDecimal::of($cost->toDecimalString()), $cost === null ? 0 : (int) $one->priced_there, $cost === null ? 0 : (int) $one->back_untold);
                $at = $one->service.'|'.$one->country.'|'.$one->weight.'|'.($one->at_the_door ? 'cash' : 'paid');
                $cells[$key][$at] = isset($cells[$key][$at]) ? $cells[$key][$at]->plus($cell) : $cell;
            }

            uasort($cells, static fn (array $one, array $other): int => array_sum(array_column($other, 'sent')) <=> array_sum(array_column($one, 'sent')));

            return ['cells' => array_map(array_values(...), $cells), 'names' => $called, 'unpriced' => $unpriced, 'foreign' => $foreign];
        });
    }

    /**
     * SQL: whether this row stands for its parcel. The same number at the same carrier is one parcel of a company, whoever
     * tells of it: a file, a store and the carrier itself. Who is believed for deliveries counts before the others, and of
     * these who told of it last.
     *
     * @param  non-empty-list<int>  $companies
     */
    private function counted(array $companies): string
    {
        // One alone tells nothing twice, and most companies have one.
        $tellers = ReadOnce::of('supply.tellers of parcels '.implode(',', $companies), static fn (): int => DB::table('connect_sources as s')->whereExists(static fn (Builder $its): Builder => $its->selectRaw('1')->from('fabric_parcels as p')->whereColumn('p.connect_source_id', 's.id')->whereIn('p.legal_entity_id', $companies))->limit(2)->get(['s.id'])->count());

        if ($tellers < 2) {
            return 'true';
        }

        $believed = [];

        foreach ($companies as $company) {
            foreach ($this->authorities->for($company, 'delivery_state', BusinessTime::today()->toDateString())?->origins() ?? [] as $origin) {
                str_starts_with($origin, 'source:') && $believed[] = (int) substr($origin, 7);
            }
        }

        $rank = static fn (string $row): string => ($believed === [] ? '0' : "({$row}.connect_source_id in (".implode(',', $believed).'))::int').", {$row}.seen_at, -{$row}.connect_source_id";

        return "not exists (select 1 from fabric_parcels as other where other.legal_entity_id = f.legal_entity_id and other.key = f.key and other.connect_source_id <> f.connect_source_id
            and lower(other.carrier) = lower(f.carrier) and other.direction is not distinct from f.direction and other.gone_at is null and ({$rank('other')}) > ({$rank('f')}))";
    }

    private function day(string $moment): string
    {
        return BusinessTime::localDate($moment);
    }

    /**
     * By the zone a carrier itself names, under that carrier.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{source: string, carrier: string, zone: string, sent: int, delivered: int, closed: int, returned: int}>
     */
    public function zones(array $companies, DateRange $days): array
    {
        return DB::table('fabric_parcels as f')->join('connect_sources as s', 's.id', '=', 'f.connect_source_id')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.direction', 'out')->where('f.state', '<>', 'cancelled')->whereRaw($this->counted($companies))->whereNotNull('f.zone')
            ->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])->groupBy('s.name', 'f.connect_source_id', 'f.carrier', 'f.zone')
            ->selectRaw("s.name as source, coalesce(f.carrier, s.name) as carrier, f.zone, count(*) as sent, count(*) filter (where f.state = 'delivered') as delivered, count(*) filter (where f.state in ('delivered', 'returned', 'lost')) as closed, count(*) filter (where f.state = 'returned') as returned")
            ->orderByRaw('count(*) desc')->limit(200)->get()->map(static fn (object $one): array => ['source' => (string) $one->source, 'carrier' => (string) $one->carrier, 'zone' => (string) $one->zone, 'sent' => (int) $one->sent, 'delivered' => (int) $one->delivered, 'closed' => (int) $one->closed, 'returned' => (int) $one->returned])->all();
    }

    /**
     * Why it was not handed over, in the words of the carrier.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, int>
     */
    public function failures(array $companies, DateRange $days): array
    {
        return DB::table('fabric_parcels as f')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.direction', 'out')->whereRaw($this->counted($companies))->whereIn('f.state', ['failed', 'returning', 'returned'])->whereNotNull('f.failure')
            ->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])->groupBy('f.failure')->orderByRaw('count(*) desc')->limit(8)->selectRaw('f.failure, count(*) as n')->pluck('n', 'failure')->map(static fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * From the order to the parcel, and from the parcel to the carrier: what the own store takes, in days.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{day: string, orders: int, most_a_day: int, packed: ?string, handed: ?string, most: ?string}> by week; `most` within which nine of ten were handed over
     */
    public function packing(array $companies, DateRange $days): array
    {
        $local = BusinessTime::localDate('f.made_at');

        // A number that two shops gave names no order.
        $orders = DB::table('fabric_orders')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereNotNull('number')->whereBetween('on_day', [$days->start->subDays(60)->toDateString(), $days->endDate()])
            ->groupBy('legal_entity_id', 'number')->havingRaw('count(*) = 1')->selectRaw('legal_entity_id, number, min(placed_at) as placed_at');

        $aDay = DB::table('fabric_parcels as f')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.direction', 'out')->where('f.state', '<>', 'cancelled')->whereRaw($this->counted($companies))->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])
            ->groupBy('f.on_day')->selectRaw("date_trunc('week', f.on_day)::date::text as week, count(*) as n")->get()->groupBy('week')->map(static fn (object $some): int => (int) $some->max('n'));

        return DB::table('fabric_parcels as f')->leftJoinSub($orders, 'o', static fn (object $on): object => $on->on('o.legal_entity_id', '=', 'f.legal_entity_id')->on('o.number', '=', 'f.order_number'))
            ->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.direction', 'out')->where('f.state', '<>', 'cancelled')->whereRaw($this->counted($companies))->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])
            ->groupByRaw("date_trunc('week', {$local})")->orderByRaw("date_trunc('week', {$local})")
            ->selectRaw("date_trunc('week', {$local})::date::text as day, count(*) as orders, ((percentile_cont(0.5) within group (order by extract(epoch from (f.made_at - o.placed_at))) filter (where o.placed_at <= f.made_at) / 3600))::numeric(30, 1) as packed,
                ((percentile_cont(0.5) within group (order by extract(epoch from (f.picked_at - f.made_at))) filter (where f.picked_at >= f.made_at) / 3600))::numeric(30, 1) as handed,
                ((percentile_cont(0.9) within group (order by extract(epoch from (f.picked_at - f.made_at))) filter (where f.picked_at >= f.made_at) / 3600))::numeric(30, 1) as most")
            ->get()->map(static fn (object $one): array => ['day' => (string) $one->day, 'orders' => (int) $one->orders, 'most_a_day' => $aDay[$one->day] ?? 0, 'packed' => $one->packed === null ? null : (string) $one->packed, 'handed' => $one->handed === null ? null : (string) $one->handed, 'most' => $one->most === null ? null : (string) $one->most])->all();
    }

    /**
     * What a carrier charges beside the way itself, by its own words for it.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{part: string, currency: string, amount: string, parcels: int}>
     */
    public function chargedFor(array $companies, DateRange $days): array
    {
        return DB::table('fabric_parcels as f')->crossJoin(DB::raw("lateral jsonb_each_text(case when jsonb_typeof(f.price_parts) = 'object' then f.price_parts else '{}'::jsonb end) as p(part, amount)"))->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->whereNotNull('f.price_parts')->whereRaw($this->counted($companies))
            ->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])->whereNotNull('f.currency')->whereRaw("p.amount ~ '^-?[0-9]{1,12}(\\.[0-9]{1,6})?$'")->groupBy('p.part', 'f.currency')->orderByRaw('sum(p.amount::numeric) desc')->limit(20)
            ->selectRaw('p.part, f.currency, sum(p.amount::numeric) as amount, count(*) as parcels')->get()->map(static fn (object $one): array => ['part' => (string) $one->part, 'currency' => trim((string) $one->currency), 'amount' => (string) $one->amount, 'parcels' => (int) $one->parcels])->all();
    }
}
