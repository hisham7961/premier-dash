<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use Illuminate\Support\Facades\Cache;

/**
 * A counter that makes every cached KPI payload stale at once.
 *
 * KPI answers are cached for about a minute, which is right for data that arrives from Odoo on
 * a schedule. It is wrong for the settings the owner changes by hand: someone who raises a
 * low-stock threshold and then reloads the page expects the list to change, and "wait a minute"
 * is not an answer anyone accepts from their own dashboard.
 *
 * So the version is part of every cache key. Bumping it does not delete anything — the old
 * entries simply stop being addressable and fall out on their own TTL. That is deliberate:
 * flushing the cache would also throw away unrelated work, and on a shared store it would reach
 * beyond this application.
 */
final class KpiCacheVersion
{
    private const KEY = 'kpi:settings-version';

    public static function current(): int
    {
        $version = Cache::get(self::KEY);

        return is_numeric($version) ? (int) $version : 1;
    }

    /**
     * What the answers of these Odoo accounts rest on, as a text that is another one as soon as anything under
     * them changed. A kept answer carries it in its key. An empty list is what belongs to no account.
     *
     * @param  array<int, int>  $connectionIds
     */
    public static function of(array $connectionIds): string
    {
        // One number for the whole installation: every account's answers grow old together.
        return (string) self::current();
    }

    /**
     * Call this after changing anything local that a figure is computed from: a target, a
     * low-stock or expiry rule, or a product's brand.
     */
    public static function bump(): void
    {
        // No TTL: the version must outlive the payloads it invalidates. `increment` on a missing
        // key is not reliable across cache stores, so seed it first.
        if (Cache::get(self::KEY) === null) {
            Cache::forever(self::KEY, 1);
        }

        Cache::increment(self::KEY);
    }
}
