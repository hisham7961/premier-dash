<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Where something might be sold as well, from what sells already: an article that sells in one store of a company and
 * stands in no other of them, and a country that orders without having been looked at.
 *
 * It is a question to look into. Nothing here says that it would sell, may be sold or may be brought there.
 */
final readonly class SoldElsewhere
{
    /** Orders before a question is worth asking. */
    public const int LEAST_ORDERS = 20;

    /** Out of a hundred orders of a store, a country from which on it is worth its own look. */
    public const int LEAST_PART = 5;

    public function __construct(private JoinsToThings $things) {}

    /** @return list<array{company: int, article: int, name: string, in: list<string>, orders: int, not_in: array<int, string>}> the most ordered first */
    public function articles(MetricContext $context, int $most = 10): array
    {
        [$how, $listed] = [$this->things->how('article', ToldSources::STORE_LINES), $this->things->how('article', 'listings')];

        if ($how === null || $listed === null) {
            return [];
        }

        $stores = DB::table('connect_sources')->whereIn('legal_entity_id', $context->entityIds ?: [0])->whereIn('kind', ['store', 'marketplace'])->whereNull('ended_at')->orderBy('name')->get(['id', 'legal_entity_id', 'name']);
        $told = FactSource::query(ToldSources::STORE_LINES, $context, $how['joins'] ?? [])->whereRaw("{$how['key']} is not null and f.is_gift is not true")->groupByRaw('1, 2')->groupBy('f.connect_source_id')
            ->selectRaw("f.legal_entity_id as company, {$how['key']} as article, f.connect_source_id as store, min({$how['label']}) as name, count(distinct f.parent_id) as orders")->get();
        $shown = DB::query()->fromRaw('fabric_listings as f '.implode(' ', array_column($listed['joins'] ?? [], 'sql')))->whereIn('f.legal_entity_id', $context->entityIds ?: [0])->whereNull('f.gone_at')->where('f.state', '<>', 'ended')
            ->whereRaw("{$listed['key']} is not null")->selectRaw("distinct {$listed['key']} as article, f.connect_source_id as store")->get()->groupBy('article')->map(static fn ($its): array => $its->pluck('store')->map(intval(...))->all());
        // A store that sold nothing in these days and shows nothing is not read, and what it lacks is not known.
        $read = $told->pluck('store')->map(intval(...))->unique()->all();
        $found = [];

        foreach ($told->groupBy('article') as $article => $rows) {
            $in = array_unique([...$rows->pluck('store')->map(intval(...))->all(), ...$shown[$article] ?? []]);
            $not = $stores->filter(static fn (stdClass $one): bool => (int) $one->legal_entity_id === (int) $rows[0]->company && in_array((int) $one->id, $read, true) && ! in_array((int) $one->id, $in, true));

            if ($not->isNotEmpty() && (int) $rows->sum('orders') >= self::LEAST_ORDERS) {
                $found[] = ['company' => (int) $rows[0]->company, 'article' => (int) $article, 'name' => (string) $rows[0]->name, 'in' => $stores->whereIn('id', $in)->pluck('name')->values()->all(), 'orders' => (int) $rows->sum('orders'), 'not_in' => $not->pluck('name', 'id')->all()];
            }
        }

        usort($found, static fn (array $one, array $other): int => [$other['orders'], $one['article']] <=> [$one['orders'], $other['article']]);

        return array_slice($found, 0, $most);
    }

    /** @return list<array{company: int, country: string, orders: int, of: int, before: int}> countries that are not the first of their company and order more than in the days before */
    public function countries(MetricContext $context, MetricContext $before, int $most = 5): array
    {
        $orders = static fn (MetricContext $of): array => FactSource::query(ToldSources::STORE_ORDERS, $of)->whereRaw('f.country is not null and f.state not in '.ToldSources::SOLD)->groupBy('f.legal_entity_id', 'f.country')
            ->selectRaw('f.legal_entity_id as company, f.country, count(*) as orders')->get()->groupBy('company')->map(static fn ($its): array => $its->pluck('orders', 'country')->map(static fn (mixed $number): int => (int) $number)->all())->all();
        [$now, $was, $found] = [$orders($context), $orders($before), []];

        foreach ($now as $company => $countries) {
            $all = array_sum($countries);

            foreach ($countries as $country => $number) {
                $earlier = $was[$company][$country] ?? 0;

                if ($number < max($countries) && $number >= self::LEAST_ORDERS && $number * 100 >= $all * self::LEAST_PART && $number > $earlier && isset($was[$company])) {
                    $found[] = ['company' => (int) $company, 'country' => (string) $country, 'orders' => $number, 'of' => $all, 'before' => $earlier];
                }
            }
        }

        usort($found, static fn (array $one, array $other): int => [$other['orders'], $one['country']] <=> [$one['orders'], $other['country']]);

        return array_slice($found, 0, $most);
    }
}
