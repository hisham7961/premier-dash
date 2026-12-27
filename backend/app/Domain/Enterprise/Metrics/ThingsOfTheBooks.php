<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Fabric\Identity\Joined;
use App\Domain\Intelligence\Told\JoinsToThings;
use App\Domain\Intelligence\Told\ToldSources;
use Illuminate\Support\Facades\DB;

/**
 * An article or a customer of a source is the one of the books only where a link says so. Then what sources tell is
 * divided by the same number of it that the older figures are divided by, so a filter means one thing in both. What
 * nobody linked stands together under no article: it is not left out, and not guessed.
 */
final readonly class ThingsOfTheBooks implements JoinsToThings
{
    /** The row that names the thing, by the figure's source: its dataset and what it is called in the question. */
    private const array NAMED_BY = [
        'product' => [ToldSources::STORE_LINES => ['order_lines', 'f'], ToldSources::STORE_SOLD => ['order_lines', 'f'], ToldSources::STOCK => ['stock', 'f']],
        // The same thing whether the books know it or not.
        // `listings` is no source of figures: what a store shows is a state and nothing that happened.
        'article' => ['listings' => ['listings', 'f'], ToldSources::STORE_LINES => ['order_lines', 'f'], ToldSources::STORE_SOLD => ['order_lines', 'f'], ToldSources::STOCK => ['stock', 'f']],
        'customer' => [
            ToldSources::STORE_ORDERS => ['orders', 'f'], ToldSources::STORE_LEFT => ['orders', 'h'], ToldSources::STORE_LINES => ['orders', 'h'], ToldSources::STORE_SOLD => ['orders', 'h'],
            ToldSources::CHARGES => ['charges', 'f'], ToldSources::SUBSCRIPTIONS => ['subscriptions', 'f'],
        ],
    ];

    public function how(string $kind, string $source): ?array
    {
        if ($kind === 'campaign') {
            return $source === ToldSources::STORE_ORDERS ? self::campaignOfAnOrder() : null;
        }

        if (! isset(self::NAMED_BY[$kind][$source])) {
            return null;
        }

        [$dataset, $row] = self::NAMED_BY[$kind][$source];
        $tie = "tie_{$kind}";
        $book = "book_{$kind}";
        $join = Joined::to(DB::table('fabric_'.$dataset.' as '.$row), $kind === 'article' ? 'product' : $kind, $dataset, $row, $tie);
        $sql = str($join->toRawSql())->after(' from ')->after(' left join ')->prepend('left join ')->value();

        if ($kind === 'article') {
            return ['key' => "{$tie}.fabric_entity_id", 'label' => 'its_name.name', 'joins' => [
                ['alias' => $tie, 'sql' => $sql],
                ['alias' => 'its_name', 'sql' => "left join fabric_entities as its_name on its_name.id = {$tie}.fabric_entity_id and its_name.legal_entity_id = {$tie}.legal_entity_id"],
            ]];
        }

        $rows = $kind === 'product' ? 'products' : 'partners';
        $name = $kind === 'product' ? 'b.name' : 'coalesce(b.display_name, b.name)';
        $key = $kind === 'product' ? 'b.id::text' : "b.odoo_connection_id || ':' || b.odoo_id";

        return [
            'key' => $kind === 'product' ? "{$book}.key::bigint" : "{$book}.key",
            'label' => "{$book}.name",
            'joins' => [
                ['alias' => $tie, 'sql' => $sql],
                // Two articles of the books can be one thing. Each row is counted at one of them, always the same.
                ['alias' => $book, 'sql' => str_replace('the_tie', $tie, <<<SQL
                    left join lateral (
                        select {$key} as key, {$name} as name from fabric_entity_links as of_books
                        join {$rows} as b on of_books.origin = 'odoo:' || b.odoo_connection_id and of_books.key = b.odoo_id::text and b.removed_at is null
                        where of_books.fabric_entity_id = the_tie.fabric_entity_id and of_books.legal_entity_id = the_tie.legal_entity_id and of_books.connect_source_id is null
                            and of_books.state = 'linked' and of_books.valid_to is null
                        order by b.id limit 1
                    ) as {$book} on true
                SQL)],
            ],
        ];
    }

    /**
     * The campaign an order names, where a link says which one of an advertising account that is. Then it is divided by
     * the same number the spend is. An order names one campaign at most, so it is counted once however many claim it.
     *
     * @return array<string, mixed>
     */
    private static function campaignOfAnOrder(): array
    {
        $join = Joined::to(DB::table('fabric_orders as f'), 'campaign', 'orders', 'f', 'tie_campaign');

        return [
            'key' => 'ad_campaign.key',
            'label' => 'ad_campaign.name',
            'joins' => [
                ['alias' => 'tie_campaign', 'sql' => str($join->toRawSql())->after(' from ')->after(' left join ')->prepend('left join ')->value()],
                ['alias' => 'ad_campaign', 'sql' => <<<'SQL'
                    left join lateral (
                        select c.connect_source_id || ':' || c.key as key, coalesce(c.name, c.key) as name from fabric_entity_links as of_ads
                        join fabric_campaigns as c on c.connect_source_id = of_ads.connect_source_id and of_ads.key = 'c:' || c.key and c.level = 'campaign'
                        where of_ads.fabric_entity_id = tie_campaign.fabric_entity_id and of_ads.legal_entity_id = tie_campaign.legal_entity_id and of_ads.state = 'linked' and of_ads.valid_to is null
                        order by c.id limit 1
                    ) as ad_campaign on true
                SQL],
            ],
        ];
    }
}
