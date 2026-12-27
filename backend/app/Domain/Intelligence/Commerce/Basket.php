<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\BoughtTogether;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What stands in one order: how many articles, and which of them together more often than by chance.
 *
 * A gift is no choice of the customer and is left out. An article is one thing whatever its number in each store is,
 * so two sizes or two stores make no pair of it. Under a least number of orders a pair is shown and nothing is said of it:
 * {@see BoughtTogether} asks the same of the books of a company, and the same least numbers hold here.
 */
final readonly class Basket
{
    /** Orders before anything is said of a pair, orders with both, out of a hundred of the rarer one, and times as often as by chance. */
    public const array LEAST = ['orders' => 20, 'both' => 5, 'confidence' => '40', 'lift' => '1.5'];

    /** Pairs are looked for among the articles that stand in most orders: rarer ones never come to enough of them. */
    public const int AMONG = 60;

    public function __construct(private JoinsToThings $things) {}

    /**
     * @param  list<int>|null  $stores
     * @return array{orders: int, several: int, pieces: string, sizes: list<array{articles: int, orders: int}>, pairs: list<BasketPair>}
     */
    public function over(MetricContext $context, ?array $stores = null, ?string $country = null, int $most = 20): array
    {
        $sizes = DB::query()->fromSub($this->lines($context, $stores, $country)->groupBy('f.parent_id')->selectRaw('least(count(distinct coalesce(f.product_key, f.sku, f.name, f.key)), 5) as articles, sum(f.quantity) as pieces'), 'o')
            ->groupBy('articles')->orderBy('articles')->selectRaw('articles, count(*) as orders, sum(pieces) as pieces')->get();
        $orders = (int) $sizes->sum('orders');
        $told = [
            'orders' => $orders, 'several' => (int) $sizes->where('articles', '>', 1)->sum('orders'),
            'pieces' => $orders === 0 ? '0' : (string) BigDecimal::sum('0', ...$sizes->pluck('pieces')->map(static fn (mixed $one): string => (string) $one)->all())->dividedBy($orders, 2, RoundingMode::HalfUp),
            'sizes' => $sizes->map(static fn (stdClass $one): array => ['articles' => (int) $one->articles, 'orders' => (int) $one->orders])->all(), 'pairs' => [],
        ];
        $how = $this->things->how('article', ToldSources::STORE_LINES);

        if ($how === null || $told['several'] === 0) {
            return $told;
        }

        $in = $this->lines($context, $stores, $country, $how['joins'] ?? [])->whereRaw("{$how['key']} is not null")->selectRaw("distinct f.parent_id, {$how['key']} as article, {$how['label']} as name");
        $rows = DB::select("with stands as materialized ({$in->toSql()}), many as (select article, min(name) as name, count(distinct parent_id) as orders from stands group by article order by 3 desc, 1 limit ".self::AMONG.'),
            kept as materialized (select distinct s.parent_id, s.article from stands s join many m on m.article = s.article)
            select p.*, a.name as one_name, a.orders as of_one, b.name as other_name, b.orders as of_other from (select x.article as one, y.article as other, count(*) as both_of_them from kept x join kept y on y.parent_id = x.parent_id and y.article > x.article group by 1, 2) p
            join many a on a.article = p.one join many b on b.article = p.other order by p.both_of_them desc, p.one, p.other limit 400', $in->getBindings());
        $told['pairs'] = array_map(static fn (stdClass $one): BasketPair => self::pair($one, $orders), $rows);
        usort($told['pairs'], static fn (BasketPair $one, BasketPair $other): int => [$other->isMore, $other->isMore ? BigDecimal::of((string) $other->lift)->compareTo((string) $one->lift) : 0, $other->both, $one->one, $one->other] <=> [$one->isMore, 0, $one->both, $other->one, $other->other]);
        $told['pairs'] = array_slice($told['pairs'], 0, $most);

        return $told;
    }

    private static function pair(stdClass $one, int $orders): BasketPair
    {
        [$both, $ofOne, $ofOther] = [(int) $one->both_of_them, (int) $one->of_one, (int) $one->of_other];
        $part = static fn (int $of, int $all): BigRational => BigRational::of($of)->multipliedBy(100)->dividedBy($all);
        $confidence = $part($both, min($ofOne, $ofOther));
        $lift = BigRational::of($both)->multipliedBy($orders)->dividedBy(BigRational::of($ofOne)->multipliedBy($ofOther));
        $isEnough = $orders >= self::LEAST['orders'] && $both >= self::LEAST['both'];
        $isMore = $isEnough && $confidence->isGreaterThanOrEqualTo(self::LEAST['confidence']) && $lift->isGreaterThanOrEqualTo(self::LEAST['lift']);
        $told = static fn (BigRational $figure): string => (string) $figure->toScale(2, RoundingMode::HalfUp);

        return new BasketPair((int) $one->one, (string) $one->one_name, (int) $one->other, (string) $one->other_name, $ofOne, $ofOther, $both, $told($part($both, $orders)), $told($confidence), $told($lift), $isEnough, $isMore);
    }

    /**
     * @param  list<int>|null  $stores
     * @param  list<array<string, string>>  $joins
     */
    private function lines(MetricContext $context, ?array $stores, ?string $country, array $joins = []): Builder
    {
        return FactSource::query(ToldSources::STORE_LINES, $context, $joins)->whereRaw('f.is_gift is not true and f.quantity > 0')
            ->when($stores !== null, static fn (Builder $its): Builder => $its->whereIn('f.connect_source_id', $stores))->when($country !== null, static fn (Builder $its): Builder => $its->where('h.country', $country));
    }
}
