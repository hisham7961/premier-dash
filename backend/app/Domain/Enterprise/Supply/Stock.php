<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Legal\EntityBooks;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What lies where, out of the books and out of the counts of connected stores: each origin's last count, and never two of
 * them added. Goods that both know are the ones of whoever is believed for stock, and the other count stands beside them.
 */
final readonly class Stock
{
    /** An older count says what was there and not what is. */
    public const HOLDS_FOR = 14;

    public function __construct(private Authorities $authorities) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  bool  $withBooks  the reader may see the stock of the books
     * @return list<Lying>
     */
    public function of(array $companies, bool $withBooks): array
    {
        sort($companies);

        return ReadOnce::of('stock of '.implode(',', $companies).($withBooks ? ' with books' : ''), function () use ($companies, $withBooks): array {
            $told = $this->told($companies);
            $found = [];

            foreach ($companies as $company) {
                $counted = array_values(array_filter($told, static fn (Lying $one): bool => $one->company === $company));
                $books = $withBooks ? $this->inTheBooks($company) : [];
                $believed = $this->authorities->for($company, 'stock', BusinessTime::today()->toDateString())?->origins() ?? [];
                $areBelieved = $books !== [] && array_any($believed, static fn (string $one): bool => str_starts_with($one, 'odoo:'));
                $knownBy = static fn (array $these): array => array_fill_keys(array_map(static fn (Lying $one): string => $one->article, $these), true);
                $inBoth = array_intersect_key($knownBy($books), $knownBy(array_filter($counted, static fn (Lying $one): bool => $one->storeKind === 'own')));

                foreach ([...$books, ...$counted] as $one) {
                    $isTwice = isset($inBoth[$one->article]) && ($one->isOfTheBooks() ? ! $areBelieved : $areBelieved && $one->storeKind === 'own');
                    $found[] = $isTwice ? $one->asSecond() : $one;
                }
            }

            return $found;
        });
    }

    /** @return bool whether a store of this name was ever counted, or stands in the books of the company */
    public static function knowsStore(int $company, string $store): bool
    {
        [$origin, $key] = explode('/', $store, 2) + [1 => ''];
        [$kind, $number] = explode(':', $origin, 2) + [1 => ''];

        if (! ctype_digit($number) || strlen($number) > 17 || $key === '') {
            return false;
        }

        return match ($kind) {
            'source' => DB::table('fabric_stock')->where('legal_entity_id', $company)->where('connect_source_id', (int) $number)->where('place_key', $key)->exists(),
            'odoo' => ctype_digit($key) && strlen($key) < 18 && DB::table('warehouses')->whereIn('company_id', self::booksOf($company))->where('odoo_connection_id', (int) $number)->where('id', (int) $key)->exists(),
            default => false,
        };
    }

    /** @return list<int> */
    public static function booksOf(int $company): array
    {
        return EntityBooks::verifiedCompanies(LegalEntity::query()->findOrFail($company));
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<Lying>
     */
    private function told(array $companies): array
    {
        $rows = DB::table('fabric_stock as f')->join('connect_sources as s', 's.id', '=', 'f.connect_source_id')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')
            ->joinSub(DB::table('fabric_stock')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->where('on_day', '<=', BusinessTime::today()->toDateString())->groupBy('connect_source_id')->selectRaw('connect_source_id, max(on_day) as on_day'), 'last',
                static fn (object $on): object => $on->on('last.connect_source_id', '=', 'f.connect_source_id')->on('last.on_day', '=', 'f.on_day'))
            ->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 'f.connect_source_id')
                ->whereRaw('l.key = '.Keys::sql('product', 'stock', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->selectRaw('f.legal_entity_id as company, f.connect_source_id as source, s.name as source_name, f.place_key, f.place_name, f.place_kind, f.product_key, f.sku, f.barcode, f.lot, f.expires_on::text as expires_on, f.unit, f.on_hand, f.free, f.reserved,
                f.damaged, f.coming, f.unit_value, f.currency, f.on_day::text as on_day, '.Keys::sql('product', 'stock', 'f').' as called, l.fabric_entity_id as thing')->orderBy('f.id')->get();
        $names = DB::table('fabric_entities')->whereIn('legal_entity_id', $companies)->whereIn('id', $rows->pluck('thing')->filter()->unique())->pluck('name', 'id');
        $books = self::booksOfThings($companies, $rows->pluck('thing')->filter()->unique()->all());

        return $rows->map(static fn (object $one): Lying => new Lying(
            (int) $one->company, 'source:'.$one->source, (string) $one->source_name, 'source:'.$one->source.'/'.$one->place_key, (string) ($one->place_name ?? $one->place_key), $one->place_kind ?? 'own',
            $one->thing === null ? $one->source.':'.$one->called : 'thing:'.$one->thing, $one->thing === null ? null : (int) $one->thing, isset($books[$one->thing]) ? (int) $books[$one->thing]->book : null,
            (string) ($names[$one->thing] ?? $one->sku ?? $one->product_key ?? $one->barcode), $one->sku, $one->lot, $one->expires_on, (string) $one->on_hand, $one->free === null ? null : (string) $one->free,
            $one->reserved === null ? null : (string) $one->reserved, $one->damaged === null ? null : (string) $one->damaged, $one->coming === null ? null : (string) $one->coming, $one->unit,
            ...self::worth($one, $books[$one->thing] ?? null), ...['on' => (string) $one->on_day],
        ))->filter(static fn (Lying $one): bool => $one->onHand !== '')->values()->all();
    }

    /** @return array{value: ?string, currency: ?string} what the store says a piece is worth, else what the same article costs in the books */
    private static function worth(object $told, ?object $book): array
    {
        [$value, $currency] = $told->unit_value === null || $told->currency === null ? [$book?->value, $book?->currency] : [$told->unit_value, $told->currency];

        return ['value' => $value === null || $currency === null ? null : (string) $value, 'currency' => $currency === null ? null : trim((string) $currency)];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<int>  $things
     * @return array<int, object> the article of the books by the thing, with what a piece costs there where it is one article
     */
    private static function booksOfThings(array $companies, array $things): array
    {
        return $things === [] ? [] : DB::table('fabric_entity_links as b')->join('products as p', static fn (object $on): object => $on->whereRaw("b.origin = 'odoo:' || p.odoo_connection_id")->whereRaw('b.key = p.odoo_id::text')->whereNull('p.removed_at'))
            ->whereIn('b.legal_entity_id', $companies)->whereIn('b.fabric_entity_id', $things)->whereNull('b.connect_source_id')->where('b.state', 'linked')->whereNull('b.valid_to')->groupBy('b.fabric_entity_id')->selectRaw('b.fabric_entity_id as thing, min(p.id) as book, case when count(*) = 1 then max(nullif(p.standard_price, 0))::text end as value, max(p.currency_code) as currency')->get()->keyBy('thing')->all();
    }

    /** @return list<Lying> */
    private function inTheBooks(int $company): array
    {
        $books = self::booksOf($company);

        if ($books === []) {
            return [];
        }

        $rows = DB::table('inventory_balances as b')->join('inventory_locations as w', 'w.id', '=', 'b.inventory_location_id')->join('products as p', 'p.id', '=', 'b.product_id')
            ->leftJoin('inventory_lots as l', static fn (object $on): object => $on->on('l.id', '=', 'b.inventory_lot_id')->whereNull('l.removed_at'))->leftJoin('warehouses as h', 'h.id', '=', 'b.warehouse_id')
            ->whereIn('b.company_id', $books)->whereNull('b.removed_at')->where('b.location_usage', 'internal')
            ->groupBy('b.odoo_connection_id', 'b.warehouse_id', 'h.name', 'p.id', 'l.id')->havingRaw('sum(b.quantity) <> 0')->orderBy('p.id')->orderBy('l.id')
            ->selectRaw('b.odoo_connection_id as account, b.warehouse_id as store, h.name as store_name, p.id as book, p.odoo_id, p.name, p.default_code, p.uom_name, p.standard_price, p.currency_code, l.name as lot, l.expiration_date::date::text as expires_on,
                sum(b.quantity) as on_hand, sum(b.available_quantity) as free, sum(b.reserved_quantity) as reserved, max(b.synced_at)::date::text as on_day')->get();
        $things = DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('kind', 'product')->whereNull('connect_source_id')->where('state', 'linked')->whereNull('valid_to')
            ->selectRaw("origin || ':' || key as at, fabric_entity_id as thing")->pluck('thing', 'at');
        $today = CarbonImmutable::now()->toDateString();

        return $rows->map(static function (object $one) use ($company, $things, $today): Lying {
            $thing = $things["odoo:{$one->account}:{$one->odoo_id}"] ?? null;

            return new Lying($company, 'odoo:'.$one->account, 'Odoo', 'odoo:'.$one->account.'/'.($one->store ?? 0), (string) ($one->store_name ?? 'Odoo'), 'own', $thing === null ? 'book:'.$one->book : 'thing:'.$thing, $thing === null ? null : (int) $thing, (int) $one->book,
                (string) $one->name, $one->default_code, $one->lot, $one->expires_on, (string) $one->on_hand, $one->free === null ? null : (string) $one->free, $one->reserved === null ? null : (string) $one->reserved, null, null, $one->uom_name,
                $one->standard_price === null || BigDecimal::of($one->standard_price)->isZero() ? null : (string) $one->standard_price, $one->currency_code === null ? null : trim($one->currency_code), (string) ($one->on_day ?? $today));
        })->all();
    }
}
