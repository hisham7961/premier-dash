<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Fabric\Identity\Keys;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;
use App\Models\EnterpriseTerm;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * An agreed list of prices. It comes out of a table that was brought in as a file and is kept with the term as it stood that
 * day: the same table brought in again with other prices is a new agreement or none, and changes nothing that was verified.
 */
final class PriceTable
{
    public const int MOST = 20_000;

    /** @return list<array{value: int, title: string}> the tables of prices of a company */
    public static function toChoose(LegalEntity $company): array
    {
        return ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->where('kind', 'table')
            ->whereExists(static fn (object $its): object => $its->from('fabric_listings as f')->whereColumn('f.connect_source_id', 'connect_sources.id')->whereColumn('f.legal_entity_id', 'connect_sources.legal_entity_id')->whereNull('f.gone_at')->whereNotNull('f.price'))
            ->orderBy('name')->get(['id', 'name'])->map(static fn (ConnectSource $one): array => ['value' => (int) $one->id, 'title' => $one->name])->all();
    }

    public function takeFrom(EnterpriseTerm $term, int $source): void
    {
        $company = (int) $term->legal_entity_id;
        ConnectSource::query()->where('legal_entity_id', $company)->where('state', ConnectSource::GIVEN)->where('kind', 'table')->whereKey($source)->exists() || throw new NotAgreed(['no_such_table']);
        $rows = static fn (): object => DB::table('fabric_listings as f')->where('f.legal_entity_id', $company)->where('f.connect_source_id', $source)->whereNull('f.gone_at')->whereNotNull('f.price');
        $currency = $term->body['currency'] ?? throw new NotAgreed(['lacks_currency']);
        $number = $rows()->count();
        $number > 0 || throw new NotAgreed(['an_empty_table']);
        $number <= self::MOST || throw new NotAgreed(['too_long_a_table']);
        $rows()->where(static fn (object $any): object => $any->whereNull('f.currency')->orWhere('f.currency', '<>', $currency))->doesntExist() || throw new NotAgreed(['table_in_another_currency']);
        DB::table('enterprise_term_prices')->where('legal_entity_id', $company)->where('enterprise_term_id', $term->id)->delete();
        DB::table('enterprise_term_prices')->insertUsing(['legal_entity_id', 'enterprise_term_id', 'line', 'connect_source_id', 'article_key', 'sku', 'name', 'price', 'currency'], $rows()->orderBy('f.id')
            ->selectRaw("f.legal_entity_id, {$term->id}, row_number() over (order by f.id), f.connect_source_id, ".Keys::sql('product', 'listings', 'f').", nullif(left(btrim(f.sku), 190), ''), left(f.name, 500), f.price, trim(f.currency)"));
    }

    /** How many of its prices are in the currency the term speaks in: those of a table in another one are no prices of it. */
    public static function count(EnterpriseTerm $term): int
    {
        return $term->prices()->where('currency', $term->body['currency'] ?? '')->count();
    }

    /** Another one as soon as a line of it is. */
    public static function markOf(EnterpriseTerm $term): ?string
    {
        return $term->kind !== EnterpriseTerm::PRICE_LIST ? null : DB::table('enterprise_term_prices')->where('legal_entity_id', $term->legal_entity_id)->where('enterprise_term_id', $term->id)
            ->selectRaw("md5(string_agg(line || '|' || coalesce(article_key, '') || '|' || coalesce(sku, '') || '|' || from_pieces || '|' || price || currency, ';' order by line)) as mark")->value('mark');
    }

    /**
     * The agreed price for one piece, by the article as orders name it and, where nothing links the two, by its code.
     *
     * @return array<string, list<array{from: string, price: string}>> the largest quantity first
     */
    public static function of(EnterpriseTerm $term): array
    {
        return ReadOnce::of("prices of term {$term->id}", static function () use ($term): array {
            $prices = [];
            $rows = DB::table('enterprise_term_prices as p')->where('p.legal_entity_id', $term->legal_entity_id)->where('p.enterprise_term_id', $term->id)->where('p.currency', $term->body['currency'])
                ->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'p.legal_entity_id')->on('l.connect_source_id', '=', 'p.connect_source_id')->on('l.key', '=', 'p.article_key')->where('l.kind', 'product')->where('l.state', 'linked')->whereNull('l.valid_to'))
                ->orderByDesc('p.from_pieces')->orderBy('p.line')->get(['l.fabric_entity_id as thing', 'p.sku', 'p.from_pieces', 'p.price']);

            foreach ($rows as $one) {
                foreach (array_filter([$one->thing === null ? null : 'thing:'.$one->thing, $one->sku === null ? null : 's:'.mb_strtolower($one->sku)]) as $at) {
                    $prices[$at][] = ['from' => (string) $one->from_pieces, 'price' => (string) $one->price];
                }
            }

            return $prices;
        });
    }

    /** @param  string  $article  as a line of an order names it: `thing:7`, or `12:s:abc` where nothing links it */
    public static function priceOf(EnterpriseTerm $term, string $article, string $pieces): ?string
    {
        $prices = self::of($term);
        $its = $prices[$article] ?? (preg_match('/^\d+:(s:.+)$/su', $article, $code) === 1 ? $prices[$code[1]] ?? null : null);

        return $its === null ? null : array_find($its, static fn (array $one): bool => BigDecimal::of($pieces)->isGreaterThanOrEqualTo($one['from']))['price'] ?? null;
    }
}
