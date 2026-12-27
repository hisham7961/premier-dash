<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;

/**
 * What orders say of the advertisement they came by: which campaign of a connected account, and which paid way that no
 * connected account knows. Money spent there is in no figure, so what was spent is then at least this much.
 *
 * It takes the word of the order for it, one order once. Who else claims it changes nothing here, and nobody is
 * followed from one device to another.
 */
final class PaidElsewhere
{
    /** What shops and links call a visit somebody paid for. */
    private const PAID = ['cpc', 'ppc', 'cpm', 'cpv', 'paid', 'ads', 'ad', 'display', 'paid_social', 'paidsocial', 'paid-social', 'paid_search', 'paidsearch', 'paid-search', 'social_paid', 'sponsored', 'affiliate', 'influencer'];

    /** Orders before a way is named: one mistyped link is no platform. */
    private const LEAST = 5;

    /**
     * @return array{by_campaign: array<string, array{orders: Metric, sales: Metric}>, elsewhere: list<array{key: string, orders: Metric, sales: Metric}>, unsaid: ?Metric}
     */
    public static function in(AdFigures $figures): array
    {
        return ReadOnce::of('orders by the way they came '.$figures->context()->fingerprint(), static fn (): array => self::read($figures));
    }

    /** @return array{by_campaign: array<string, array{orders: Metric, sales: Metric}>, elsewhere: list<array{key: string, orders: Metric, sales: Metric}>, unsaid: ?Metric} */
    private static function read(AdFigures $figures): array
    {
        $rows = $figures->rows(['store_order_count', 'store_sales'], ['came_from', 'came_by', 'campaign']);
        $campaigns = $ways = $known = $silent = [];

        foreach ($rows as $row) {
            [$from, $by, $campaign] = [$row->keys['came_from'], $row->keys['came_by'], $row->keys['campaign']];

            if ($campaign !== null) {
                $campaigns[(string) $campaign][] = $row;
                $known[(string) $from] = true;
            } elseif (in_array($by, self::PAID, true)) {
                $ways[(string) $from][] = $row;
            } elseif ($from === null && $by === null) {
                $silent[] = $row;
            }
        }

        $together = static fn (array $these, string $figure): Metric => Pooled::sum(array_map(static fn (ResultRow $one): Metric => $one->metrics[$figure], $these));
        $elsewhere = [];

        foreach (array_diff_key($ways, $known) as $from => $these) {
            $orders = $together($these, 'store_order_count');

            if ($from !== '' && (int) ($orders->decimal() ?? 0) >= self::LEAST) {
                $elsewhere[] = ['key' => (string) $from, 'orders' => $orders, 'sales' => $together($these, 'store_sales')];
            }
        }

        return [
            'by_campaign' => array_map(static fn (array $these): array => ['orders' => $together($these, 'store_order_count'), 'sales' => $together($these, 'store_sales')], $campaigns),
            'elsewhere' => $elsewhere, 'unsaid' => $silent === [] ? null : $together($silent, 'store_order_count'),
        ];
    }

    /**
     * A figure over all that was spent, told as what it is where some of the money is in no account here.
     *
     * @param  list<array{key: string, orders: Metric, sales: Metric}>  $elsewhere
     */
    public static function told(Metric $figure, array $elsewhere, bool $isHighest): Metric
    {
        if ($elsewhere === [] || ! $figure->isAvailable()) {
            return $figure;
        }

        $with = ['names' => implode(', ', array_column($elsewhere, 'key'))];
        $what = 'enterprise_marketing.elsewhere.'.($isHighest ? 'at_most' : 'at_least');

        return $figure->doubted(Said::of($what, $with)->in('en'), Said::of($what, $with)->in('ar'));
    }
}
