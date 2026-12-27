<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What the articles in the stores lack, as the stores themselves tell it. What a store does not tell of an article is
 * neither there nor missing: a store that never speaks of weights has no article without a weight.
 */
final readonly class CatalogueGaps
{
    public const string NO_PICTURE = 'no_picture';

    public const string NO_WORDS = 'no_words';

    public const string NO_PRICE = 'no_price';

    public const string NO_SKU = 'no_sku';

    public const string NO_WEIGHT = 'no_weight';

    /** Its number stands on two articles of one store. */
    public const string SKU_TWICE = 'sku_twice';

    /** Two stores tell another bar code or another weight of one article: one of them is wrong, or it is not one article. */
    public const string UNLIKE = 'unlike';

    /** Nobody knows which article of the company it is, so it has no cost, no stock elsewhere and no second store. */
    public const string NOT_KNOWN = 'not_known';

    public const string EMPTY = 'empty';

    /** Kept from sight while pieces of it lie there. */
    public const string HIDDEN = 'hidden';

    public const string NOT_SOLD = 'not_sold';

    public const array KINDS = [self::SKU_TWICE, self::UNLIKE, self::NO_PRICE, self::NOT_KNOWN, self::EMPTY, self::HIDDEN, self::NO_PICTURE, self::NO_WORDS, self::NO_SKU, self::NO_WEIGHT, self::NOT_SOLD];

    public function __construct(private JoinsToThings $things) {}

    /**
     * @param  list<int>|null  $stores
     * @return array{all: int, live: int, gaps: array<string, int>, by: list<array{store: int, name: string, all: int, live: int, whole: int}>} without a gap no store can tell of
     */
    public function counts(MetricContext $context, ?array $stores = null): array
    {
        $rows = DB::query()->fromSub($this->listings($context, $stores), 'l')->groupBy('l.store', 'l.store_name')->orderBy('l.store_name')
            ->selectRaw('l.store, l.store_name, count(*) as number, count(*) filter (where l.is_live) as live, count(*) filter (where l.is_live and not ('.implode(' or ', array_map(static fn (string $one): string => 'coalesce(l.'.$one.', false)', array_diff(self::KINDS, [self::NOT_SOLD]))).')) as whole, '
                .implode(', ', array_map(static fn (string $one): string => "count(*) filter (where l.{$one}) as {$one}, count(l.{$one}) as {$one}_told", self::KINDS)))->get();
        $gaps = [];

        foreach (self::KINDS as $kind) {
            if ($rows->sum($kind.'_told') > 0) {
                $gaps[$kind] = (int) $rows->sum($kind);
            }
        }

        return [
            'all' => (int) $rows->sum('number'), 'live' => (int) $rows->sum('live'), 'gaps' => $gaps,
            'by' => $rows->map(static fn (stdClass $one): array => ['store' => (int) $one->store, 'name' => $one->store_name, 'all' => (int) $one->number, 'live' => (int) $one->live, 'whole' => (int) $one->whole])->all(),
        ];
    }

    /**
     * @param  list<int>|null  $stores
     * @return array{rows: list<stdClass>, all: int} those that lack most first
     */
    public function page(MetricContext $context, ?array $stores, ?string $kind, ?string $search, int $page, int $size): array
    {
        $kinds = $kind === null ? array_values(array_diff(self::KINDS, [self::NOT_SOLD, self::NO_WEIGHT])) : [$kind];
        $many = implode(' + ', array_map(static fn (string $one): string => "(l.{$one} is true)::int", self::KINDS));
        $rows = DB::query()->fromSub($this->listings($context, $stores), 'l')->whereRaw('('.implode(' or ', array_map(static fn (string $one): string => "l.{$one}", $kinds)).')')
            ->when($search !== null, static fn (Builder $its): Builder => $its->where(static fn (Builder $any): Builder => $any->where('l.name', 'ilike', '%'.addcslashes((string) $search, '%_\\').'%')->orWhere('l.sku', $search)));

        return ['all' => (clone $rows)->count(), 'rows' => $rows->orderByRaw("({$many}) desc, l.name, l.id")->forPage($page, $size)->selectRaw('l.*')->get()->all()];
    }

    /** @param  list<int>|null  $stores */
    private function listings(MetricContext $context, ?array $stores): Builder
    {
        $how = $this->things->how('article', 'listings');
        [$key, $joins] = [$how['key'] ?? 'null::bigint', implode(' ', array_column($how['joins'] ?? [], 'sql'))];
        $companies = $context->entityIds ?: [0];
        $unlike = $how === null ? 'false' : 'a.article is not null';
        $sold = FactSource::query(ToldSources::STORE_LINES, $context)->whereNotNull('f.product_key')->selectRaw("distinct f.connect_source_id as store, f.product_key, coalesce(f.variant_key, '') as variant");
        // What a store never says of any of its articles it cannot be missing on one of them.
        $tells = static fn (string $what): string => "case when bool_or({$what} is not null) over (partition by f.connect_source_id) then";

        // Where a store has several sizes of an article they may well weigh differently, so only one of each store is laid beside another.
        $apart = $how === null ? null : DB::query()->fromRaw('fabric_listings as f '.$joins)->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.state', '<>', 'ended')->whereRaw("{$key} is not null")->groupByRaw('1')
            ->havingRaw('count(distinct f.connect_source_id) > 1 and count(*) = count(distinct f.connect_source_id) and (min(f.barcode) <> max(f.barcode) or min(f.weight_grams) <> max(f.weight_grams))')->selectRaw("{$key} as article");

        return DB::query()->fromRaw('fabric_listings as f '.$joins)->join('connect_sources as its', 'its.id', '=', 'f.connect_source_id')
            ->leftJoinSub($sold, 's', static fn ($on) => $on->on('s.store', '=', 'f.connect_source_id')->on('s.product_key', '=', 'f.product_key')->whereRaw("s.variant in ('', coalesce(f.variant_key, ''))"))
            ->when($apart !== null, static fn (Builder $its): Builder => $its->leftJoinSub($apart, 'a', static fn ($on) => $on->whereRaw("a.article = {$key}")))
            ->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.state', '<>', 'ended')->when($stores !== null, static fn (Builder $its): Builder => $its->whereIn('f.connect_source_id', $stores))
            ->selectRaw("distinct on (f.id) f.id, f.legal_entity_id as company, f.connect_source_id as store, its.name as store_name, coalesce(f.name, f.sku, f.key) as name, f.sku, f.state, f.state = 'live' as is_live, {$key} as article,
                {$tells('f.has_picture')} f.has_picture is false end as no_picture, {$tells('f.has_words')} f.has_words is false end as no_words, {$tells('f.price')} f.state = 'live' and coalesce(f.price, 0) = 0 end as no_price,
                {$tells('f.sku')} f.sku is null end as no_sku, {$tells('f.weight_grams')} f.weight_grams is null end as no_weight, f.sku is not null and count(*) filter (where f.sku is not null) over (partition by f.connect_source_id, f.sku) > 1 as sku_twice,
                {$unlike} as unlike,
                {$key} is null as not_known, {$tells('f.stock')} f.state = 'live' and f.stock <= 0 end as empty, {$tells('f.stock')} f.state in ('hidden', 'draft') and f.stock > 0 end as hidden, f.state = 'live' and s.store is null as not_sold")
            ->orderBy('f.id');
    }
}
