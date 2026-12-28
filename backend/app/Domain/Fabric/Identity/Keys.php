<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

/**
 * What a row of a dataset calls the thing it is about, as one text. The rules and whoever joins a dataset to its things
 * read the same expression, so that no row is counted under a key nobody linked.
 *
 * The letter in front says what the key is: `v` a variant, `p` an article, `w` which one of an article, by the code beside
 * its number, `s` a SKU, `b` a bar code, `c` a campaign, `u` the campaign a visitor came with, `k` a number and `n` a name.
 * A thing of the mirror goes by its Odoo number alone.
 */
final class Keys
{
    /** A source that is itself one project. */
    public const ITSELF = 'self';

    private const VARIANT = "'v:' || nullif(btrim(%1\$s.variant_key), '')";

    /** Told by a row that is no offer: the number of an article stands for all its variants, and only the code says which. */
    private const WHICH_OF_IT = "'w:' || nullif(btrim(%1\$s.product_key), '') || ' / ' || coalesce(nullif(lower(btrim(%1\$s.sku)), ''), nullif(btrim(%1\$s.barcode), ''))";

    private const ARTICLE = ["'p:' || nullif(btrim(%1\$s.product_key), '')", "'s:' || nullif(lower(btrim(%1\$s.sku)), '')", "'b:' || nullif(btrim(%1\$s.barcode), '')"];

    private const BY_SKU = ["'s:' || nullif(lower(btrim(%1\$s.sku)), '')"];

    private const BY_PROJECT = ["'k:' || nullif(btrim(%1\$s.project_key), '')", "'self'"];

    private const BY_CUSTOMER = ['%1$s.customer'];

    /** By kind, then by dataset: the first that is told names the thing. */
    private const TOLD_BY = [
        'product' => [
            'listings' => [self::VARIANT, ...self::ARTICLE], 'order_lines' => [self::VARIANT, self::WHICH_OF_IT, ...self::ARTICLE], 'stock' => [self::WHICH_OF_IT, ...self::ARTICLE],
            'return_lines' => self::BY_SKU, 'supply_lines' => self::BY_SKU, 'freight_lines' => self::BY_SKU, 'defects' => self::BY_SKU,
        ],
        'customer' => ['orders' => self::BY_CUSTOMER, 'charges' => self::BY_CUSTOMER, 'subscriptions' => self::BY_CUSTOMER, 'bills' => self::BY_CUSTOMER],
        'supplier' => [
            'supplies' => ["'k:' || nullif(btrim(%1\$s.supplier_key), '')", "'n:' || nullif(lower(btrim(%1\$s.supplier_name)), '')"],
            'defects' => ["'k:' || nullif(btrim(%1\$s.supplier_key), '')"],
        ],
        'order' => ['orders' => ['%1$s.key'], 'returns' => ["nullif(btrim(%1\$s.order_key), '')"]],
        'campaign' => [
            'campaigns' => ["'c:' || case when %1\$s.level = 'campaign' then %1\$s.key else nullif(btrim(%1\$s.campaign_key), '') end"],
            'ad_days' => ["'c:' || nullif(btrim(%1\$s.campaign_key), '')"],
            'orders' => ["'u:' || nullif(lower(btrim(%1\$s.came_campaign)), '')"],
            'web_days' => ["'u:' || nullif(lower(btrim(%1\$s.campaign)), '')"],
        ],
        'project' => [
            'cost_lines' => self::BY_PROJECT, 'usage_days' => self::BY_PROJECT, 'service_checks' => self::BY_PROJECT, 'incidents' => self::BY_PROJECT,
            'resources' => self::BY_PROJECT, 'work_items' => self::BY_PROJECT, 'subscriptions' => self::BY_PROJECT, 'plans' => self::BY_PROJECT,
        ],
        'place' => ['stock' => ["nullif(btrim(%1\$s.place_key), '')"]],
    ];

    /** @return list<string> the datasets that name things of this kind */
    public static function datasets(string $kind): array
    {
        return array_keys(self::TOLD_BY[$kind]);
    }

    public static function names(string $kind, string $dataset): bool
    {
        return isset(self::TOLD_BY[$kind][$dataset]);
    }

    /** @param  string  $row  what the table of the dataset is called in the statement */
    public static function sql(string $kind, string $dataset, string $row): string
    {
        $said = sprintf('coalesce('.implode(', ', self::TOLD_BY[$kind][$dataset]).')', $row);

        // A key that is too long for its column stays another one than every other such key.
        return "(case when length({$said}) > 190 then left({$said}, 150) || md5({$said}) else {$said} end)";
    }
}
