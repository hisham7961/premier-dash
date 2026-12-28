<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Economics\BroughtIn;
use App\Domain\Intelligence\Proportion;
use App\Domain\Intelligence\Supply\CostOfTheWay;
use App\Domain\Intelligence\Supply\WayCost;
use App\Domain\Intelligence\Supply\WayLine;
use App\Domain\Intelligence\Supply\WayTold;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The consignments of companies, each with its articles, its bills and what it came to. Amounts are turned by the rate
 * of the day it was booked on, so what it came to does not move with the exchange. Where the books have no rate and
 * everything was paid in one currency, it is told in that one.
 */
final readonly class Consignments
{
    public const MOST = 500;

    /** What a bill calls the way it is divided. */
    private const DIVIDED_BY = [
        'quantity' => BroughtIn::BY_QUANTITY, 'value' => BroughtIn::BY_VALUE, 'weight' => BroughtIn::BY_WEIGHT, 'volume' => BroughtIn::BY_VOLUME, 'named' => BroughtIn::BY_SHARE,
    ];

    private const FIELDS = ['mode', 'carrier', 'origin', 'destination', 'incoterm', 'state', 'booked_on', 'expected_out', 'left_on', 'expected_in', 'arrived_on', 'cleared_on', 'received_on', 'weight_kg', 'volume_m3', 'declaration'];

    private const OF_A_LINE = ['supply_key', 'purchase_number', 'sku', 'quantity', 'received', 'unit_price', 'currency', 'weight_kg', 'volume_m3'];

    private const OF_A_COST = ['kind', 'amount', 'currency', 'is_recoverable', 'is_in_stock_value', 'by'];

    public function __construct(private Rates $rates, private SupplyRules $rules) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  (Closure(Builder): mixed)|null  $narrow  over `f`
     * @return list<Consignment> the one booked last first
     */
    public function of(array $companies, ?string $currency = null, ?Closure $narrow = null, int $most = self::MOST): array
    {
        $rows = DB::table('fabric_freights as f')->join('connect_sources as s', 's.id', '=', 'f.connect_source_id')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')
            ->when($narrow !== null, static fn (Builder $some): Builder => tap($some, $narrow))->orderByDesc('f.on_day')->orderByDesc('f.id')->limit($most)
            ->get(['f.id', 'f.legal_entity_id', 'f.connect_source_id', 'f.key', 'f.revision', 's.name as source_name', ...array_map(static fn (string $one): string => 'f.'.$one, self::FIELDS)]);
        $parts = static fn (string $table, array $fields): array => DB::table($table)->whereIn('parent_id', $rows->pluck('id'))->orderBy('id')->get(['parent_id', 'key', ...$fields])
            ->groupBy('parent_id')->map(static fn (object $these): array => $these->mapWithKeys(static fn (object $one): array => ['k'.$one->key => array_diff_key((array) $one, ['parent_id' => 1])])->all())->all();
        [$lines, $costs] = [$parts('fabric_freight_lines', self::OF_A_LINE), $parts('fabric_freight_costs', self::OF_A_COST)];

        return $rows->map(function (object $one) use ($lines, $costs, $currency): Consignment {
            [$company, $its, $bills] = [(int) $one->legal_entity_id, $lines[$one->id] ?? [], $costs[$one->id] ?? []];
            [$cost, $in] = $this->cost($company, (int) $one->connect_source_id, (string) $one->key, (array) $one, $its, $bills, $currency);

            return new Consignment($company, (int) $one->connect_source_id, (string) $one->source_name, (string) $one->key, (array) $one, $its, $bills, $in, $cost);
        })->all();
    }

    /** The same one with the last time that what it comes to was told otherwise: a bill that came late, a price that was mended. */
    public function withItsPast(Consignment $one): Consignment
    {
        if ((int) $one->told['revision'] < 2) {
            return $one;
        }

        $states = DB::table('fabric_records')->where('legal_entity_id', $one->company)->where('connect_source_id', $one->source)->where('dataset', 'freights')->where('key', $one->key)->where('is_gone', false)
            ->orderByDesc('seen_at')->orderByDesc('revision')->limit(30)->get(['body', 'seen_at']);
        $moved = null;
        $after = null;

        foreach ($states as $state) {
            $body = (array) json_decode((string) $state->body, true);
            [$lines, $costs] = self::joined(self::parts($body['freight_lines'] ?? []), self::parts($body['freight_costs'] ?? []), $one->with);
            $landed = $this->cost($one->company, $one->source, $one->key, $body + $one->told, $lines, $costs, $one->currency)[0]->landed;

            if ($after !== null && $landed->isAvailable() && $landed->decimal() !== $after['landed']->decimal()) {
                $moved = ['was' => $landed, 'is' => $after['landed'], 'since' => $after['at']];

                break;
            }

            $after = ['landed' => $landed, 'at' => (string) $state->seen_at];
        }

        return $moved === null || ! $moved['is']->isAvailable() ? $one : new Consignment($one->company, $one->source, $one->sourceName, $one->key, $one->told, $one->lines, $one->costs, $one->currency, $one->cost, $moved, $one->with, $one->twice);
    }

    /**
     * The same consignment told by two is one, and each knows its part of it: the supplier the prices, the forwarder the
     * bills. Of those that agree in what they carry the one with more bills stands, with the prices and the kinds of bills
     * that only another one tells. A kind that both tell is taken from it alone, and named.
     *
     * @param  list<Consignment>  $all
     * @return list<Consignment>
     */
    public function once(array $all, ?string $currency = null): array
    {
        [$by, $ids] = [[], array_fill_keys(array_map(static fn (Consignment $one): int => (int) $one->told['id'], $all), true)];

        // What was not asked for is only looked at for being told of here already, so that one consignment comes to the same from every side.
        foreach ([...$all, ...$this->alsoTold($all, $currency)] as $one) {
            $carries = array_map(self::carried(...), array_values($one->lines));
            sort($carries);
            // What says no number of a purchase proves nothing by carrying as much of the same.
            $isNamed = array_all($one->lines, static fn (array $line): bool => (string) $line['purchase_number'] !== '');
            // And one that was called off lends nothing to another that carries the same instead of it.
            $mark = $carries === [] || ! $isNamed || $one->isCalledOff() ? $one->source.'/'.$one->key : $one->company.'/'.implode(',', $carries).'/'.$one->told['mode'];
            $isTwin = isset($by[$mark]) && array_all($by[$mark], static fn (Consignment $was): bool => $was->source !== $one->source);

            if (! $isTwin && ! isset($ids[(int) $one->told['id']])) {
                continue;
            }

            // Two of one source are two, whatever they carry.
            $mark = $isTwin || ! isset($by[$mark]) ? $mark : $mark.'/'.$one->key;
            $by[$mark][] = $one;
        }

        return array_map(fn (array $these): Consignment => count($these) === 1 ? $these[0] : $this->join($these, $currency), array_values($by));
    }

    /**
     * Those that count for a sum, a price or a usual time. One that was called off is told as that, and is in none of them.
     *
     * @param  list<Consignment>  $some
     * @return list<Consignment>
     */
    public static function counted(array $some): array
    {
        return array_values(array_filter($some, static fn (Consignment $one): bool => ! $one->isCalledOff()));
    }

    /**
     * Every article once for each consignment that brought it, however many purchases of it were in there.
     *
     * @param  list<Consignment>  $some
     * @return list<array{its: array{at: string, thing: ?int, name: string, book: ?int}, one: Consignment, pieces: BigDecimal, landed: Metric, goods: Metric, each: Metric, each_arrived: ?Metric}>
     */
    public static function articles(array $some): array
    {
        $found = [];

        foreach (self::counted($some) as $one) {
            $by = $named = [];

            foreach ($one->lines as $key => $line) {
                $its = Articles::bySku([$one->company], $one->source, $line['sku']);
                $named[$its['at']] = $its;
                $by[$its['at']][$key] = new WayLine((string) $key, self::text($line['quantity'] ?? null), $one->cost->values[$key] ?? null, self::text($line['received'] ?? null));
            }

            foreach ($by as $at => $lines) {
                $found[] = ['its' => $named[$at], 'one' => $one, ...CostOfTheWay::together($lines, $one->cost, $one->currency, $one->told['state'] === 'received')];
            }
        }

        return $found;
    }

    /**
     * How much of the goods the way added, over the consignments whose goods have a price: the bills of the others stand
     * beside goods nobody knows the worth of, and make no share of these.
     *
     * @param  list<Consignment>  $some
     */
    public static function share(array $some, string $currency): Metric
    {
        $known = array_values(array_filter($some, static fn (Consignment $one): bool => $one->cost->goods->isAvailable() && $one->currency === $currency));

        if ($known === []) {
            return $some === [] ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        $sum = static fn (string $what): Metric => Metric::ok(array_reduce($known, static fn (Money $all, Consignment $one): Money => $one->cost->{$what}->money() === null ? $all : $all->plus($one->cost->{$what}->money()), Money::zero($currency)))
            ->asSureAs(...array_map(static fn (Consignment $one): Metric => $one->cost->{$what}, $known));
        $share = Proportion::of($sum('added'), $sum('goods'));
        $left = Said::of('enterprise_supply.share_without', ['n' => count($some) - count($known)]);

        return count($known) === count($some) ? $share : $share->doubted($left->in('en'), $left->in('ar'));
    }

    /**
     * Others that name a purchase these carry.
     *
     * @param  list<Consignment>  $all
     * @return list<Consignment>
     */
    private function alsoTold(array $all, ?string $currency): array
    {
        $numbers = array_values(array_unique(array_filter(array_merge(...array_map(static fn (Consignment $one): array => array_map(strval(...), array_column($one->lines, 'purchase_number')), $all)), static fn (string $one): bool => $one !== '')));

        if ($numbers === []) {
            return [];
        }

        $known = array_map(static fn (Consignment $one): int => (int) $one->told['id'], $all);

        return $this->of(array_values(array_unique(array_map(static fn (Consignment $one): int => $one->company, $all))), $currency, static fn (Builder $rows): Builder => $rows->whereNotIn('f.id', $known)
            ->whereExists(static fn (Builder $line): Builder => $line->selectRaw('1')->from('fabric_freight_lines as n')->whereColumn('n.parent_id', 'f.id')->whereColumn('n.legal_entity_id', 'f.legal_entity_id')->whereIn('n.purchase_number', $numbers)));
    }

    /** @param  non-empty-list<Consignment>  $these */
    private function join(array $these, ?string $currency): Consignment
    {
        usort($these, static fn (Consignment $one, Consignment $other): int => [count($other->costs), $one->source] <=> [count($one->costs), $other->source]);
        $main = array_shift($these);
        [$lines, $costs, $twice] = self::joined($main->lines, $main->costs, $these);
        [$cost, $in] = $this->cost($main->company, $main->source, $main->key, $main->told, $lines, $costs, $currency);

        return new Consignment($main->company, $main->source, $main->sourceName, $main->key, $main->told, $lines, $costs, $in, $cost, null, $these, $twice);
    }

    /**
     * What one tells, with what the others know beside it.
     *
     * @param  array<string, array<string, mixed>>  $lines
     * @param  array<string, array<string, mixed>>  $costs
     * @param  list<Consignment>  $with
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>, 2: list<string>}
     */
    private static function joined(array $lines, array $costs, array $with): array
    {
        $twice = [];

        foreach ($with as $other) {
            $left = $other->lines;

            foreach ($lines as $key => $line) {
                $at = array_find_key($left, static fn (array $its): bool => self::carried($its) === self::carried($line));
                $its = $at === null ? [] : $left[$at];
                unset($left[$at ?? '']);

                // A price and its currency are one saying.
                foreach (($line['unit_price'] ?? null) === null || ($line['currency'] ?? null) === null ? [['unit_price', 'currency'], ['weight_kg'], ['volume_m3'], ['received']] : [['weight_kg'], ['volume_m3'], ['received']] as $said) {
                    if ($its !== [] && array_any($said, static fn (string $one): bool => ($line[$one] ?? null) === null) && array_all($said, static fn (string $one): bool => $its[$one] !== null)) {
                        $line = [...$line, ...array_intersect_key($its, array_flip($said))];
                    }
                }

                $lines[$key] = $line;
            }

            $known = array_fill_keys(array_column($costs, 'kind'), true);

            foreach ($other->costs as $key => $cost) {
                isset($known[$cost['kind']]) ? $twice[$cost['kind']] = $cost['kind'] : $costs[$key.'@'.$other->source] = $cost;
            }
        }

        return [$lines, $costs, array_values($twice)];
    }

    /** @param  array<string, mixed>  $line */
    private static function carried(array $line): string
    {
        return mb_strtolower((string) ($line['sku'] ?? '')).'|'.($line['purchase_number'] ?? '').'|'.BigDecimal::of((string) ($line['quantity'] ?? '0'))->strippedOfTrailingZeros();
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, array<string, mixed>>  $lines
     * @param  array<string, array<string, mixed>>  $costs
     * @return array{0: WayTold, 1: string}
     */
    private function cost(int $company, int $source, string $key, array $told, array $lines, array $costs, ?string $currency): array
    {
        $day = (string) $told['booked_on'];
        $paidIn = array_values(array_unique(array_filter(array_map(static fn (array $one): string => trim((string) ($one['currency'] ?? '')), [...$lines, ...$costs]))));
        $to = $currency ?? $this->rates->ownOf($company);
        $isKnown = array_all($paidIn, fn (string $from): bool => $this->rates->turned($company, '1', $from, $to, $day) !== null);
        $to = ! $isKnown && count($paidIn) === 1 ? $paidIn[0] : $to;
        $goods = [];
        $bills = [];

        foreach ($lines as $its => $one) {
            $price = $this->rates->turned($company, self::times($one['unit_price'] ?? null, $one['quantity'] ?? null), $one['currency'] ?? null, $to, $day);
            $goods[] = new WayLine($its, self::text($one['quantity'] ?? null), $price, self::text($one['received'] ?? null), self::text($one['weight_kg'] ?? null), self::text($one['volume_m3'] ?? null));
        }

        foreach ($costs as $its => $one) {
            $rule = $this->rules->dividing($company, $one['kind'], $source, $key);
            $by = self::DIVIDED_BY[$one['by'] ?? ''] ?? null;
            // What was approved for this very consignment counts first, then what the bill says itself. Where it is silent, or names shares it does not give, the company's rule for all of its kind does.
            [$by, $shares] = ($rule['is_of_one'] ?? false) || $by === null || $by === BroughtIn::BY_SHARE ? [$rule['by'] ?? null, $rule['shares'] ?? []] : [$by, []];
            $bills[] = new WayCost($its, $one['kind'], self::word($one['kind'], 'en'), self::word($one['kind'], 'ar'), $this->rates->turned($company, self::text($one['amount'] ?? null), $one['currency'] ?? null, $to, $day),
                $one['is_recoverable'] ?? null, $one['is_in_stock_value'] ?? null, $by, $shares);
        }

        return [CostOfTheWay::of($goods, $bills, $to, $told['state'] === 'received'), $to];
    }

    private static function word(string $kind, string $locale): string
    {
        return (string) __('enterprise_supply.costs.'.$kind, [], $locale);
    }

    private static function times(mixed $price, mixed $quantity): ?string
    {
        return $price === null || $quantity === null ? null : (string) BigDecimal::of((string) $price)->multipliedBy((string) $quantity);
    }

    private static function text(mixed $one): ?string
    {
        return $one === null ? null : (string) $one;
    }

    /**
     * Parts as an earlier state keeps them.
     *
     * @param  array<array-key, array<string, mixed>>  $parts
     * @return array<string, array<string, mixed>>
     */
    private static function parts(array $parts): array
    {
        $found = [];

        foreach ($parts as $key => $one) {
            $found['k'.($one['key'] ?? $key)] = $one;
        }

        return $found;
    }
}
