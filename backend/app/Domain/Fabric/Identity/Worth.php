<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Domain\Support\LastCounted;
use Illuminate\Support\Facades\DB;

/**
 * How much money of the sources hangs on a question, so that the one worth most is asked first.
 *
 * It is a rank, and what a reader is told beside a question: what the sources said of the key and of the thing it would
 * hang on, which would be counted as one from then on. In one currency, or it is not known.
 */
final class Worth
{
    /** By kind: the dataset, the row it is read from and the amount in it. */
    private const MONEY = [
        'product' => [['order_lines', 'fabric_order_lines f join fabric_orders o on o.id = f.parent_id', 'f.total', 'o.currency', 'o.gone_at is null and o.is_test is not true']],
        'customer' => [['orders', 'fabric_orders f', 'f.total', 'f.currency', 'f.gone_at is null and f.is_test is not true']],
        'order' => [['orders', 'fabric_orders f', 'f.total', 'f.currency', 'f.gone_at is null and f.is_test is not true']],
        'campaign' => [['ad_days', 'fabric_ad_days f', 'f.spend', 'f.currency', 'f.gone_at is null'], ['orders', 'fabric_orders f', 'f.total', 'f.currency', 'f.gone_at is null and f.is_test is not true']],
        'project' => [['cost_lines', 'fabric_cost_lines f', 'f.amount', 'f.currency', 'f.gone_at is null']],
        'supplier' => [['supplies', 'fabric_supplies f', 'f.total', 'f.currency', 'f.gone_at is null']],
        'place' => [['stock', 'fabric_stock f', 'f.on_hand * f.unit_value', 'f.currency', 'f.gone_at is null and {last_counted}']],
    ];

    /**
     * Works it out for every open question of a kind and writes what is another amount now.
     */
    public function again(int $company, string $kind): void
    {
        $told = implode(' union all ', array_map(static fn (array $of): string => sprintf(
            'select f.connect_source_id as source, %s as key, %s as amount, %s as currency from %s where f.legal_entity_id = :company and %s and f.connect_source_id in (select source from hangs)',
            Keys::sql($kind, $of[0], 'f'), $of[2], $of[3], $of[1], self::counted($of[4], $company),
        ), self::MONEY[$kind]));

        DB::update(...Told::numbered(<<<SQL
            with asked as (select q.id, q.fabric_entity_id, q.connect_source_id, q.key from fabric_entity_links q where q.legal_entity_id = :company and q.kind = :kind and q.state = 'proposed' and q.valid_to is null),
            hangs as (
                select a.id, a.connect_source_id as source, a.key from asked a where a.connect_source_id is not null
                union select a.id, l.connect_source_id, l.key from asked a join fabric_entity_links l on l.fabric_entity_id = a.fabric_entity_id and l.state = 'linked' and l.valid_to is null and l.connect_source_id is not null
            ),
            told as ({$told}),
            sums as (select source, key, sum(amount) as amount, min(currency) as currency, count(distinct currency) as currencies from told where key is not null and amount is not null group by source, key),
            worth as (
                select h.id, sum(s.amount) as amount, min(s.currency) as currency, max(s.currencies) = 1 and count(distinct s.currency) = 1 as is_one from hangs h join sums s on s.source = h.source and s.key = h.key group by h.id
            )
            update fabric_entity_links l set worth = case when w.is_one then w.amount end, currency = case when w.is_one then w.currency end
            from asked a left join worth w on w.id = a.id
            where l.id = a.id and (l.worth is distinct from case when w.is_one then w.amount end or l.currency is distinct from case when w.is_one then w.currency end)
            SQL, ['company' => $company, 'kind' => $kind]));
    }

    /**
     * What the sources say hangs on some keys, for each dataset and currency, never added over two of them.
     *
     * @param  list<int>  $links
     * @return list<array{dataset: string, currency: string, amount: string, rows: int}>
     */
    public static function on(int $company, string $kind, array $links): array
    {
        $all = [];

        foreach (self::MONEY[$kind] as [$dataset, $from, $amount, $currency, $counts]) {
            $key = Keys::sql($kind, $dataset, 'f');
            $counts = self::counted($counts, $company);
            $all = [...$all, ...array_map(static fn (object $one): array => ['dataset' => $dataset, 'currency' => (string) $one->currency, 'amount' => (string) $one->amount, 'rows' => (int) $one->rows], DB::select(<<<SQL
                select {$currency} as currency, sum({$amount}) as amount, count(*) as rows from {$from}
                join fabric_entity_links l on l.id = any(?::bigint[]) and l.legal_entity_id = f.legal_entity_id and l.connect_source_id = f.connect_source_id and l.key = {$key}
                where f.legal_entity_id = ? and {$counts} and {$amount} is not null group by 1 order by 1
                SQL, ['{'.implode(',', $links).'}', $company]))];
        }

        return $all;
    }

    /** What counts of goods is the last count of each store. */
    private static function counted(string $counts, int $company): string
    {
        return str_replace('{last_counted}', LastCounted::holds([$company]), $counts);
    }
}
