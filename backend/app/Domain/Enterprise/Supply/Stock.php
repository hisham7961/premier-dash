<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Intelligence\Reorder\KeptOnAShelf;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What lies where, out of the books and out of the counts of connected stores: each store's last count that was read to its
 * end, and never two of them added. Goods that both know are the ones of whoever is believed for stock, and the other count stands beside them.
 */
final readonly class Stock
{
    /** An older count says what was there and not what is. */
    public const HOLDS_FOR = 14;

    /** A kind of defect that says something of the whole lot: a broken or a missing piece says nothing of the others. */
    private const UNSAFE = ['faulty'];

    public function __construct(private Authorities $authorities, private SaysHowFarItIsRead $reach, private ProvenanceLine $provenance) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  bool  $withBooks  the reader may see the stock of the books
     * @return list<Lying>
     */
    public function of(array $companies, bool $withBooks): array
    {
        sort($companies);

        return ReadOnce::of('stock of '.implode(',', $companies).($withBooks ? ' with books' : ''), function () use ($companies, $withBooks): array {
            [$told, $doubted] = [$this->told($companies), self::doubted($companies)];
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
                    $isDoubted = array_intersect($doubted[$one->company.'|'.mb_strtolower((string) $one->lot)] ?? [], ['book:'.$one->book, 'sku:'.mb_strtolower((string) $one->sku)]) !== [];
                    $found[] = $isTwice || $isDoubted ? $one->with(['isSecond' => $isTwice, 'isDoubted' => $isDoubted]) : $one;
                }
            }

            return $found;
        });
    }

    /**
     * Articles that lay somewhere and are not there any more: a store that was counted without them, or the books without a
     * piece of them. No row says so, and no row is no reason to be silent about them.
     *
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $articles  as `Lying` names them
     * @return list<Lying> each with nothing in store, on the day of the count that no longer has it
     */
    public function goneOf(array $companies, bool $withBooks, array $articles): array
    {
        if ($articles === []) {
            return [];
        }

        $called = Keys::sql('product', 'stock', 'f');
        $rows = DB::table('fabric_stock as f')->joinSub($this->lastCounts($companies), 'last', static fn (object $on): object => $on->on('last.legal_entity_id', '=', 'f.legal_entity_id')->on('last.connect_source_id', '=', 'f.connect_source_id')->on('last.place_key', '=', 'f.place_key')->on('last.on_day', '>', 'f.on_day'))
            ->join('connect_sources as s', 's.id', '=', 'f.connect_source_id')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.on_day', '>=', BusinessTime::today()->subDays(Pace::DAYS)->toDateString())->where('f.on_hand', '>', 0)
            ->leftJoin('fabric_entity_links as l', self::link(...))->leftJoin('fabric_entities as e', 'e.id', '=', 'l.fabric_entity_id')
            ->groupByRaw("f.legal_entity_id, f.connect_source_id, s.name, f.place_key, {$called}, l.fabric_entity_id")
            ->selectRaw("f.legal_entity_id as company, f.connect_source_id as source, s.name as source_name, f.place_key, max(coalesce(f.place_name, f.place_key)) as place_name, max(coalesce(f.place_kind, 'own')) as place_kind, {$called} as called, l.fabric_entity_id as thing,
                max(coalesce(e.name, f.sku, f.product_key, f.barcode)) as name, max(f.sku) as sku, max(last.on_day)::text as on_day")->get();
        $found = [];

        foreach ($rows as $one) {
            $at = $one->thing === null ? $one->source.':'.$one->called : 'thing:'.$one->thing;
            $found[] = new Lying((int) $one->company, 'source:'.$one->source, (string) $one->source_name, 'source:'.$one->source.'/'.$one->place_key, (string) $one->place_name, (string) $one->place_kind, $at, $one->thing === null ? null : (int) $one->thing, null,
                (string) $one->name, $one->sku, null, null, '0', '0', null, null, null, null, null, null, (string) $one->on_day);
        }

        return array_values(array_filter([...$found, ...($withBooks ? $this->goneOfTheBooks($companies, $articles) : [])], static fn (Lying $one): bool => $one->isSold() && in_array($one->article, $articles, true)));
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $articles
     * @return list<Lying>
     */
    private function goneOfTheBooks(array $companies, array $articles): array
    {
        $of = static fn (string $kind): array => array_map(static fn (string $one): int => (int) substr($one, strlen($kind)), array_values(array_filter($articles, static fn (string $one): bool => str_starts_with($one, $kind))));
        $things = array_map(static fn (object $one): int => (int) $one->book, self::booksOfThings($companies, $of('thing:')));
        // A service was never in store, so none of it is missing there.
        $kept = KeptOnAShelf::among(array_values(array_unique([...$of('book:'), ...$things])));
        $found = [];

        foreach ($kept === [] ? [] : $companies as $company) {
            $books = self::booksOf($company);
            $on = $books === [] ? null : $this->readOn($books);

            foreach ($books === [] ? [] : DB::table('products as p')->whereIn('p.id', $kept)->whereExists(static fn (object $any): object => $any->selectRaw('1')->from('inventory_movements as m')->whereColumn('m.product_id', 'p.id')->whereIn('m.company_id', $books)->whereNull('m.removed_at'))
                ->get(['p.id', 'p.name', 'p.default_code', 'p.odoo_connection_id']) as $one) {
                $thing = array_search((int) $one->id, $things, true);
                $found[] = new Lying($company, 'odoo:'.$one->odoo_connection_id, 'Odoo', 'odoo:'.$one->odoo_connection_id.'/0', 'Odoo', 'own', $thing === false ? 'book:'.$one->id : 'thing:'.$thing, $thing === false ? null : $thing, (int) $one->id, (string) $one->name, $one->default_code,
                    null, null, '0', '0', null, null, null, null, null, null, $on ?? BusinessTime::today()->toDateString());
            }
        }

        return $found;
    }

    /**
     * From when to when a lot can have lain in the stores of its source, by their counts: from the last count of a store
     * that did not have it to the first later one that no longer has it, or to today.
     *
     * @return array{first: string, last: string, from: string, to: string, is_begun: bool, is_gone: bool, most: string, now: string}|null null where it was never counted
     */
    public function courseOf(Lying $lot): ?array
    {
        [$source, $today] = [(int) substr($lot->origin, 7), BusinessTime::today()->toDateString()];
        $counts = DB::table('fabric_stock as f')->joinSub($this->lastCounts([$lot->company]), 'last', static fn (object $on): object => $on->on('last.connect_source_id', '=', 'f.connect_source_id')->on('last.place_key', '=', 'f.place_key')->on('f.on_day', '<=', 'last.on_day'))
            ->where('f.legal_entity_id', $lot->company)->where('f.connect_source_id', $source)->whereNull('f.gone_at')->groupByRaw("f.place_key, f.on_day, lower(btrim(coalesce(f.unit, '')))")->orderBy('f.on_day')
            ->selectRaw("f.place_key, f.on_day::text as day, lower(btrim(coalesce(f.unit, ''))) as unit, coalesce(sum(f.on_hand) filter (where lower(f.lot) = lower(?) and lower(f.sku) is not distinct from lower(?)), 0) as pieces", [$lot->lot, $lot->sku])->get()->groupBy('day');
        $units = Units::of($lot->book === null ? [] : [$lot->book]);
        [$its, $lies, $most] = [[], [], BigDecimal::zero()];
        $all = static fn (array $some): BigDecimal => array_reduce($some, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());

        foreach ($counts as $day => $stores) {
            foreach ($stores->groupBy('place_key') as $store => $rows) {
                $pieces = $all($rows->map(static fn (object $one): BigDecimal => BigDecimal::of((string) $one->pieces)->multipliedBy($units->holds($one->unit, $lot->book) ?? 1))->all());
                $was = $its[$store] ?? ['before' => null, 'first' => null, 'last' => null, 'after' => null];
                $its[$store] = match (true) {
                    $pieces->isPositive() => [...$was, 'first' => $was['first'] ?? $day, 'last' => $day, 'after' => null],
                    $was['first'] === null => [...$was, 'before' => $day],
                    default => [...$was, 'after' => $was['after'] ?? $day],
                };
                $lies[$store] = $pieces;
            }

            $most = BigDecimal::max($most, $all($lies));
        }

        $its = array_filter($its, static fn (array $one): bool => $one['first'] !== null);

        return $its === [] ? null : [
            'first' => min(array_column($its, 'first')), 'last' => max(array_column($its, 'last')), 'from' => min(array_map(static fn (array $one): string => $one['before'] ?? $one['first'], $its)), 'to' => max(array_map(static fn (array $one): string => $one['after'] ?? $today, $its)),
            'is_begun' => array_all($its, static fn (array $one): bool => $one['before'] !== null), 'is_gone' => array_all($its, static fn (array $one): bool => $one['after'] !== null),
            'most' => (string) $most, 'now' => (string) $all($lies),
        ];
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
            ->joinSub($this->lastCounts($companies), 'last', static fn (object $on): object => $on->on('last.legal_entity_id', '=', 'f.legal_entity_id')->on('last.connect_source_id', '=', 'f.connect_source_id')->on('last.place_key', '=', 'f.place_key')->on('last.on_day', '=', 'f.on_day'))
            ->leftJoin('fabric_entity_links as l', self::link(...))
            ->selectRaw('f.legal_entity_id as company, f.connect_source_id as source, s.name as source_name, f.place_key, f.place_name, f.place_kind, f.product_key, f.sku, f.barcode, f.lot, f.expires_on::text as expires_on, f.unit, f.on_hand, f.free, f.reserved,
                f.damaged, f.coming, f.unit_value, f.currency, f.on_day::text as on_day, '.Keys::sql('product', 'stock', 'f').' as called, l.fabric_entity_id as thing')->orderBy('f.id')->get();
        $names = DB::table('fabric_entities')->whereIn('legal_entity_id', $companies)->whereIn('id', $rows->pluck('thing')->filter()->unique())->pluck('name', 'id');
        $books = self::booksOfThings($companies, $rows->pluck('thing')->filter()->unique()->all());
        $units = Units::of(array_values(array_map(static fn (object $one): int => (int) $one->book, $books)));
        $found = [];

        foreach ($rows as $one) {
            if ($one->on_hand === null) {
                continue;
            }

            $book = $books[$one->thing] ?? null;
            $holds = $units->holds($one->unit, $book === null ? null : (int) $book->book);
            $lying = new Lying(
                (int) $one->company, 'source:'.$one->source, (string) $one->source_name, 'source:'.$one->source.'/'.$one->place_key, (string) ($one->place_name ?? $one->place_key), $one->place_kind ?? 'own',
                $one->thing === null ? $one->source.':'.$one->called : 'thing:'.$one->thing, $one->thing === null ? null : (int) $one->thing, $book === null ? null : (int) $book->book,
                (string) ($names[$one->thing] ?? $one->sku ?? $one->product_key ?? $one->barcode), $one->sku, $one->lot, $one->expires_on, (string) $one->on_hand, $one->free === null ? null : (string) $one->free,
                $one->reserved === null ? null : (string) $one->reserved, $one->damaged === null ? null : (string) $one->damaged, $one->coming === null ? null : (string) $one->coming, $one->unit,
                ...self::worth($one, $holds === null ? null : $book, $holds), ...['on' => (string) $one->on_day],
            );
            $found[] = $holds === null ? $lying->with(['article' => $lying->article.' in '.Units::word($one->unit), 'apartFrom' => $lying->article, 'name' => $lying->name.' ('.trim((string) $one->unit).')']) : ($holds->isEqualTo(1) ? $lying : self::inItsOwnUnit($lying, $holds));
        }

        return $found;
    }

    /** Ten cartons of 24 are 240 pieces, and a carton at 24 is a piece at one. */
    private static function inItsOwnUnit(Lying $one, BigDecimal $holds): Lying
    {
        $times = static fn (?string $some): ?string => $some === null ? null : (string) BigDecimal::of($some)->multipliedBy($holds)->toScale(6, RoundingMode::HalfUp)->strippedOfTrailingZeros();

        return $one->with([...array_map($times, ['onHand' => $one->onHand, 'free' => $one->free, 'reserved' => $one->reserved, 'damaged' => $one->damaged, 'coming' => $one->coming]), 'unit' => null]);
    }

    /**
     * The last day each store was counted, by the last reading of its source that came to its end. Where none did yet, what
     * is there is told, and the coverage says that nothing was read whole.
     *
     * @param  non-empty-list<int>  $companies
     */
    private function lastCounts(array $companies): Builder
    {
        $read = array_filter($this->reach->of($companies, 'stock'), static fn (Reach $one): bool => $one->readOn !== null);
        $whole = $read === [] ? "date 'infinity'" : '(case connect_source_id '.implode(' ', array_map(static fn (Reach $one): string => "when {$one->source} then date '".CarbonImmutable::parse((string) $one->readOn)->toDateString()."'", $read))." else date 'infinity' end)";

        return DB::table('fabric_stock')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->where('on_day', '<=', BusinessTime::today()->toDateString())->groupBy('legal_entity_id', 'connect_source_id', 'place_key')
            ->selectRaw("legal_entity_id, connect_source_id, place_key, coalesce(max(on_day) filter (where on_day <= {$whole}), max(on_day)) as on_day");
    }

    private static function link(object $on): object
    {
        return $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 'f.connect_source_id')->whereRaw('l.key = '.Keys::sql('product', 'stock', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to');
    }

    /** @param  list<int>  $books  @return ?string the day the books were last read, by the account that is furthest behind */
    private function readOn(array $books): ?string
    {
        $at = $this->provenance->dataAsOf($books);

        return $at === null ? null : BusinessTime::dayOf($at);
    }

    /**
     * Lots somebody has doubts about: named in a case that is not over, or told as faulty.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, list<string>> by company and lot, the articles it is said of
     */
    private static function doubted(array $companies): array
    {
        $over = [ProductSafetyVocabulary::RECALL_CLOSED, ProductSafetyVocabulary::RECALL_NOT_NEEDED];
        $cases = DB::table('product_recall_batches as b')->join('product_recalls as r', 'r.id', '=', 'b.product_recall_id')->whereIn('r.legal_entity_id', $companies)->whereNotIn('r.state', $over)
            ->selectRaw("r.legal_entity_id || '|' || lower(b.batch) as lot, 'book:' || r.product_id as article");
        $told = DB::table('fabric_defects')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereNotNull('lot')->whereNotNull('sku')->whereIn('kind', self::UNSAFE)->where('on_day', '>=', BusinessTime::today()->subYear()->toDateString())
            ->selectRaw("legal_entity_id || '|' || lower(lot) as lot, 'sku:' || lower(sku) as article")->distinct();
        $found = [];

        foreach ($cases->unionAll($told)->get() as $one) {
            $found[$one->lot][] = $one->article;
        }

        return $found;
    }

    /** @return array{value: ?string, currency: ?string} what the store says a piece is worth, else what the same article costs in the books */
    private static function worth(object $told, ?object $book, ?BigDecimal $holds): array
    {
        // What a store says is for one of the unit it counts in.
        [$value, $currency] = $told->unit_value === null || $told->currency === null ? [$book?->value, $book?->currency] : [BigDecimal::of($told->unit_value)->dividedBy($holds ?? 1, 6, RoundingMode::HalfUp), $told->currency];

        return ['value' => $value === null || $currency === null ? null : (string) $value, 'currency' => $currency === null ? null : trim((string) $currency)];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<int>  $things
     * @return array<int, object> the article of the books by the thing, with what a piece costs there where it is one article
     */
    public static function booksOfThings(array $companies, array $things): array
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
        // The books say nothing of when a line was looked at last: they stand as they were read.
        [$today, $read] = [BusinessTime::today()->toDateString(), $this->readOn($books)];

        return $rows->map(static function (object $one) use ($company, $things, $today, $read): Lying {
            $thing = $things["odoo:{$one->account}:{$one->odoo_id}"] ?? null;

            return new Lying($company, 'odoo:'.$one->account, 'Odoo', 'odoo:'.$one->account.'/'.($one->store ?? 0), (string) ($one->store_name ?? 'Odoo'), 'own', $thing === null ? 'book:'.$one->book : 'thing:'.$thing, $thing === null ? null : (int) $thing, (int) $one->book,
                (string) $one->name, $one->default_code, $one->lot, $one->expires_on, (string) $one->on_hand, $one->free === null ? null : (string) $one->free, $one->reserved === null ? null : (string) $one->reserved, null, null, $one->uom_name,
                $one->standard_price === null || BigDecimal::of($one->standard_price)->isZero() ? null : (string) $one->standard_price, $one->currency_code === null ? null : trim($one->currency_code), (string) ($read ?? $one->on_day ?? $today));
        })->all();
    }
}
