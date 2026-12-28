<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use Illuminate\Support\Facades\DB;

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
     * @return array{by_campaign: array<string, array{orders: Metric, sales: Metric}>, elsewhere: list<array{key: string, orders: Metric, sales: Metric}>, waiting: list<array{key: string, orders: Metric, sales: Metric}>, unsaid: ?Metric} `waiting` are ways of an account that is connected, whose campaigns nobody matched to the orders yet
     */
    public static function in(AdFigures $figures): array
    {
        return ReadOnce::of('orders by the way they came '.$figures->context()->fingerprint(), static fn (): array => self::read($figures));
    }

    /** @return array{by_campaign: array<string, array{orders: Metric, sales: Metric}>, elsewhere: list<array{key: string, orders: Metric, sales: Metric}>, waiting: list<array{key: string, orders: Metric, sales: Metric}>, unsaid: ?Metric} */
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
        $ways = array_diff_key($ways, $known, ['' => true]);
        $connected = $ways === [] ? [] : array_flip(self::connected($figures, array_map(strval(...), array_keys($ways))));
        $told = static fn (array $of): array => array_values(array_filter(array_map(static fn (string|int $from, array $these): array => ['key' => (string) $from, 'orders' => $together($these, 'store_order_count'), 'sales' => $together($these, 'store_sales')], array_keys($of), $of),
            static fn (array $one): bool => (int) ($one['orders']->decimal() ?? 0) >= self::LEAST));

        return [
            'by_campaign' => array_map(static fn (array $these): array => ['orders' => $together($these, 'store_order_count'), 'sales' => $together($these, 'store_sales')], $campaigns),
            'elsewhere' => $told(array_diff_key($ways, $connected)), 'waiting' => $told(array_intersect_key($ways, $connected)), 'unsaid' => $silent === [] ? null : $together($silent, 'store_order_count'),
        ];
    }

    /**
     * The ways an account stands behind in each company whose orders name them: by the platform it is at, or by a campaign
     * of its that the orders name. That nobody joined the two yet is another thing than that nobody is connected.
     *
     * @param  list<string>  $ways
     * @return list<string>
     */
    private static function connected(AdFigures $figures, array $ways): array
    {
        return array_column(DB::select(<<<'SQL'
            with named as (
                select distinct o.legal_entity_id, lower(btrim(o.came_source)) as way, lower(btrim(o.came_campaign)) as campaign from fabric_orders as o
                where o.legal_entity_id = any(?) and o.on_day between ? and ? and o.gone_at is null and lower(btrim(o.came_source)) in (select jsonb_array_elements_text(?::jsonb))
            ), of_each as (
                select n.way, bool_or(exists (
                    select 1 from connect_sources as s join connect_accounts as a on a.id = s.connect_account_id
                    where s.legal_entity_id = n.legal_entity_id and s.kind = 'ad_account' and (s.state = 'given' or (s.state = 'ended' and s.given_at is not null and s.ended_at >= ?)) and (
                        a.provider = n.way or starts_with(a.provider, n.way || '_')
                        or exists (select 1 from fabric_campaigns as c where c.connect_source_id = s.id and c.legal_entity_id = n.legal_entity_id and c.gone_at is null and n.campaign in (lower(btrim(c.name)), lower(c.key)))
                    )
                )) as is_theirs from named as n group by n.legal_entity_id, n.way
            )
            select way from of_each group by way having bool_and(is_theirs)
            SQL, ['{'.implode(',', $figures->companies()).'}', $figures->days()->startDate(), $figures->days()->endDate(), json_encode($ways, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $figures->days()->startDate()]), 'way');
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
