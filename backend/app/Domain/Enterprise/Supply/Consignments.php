<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Intelligence\Economics\BroughtIn;
use App\Domain\Intelligence\Supply\CostOfTheWay;
use App\Domain\Intelligence\Supply\WayCost;
use App\Domain\Intelligence\Supply\WayLine;
use App\Domain\Intelligence\Supply\WayTold;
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
            $landed = $this->cost($one->company, $one->source, $one->key, $body + $one->told, self::parts($body['freight_lines'] ?? []), self::parts($body['freight_costs'] ?? []), $one->currency)[0]->landed;

            if ($after !== null && $landed->isAvailable() && $landed->decimal() !== $after['landed']->decimal()) {
                $moved = ['was' => $landed, 'is' => $after['landed'], 'since' => $after['at']];

                break;
            }

            $after = ['landed' => $landed, 'at' => (string) $state->seen_at];
        }

        return $moved === null || ! $moved['is']->isAvailable() ? $one : new Consignment($one->company, $one->source, $one->sourceName, $one->key, $one->told, $one->lines, $one->costs, $one->currency, $one->cost, $moved);
    }

    /**
     * The same consignment told by the supplier and by the store is one. Of two that agree in what they carry the one
     * with more bills counts, and the other is only named.
     *
     * @param  list<Consignment>  $all
     * @return list<Consignment>
     */
    public static function once(array $all): array
    {
        $by = [];

        foreach ($all as $one) {
            $carries = array_map(static fn (array $line): string => mb_strtolower((string) $line['sku']).'|'.$line['purchase_number'].'|'.BigDecimal::of((string) $line['quantity'])->strippedOfTrailingZeros(), array_values($one->lines));
            sort($carries);
            // What says no number of a purchase proves nothing by carrying as much of the same.
            $isNamed = array_all($one->lines, static fn (array $line): bool => (string) $line['purchase_number'] !== '');
            $mark = $carries === [] || ! $isNamed ? $one->source.'/'.$one->key : $one->company.'/'.implode(',', $carries).'/'.$one->told['mode'];
            $was = $by[$mark] ?? null;

            if ($was === null || ($was->source !== $one->source && count($one->costs) > count($was->costs))) {
                $by[$mark] = $one;
            } elseif ($was->source === $one->source) {
                $by[$mark.'/'.$one->key] = $one;
            }
        }

        return array_values($by);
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
